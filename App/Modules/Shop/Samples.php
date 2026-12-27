<?php

declare(strict_types=1);

namespace App\Modules\Shop;

use App\CMS\Currency;
use App\CMS\DbError;
use App\CMS\I18n;
use App\CMS\ModuleLoader;
use App\CMS\Tx;
use App\Modules\Catalog\Categories;
use App\Modules\Catalog\Details;
use App\Modules\Catalog\Groups;
use App\Modules\Catalog\Products;
use App\Modules\Media\Support\Images;
use App\Modules\Media\Support\MediaUsage;
use Core\Database\Connection;
use Core\Model;

/**
 * A few products to see the shop with, in the language of the site. The setting "shop_samples" keeps the ids of
 * everything that was added, so that exactly this can be removed again.
 */
final class Samples
{
    private const DIR = __DIR__ . '/Samples/';

    /** What one US dollar roughly is, so that the prices look right; 1 for other currencies */
    private const RATES = ['IDR' => 10000, 'VND' => 20000, 'JPY' => 100, 'PHP' => 50, 'THB' => 30, 'MYR' => 4];

    /** Only for an empty catalogue: they must not get between products of your own. */
    public static function fit(Connection $db): bool
    {
        $db->query('SELECT EXISTS (SELECT 1 FROM erp_products) OR EXISTS (SELECT 1 FROM catalog_product_groups WHERE deleted_at IS NULL) AS found');

        return !$db->single()['found'];
    }

    /** Are there any now? */
    public static function present(Connection $db): bool
    {
        return self::ids($db) !== [];
    }

    /**
     * @return int How many products there are now
     * @throws \DomainException The message is meant for the user
     */
    public static function add(Connection $db): int
    {
        Tx::require($db);
        if (!self::fit($db)) {
            throw new \DomainException('Sample products can only be added while the catalogue is empty.');
        }
        $data   = json_decode((string) file_get_contents(self::DIR . 'samples.json'), true, flags: JSON_THROW_ON_ERROR);
        $locale = isset($data['collection'][I18n::getDefaultLocale()]) ? I18n::getDefaultLocale() : 'en';
        $rate   = self::RATES[Currency::current()['currency_code']] ?? 1;
        $unit   = Model::on($db, 'erp_units')->select('id')->whereNull('deleted_at')->orderBy("code = 'PCS'", 'DESC')->get(1)['id']
            ?? throw new \DomainException('Add a unit under Catalog > Units first.');
        $before = Categories::options($db);
        $paths  = $favourites = [];
        $ids    = ['products' => [], 'groups' => []];
        $files  = ModuleLoader::isEnabled('media') ? self::pictures($db, $data['products'], $locale) : [];
        $ids['images'] = array_values(array_column($files, 'id'));

        try {
            foreach ($data['products'] as $sample) {
                $images = array_values(array_column(array_intersect_key($files, array_flip($sample['images'])), 'id'));
                $texts  = [
                    'name' => $sample['name'][$locale], 'description' => $sample['description'][$locale], 'specifications' => $sample['specifications'][$locale],
                    'category_id' => Categories::byPath($db, $sample['category'][$locale], $paths), 'images' => $images,
                ];
                $common = ['unit_id' => $unit, 'sales_price' => (string) ($sample['price'] * $rate)]
                    + array_map(static fn(mixed $size): string => (string) $size, array_intersect_key($sample, Details::MEASURES));
                if (isset($sample['options'])) {
                    [$item, $variants] = self::group($db, $texts + ['options' => $sample['options'][$locale]], $common, $sample['code'], $images);
                    $ids['groups'][]   = $item;
                    array_push($ids['products'], ...$variants);
                } else {
                    $ids['products'][] = $item = Products::save($db, null, ['code' => $sample['code']] + $texts + $common);
                }
                Listings::save($db, $item, ['status' => 'published', 'badge' => $sample['badge'][$locale] ?? '']);
                if (isset($sample['sale'])) {
                    Prices::save($db, $item, [$item => ['price' => null, 'sale_price' => (string) ($sample['sale'] * $rate)]]);
                }
                if (!empty($sample['favourite'])) {
                    $favourites[] = $item;
                }
            }
            [$name, $description] = $data['collection'][$locale];
            $ids['collections']   = [Collections::save($db, null, ['name' => $name, 'description' => $description, 'image_id' => null])];
            Collections::pick($db, $ids['collections'][0], $favourites);
            $ids['categories'] = array_keys(array_diff_key(Categories::options($db), $before));
            Settings::keep($db, 'shop_samples', Details::json($ids));
        } catch (\Throwable $e) {
            array_map(Images::delete(...), $files); // the rows go with the transaction, the files would stay
            throw $e;
        }

        return count($data['products']);
    }

    /**
     * Delete them for good, with their prices, links and pictures. A category stays if there is something else in it, and a
     * picture if it is used elsewhere.
     *
     * @throws \DomainException The message is meant for the user
     */
    public static function remove(Connection $db): void
    {
        Tx::require($db);
        $ids = self::ids($db) ?: throw new \DomainException('There are no sample products.');
        $db->query('SELECT id FROM shop_listings WHERE item_id = ANY(CAST(:ids AS UUID[]))');
        $db->arrayBind([':ids' => '{' . implode(',', [...$ids['products'], ...$ids['groups']]) . '}']);
        Listings::changed(...array_column($db->resultSet() ?: [], 'id')); // while they still have an id to forget in the search
        try {
            foreach (self::there($db, 'erp_products', $ids['products']) as $id) {
                Products::trash($db, $id); // asks the other modules, and tells them
            }
            foreach (self::there($db, 'catalog_product_groups', $ids['groups']) as $id) {
                Groups::trash($db, $id); // variants somebody else has added become separate products
            }
            foreach (['shop_collections' => $ids['collections'], 'erp_products' => $ids['products'], 'catalog_product_groups' => $ids['groups']] as $table => $rows) {
                if ($rows !== []) {
                    Model::on($db, $table)->whereIn(['id' => $rows])->delete();
                }
            }
        } catch (\Throwable $e) {
            throw DbError::isInUse($e) ? new \DomainException('A sample product is used in a document, so they cannot be removed together. Delete the others under Catalog.', 0, $e) : $e;
        }
        $tree = array_column(Categories::tree($db), null, 'id');
        foreach (array_intersect($ids['categories'], array_keys($tree)) as $id) {
            try {
                Categories::delete($db, $id);
            } catch (\DomainException) {
                // Something else is in it by now
            }
        }
        Settings::keep($db, 'shop_samples', '');
        Tx::afterCommit(static function () use ($ids): void {
            if (ModuleLoader::isEnabled('media')) {
                Images::discard(($media = new Model('media_files'))->db, array_values(array_filter($ids['images'], static fn(string $id): bool => MediaUsage::find([$id]) === [])));
            }
        });
    }

    /** Copy the pictures into the media library. @return array<string, array> Rows of media_files by name */
    private static function pictures(Connection $db, array $samples, string $locale): array
    {
        $files = [];
        foreach ($samples as $sample) {
            foreach ($sample['images'] as $name) {
                $id = Images::add($db, self::DIR . "{$name}.webp", "sample-{$name}.webp", $sample['name'][$locale]);
                if ($id !== null) {
                    $files[$name] = Model::on($db, 'media_files')->where('id', $id)->get(1);
                }
            }
        }

        return $files;
    }

    /**
     * @param  list<string> $images One for each value of the last option
     * @return array{0: string, 1: list<string>} The id of the group, and those of its variants
     */
    private static function group(Connection $db, array $texts, array $common, string $code, array $images): array
    {
        $id    = Groups::save($db, null, $texts);
        $group = Model::on($db, 'catalog_product_groups')->where('id', $id)->get(1);
        Groups::generate($db, $id, Groups::missing($db, $group), $common, $code);
        $values   = end($texts['options'])['values'];
        $variants = Groups::variants($db, $group);
        foreach ($variants as $variant) {
            $image = $images[array_search(end($variant['values']), $values, true)] ?? null;
            Products::save($db, $variant['id'], ['images' => $image === null ? [] : [$image]]);
        }

        return [$id, array_column($variants, 'id')];
    }

    /** @return list<string> Those that are not in the trash */
    private static function there(Connection $db, string $table, array $ids): array
    {
        return $ids === [] ? [] : array_column(Model::on($db, $table)->select('id')->whereIn(['id' => $ids])->whereNull('deleted_at')->get() ?: [], 'id');
    }

    /** @return array<string, list<string>> By kind, empty when there are none */
    private static function ids(Connection $db): array
    {
        return Details::decode(Settings::kept($db, 'shop_samples'));
    }
}
