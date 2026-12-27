<?php

declare(strict_types=1);

namespace App\Modules\Shop\Controllers\Admin;

use App\CMS\Auth;
use App\Modules\Catalog\Categories;
use App\Modules\Catalog\Details;
use App\Modules\Shop\Channels;
use App\Modules\Shop\Collections;
use App\Modules\Shop\Listings;
use App\Modules\Shop\Prices;
use App\Modules\Shop\Samples;
use App\Modules\Shop\Setup;
use Core\Database\Connection;
use Core\Model;

/** Every product of the catalogue, and what the shop makes of it. */
class ListingsController extends ShopController
{
    private const PER_PAGE = 30;

    public function index(): void
    {
        $this->requirePermission('shop.view');
        $db       = $this->connection();
        $filter   = isset(Listings::FILTERS[$this->query('filter')]) ? $this->query('filter') : '';
        $search   = $this->query('search');
        $category = $this->query('category');
        $pager    = $this->pager(Listings::count($db, $filter, $search, $category), self::PER_PAGE);
        $counts   = [];
        foreach (array_keys(Listings::FILTERS) as $key) {
            $counts[$key] = Listings::count($db, $key);
        }

        $this->adminRender('modules/shop/admin/listings', [
            'items'      => Details::withPictures(Listings::list($db, $filter, $search, $category, self::PER_PAGE, $pager['offset']), $this->baseUrl, true),
            'categories' => Categories::options($db), 'channels' => count(Channels::list($db, true)),
            'isNew'      => Auth::can('shop.settings') && Setup::isDue($db), 'samples' => SetupController::mayAddSamples() && Samples::present($db),
            'counts'     => $counts, 'filter' => $filter, 'search' => $search, 'category' => $category,
        ] + $pager, 'Shop Products', 'shop.listings');
    }

    /** Choices for a select with data-ajax-url: products in the shop. */
    public function search(): void
    {
        $this->requirePermission('shop.view');
        $this->json(array_map(static fn(array $item): array => ['value' => $item['id'], 'label' => $item['name']], Listings::list($this->connection(), 'in', $this->query('q'), '', 20)));
    }

    public function publish(string $id): void
    {
        $this->status($id, 'published', 'is in the shop now.');
    }

    public function unpublish(string $id): void
    {
        $this->status($id, 'draft', 'is no longer in the shop. Its prices, texts and links are kept.');
    }

    public function publishManyForm(): void
    {
        $this->requirePermission('shop.listings');
        $this->ask('/admin/shop/publish-many', ['category_id' => ['options' => ['' => 'The whole catalogue'] + Categories::options($this->connection()), 'help' => 'Includes the categories inside it.'] + $this->categoryField('', 'Products of', 'col-12')],
            'Publish', 'All active products that are not in the shop yet are added to it.');
    }

    public function publishMany(): void
    {
        set_time_limit(300);
        $this->act('shop.listings', 'shop.listing.publish_many', function (Connection $db): array {
            $added = Listings::publishAll($db, $this->text('category_id'));

            return ['message' => $added === 1 ? '1 product added to the shop.' : "{$added} products added to the shop.", 'details' => ['added' => $added]];
        });
    }

    public function listingForm(string $id): void
    {
        $this->requirePermission('shop.listings');
        $item = $this->item($id);
        $this->ask("/admin/shop/items/{$id}/listing", [
            'is_published'    => ['label' => 'Show in the shop', 'type' => 'check', 'value' => $item['status'] === 'published'],
            'badge'           => ['label' => 'Badge', 'value' => $item['badge'] ?? '', 'col' => 'col-md-4', 'help' => 'Such as "New" or "Last pieces".', 'attrs' => ['maxlength' => 24]],
            'slug'            => ['label' => 'Name in the address', 'value' => $item['slug'] ?? '', 'col' => 'col-md-8', 'help' => 'After a change, the old address leads to the new one.', 'attrs' => ['maxlength' => 150, 'placeholder' => 'Made from the name when empty']],
            'h-seo'           => ['label' => 'Search engines', 'type' => 'heading'],
            'seo_title'       => ['label' => 'Title', 'value' => $item['seo_title'] ?? '', 'help' => 'The name of the product when empty.', 'attrs' => ['maxlength' => 150]],
            'seo_description' => ['label' => 'Description', 'type' => 'textarea', 'rows' => 2, 'value' => $item['seo_description'] ?? '', 'help' => 'The beginning of its description when empty.', 'attrs' => ['maxlength' => 300]],
        ], 'Save', 'Name, description, images and specifications come from the catalogue.');
    }

    public function listing(string $id): void
    {
        $this->act('shop.listings', 'shop.listing.update', function (Connection $db) use ($id): array {
            Listings::save($db, $id, [
                'status' => $this->text('is_published') === '1' ? 'published' : 'draft', 'badge' => $this->text('badge', 24), 'slug' => $this->text('slug', 150),
                'seo_title' => $this->text('seo_title', 150), 'seo_description' => $this->text('seo_description', 300),
            ]);

            return $this->saved($db, $id);
        });
    }

    public function pricesForm(string $id): void
    {
        $this->requirePermission('shop.prices');
        $item   = $this->item($id);
        $offers = Listings::offers($this->connection(), $item);
        $sales  = array_values(array_filter($offers, static fn(array $offer): bool => $offer['sale_price'] !== null));
        $this->renderPartial('modules/shop/admin/_prices_form', ['item' => $item, 'offers' => $offers, 'period' => self::periodFields($sales[0]['sale_from'] ?? null, $sales[0]['sale_until'] ?? null)]);
    }

    public function prices(string $id): void
    {
        $this->act('shop.prices', 'shop.price.update', function (Connection $db) use ($id): array {
            $prices = [];
            foreach ($this->rows(['product_id', 'price', 'sale_price']) as $row) {
                $prices[$row['product_id']] = ['price' => self::amount($row['price']), 'sale_price' => self::amount($row['sale_price'])];
            }
            Prices::save($db, $id, $prices, Prices::time($this->text('sale_from')), Prices::time($this->text('sale_until')));

            return $this->saved($db, $id, 'Prices of ');
        });
    }

    public function saleForm(): void
    {
        $this->requirePermission('shop.prices');
        $scopes = ['all' => 'All products of the shop'];
        foreach (Collections::list($this->connection()) as $collection) {
            $scopes["collection:{$collection['id']}"] = "Collection: {$collection['name']}";
        }
        foreach (Categories::options($this->connection()) as $id => $path) {
            $scopes["category:{$id}"] = "Category: {$path}";
        }
        $this->ask('/admin/shop/sale', [
            'scope'   => ['label' => 'Products', 'type' => 'select', 'options' => $scopes, 'searchable' => true, 'col' => 'col-md-8'],
            'percent' => ['label' => 'Discount in percent', 'type' => 'number', 'col' => 'col-md-4', 'help' => 'Leave it empty to end their sale.', 'attrs' => ['min' => 1, 'max' => 95]],
        ] + self::periodFields(), 'Apply', 'The discount is taken off the price without a sale, and replaces a sale these products already have.');
    }

    public function sale(): void
    {
        $this->act('shop.prices', 'shop.price.sale', function (Connection $db): array {
            [$kind, $id] = explode(':', $this->text('scope')) + [1 => ''];
            $set         = match ($kind) {
                'all'        => [],
                'category'   => ['category_id' => $id],
                'collection' => Collections::set(Model::on($db, 'shop_collections')->where('id', $id)->whereNull('deleted_at')->get(1) ?: throw new \DomainException('This collection no longer exists.')),
                default      => throw new \DomainException('Choose the products.'),
            };
            $percent = $this->text('percent') === '' ? null : (int) $this->text('percent');
            $changed = Prices::sale($db, [$set], $percent, Prices::time($this->text('sale_from')), Prices::time($this->text('sale_until')));

            return ['message' => ($percent === null ? 'Sale ended for ' : "{$percent}% off for ") . ($changed === 1 ? '1 product.' : "{$changed} products and variants."), 'details' => ['scope' => $this->text('scope'), 'percent' => $percent, 'changed' => $changed]];
        });
    }

    public function linksForm(string $id): void
    {
        $this->requirePermission('shop.channels');
        $item = $this->item($id);
        $this->renderPartial('modules/shop/admin/_links_form', [
            'item'     => $item, 'links' => Channels::links($this->connection(), $item['listing_id'], true), 'channels' => Channels::list($this->connection()),
            'variants' => $item['kind'] === 'group' ? array_map(static fn(array $offer): string => implode(' / ', $offer['values']), array_column(Listings::offers($this->connection(), $item), null, 'product_id')) : [],
        ]);
    }

    public function links(string $id): void
    {
        $this->act('shop.channels', 'shop.links.update', function (Connection $db) use ($id): array {
            $links = [];
            foreach ($this->rows(['channel_id', 'variant_id', 'url', 'link_price']) as $row) {
                if ($row['url'] !== '') {
                    $links[] = ['channel_id' => $row['channel_id'], 'product_id' => $row['variant_id'] ?: null, 'url' => $row['url'], 'price' => self::amount($row['link_price'])];
                }
            }
            Channels::saveLinks($db, $id, $links);

            return $this->saved($db, $id, 'Links of ');
        });
    }

    public function importLinksForm(): void
    {
        $this->requirePermission('shop.channels');
        $this->renderPartial('modules/shop/admin/_import_form', ['columns' => array_column(Channels::list($this->connection()), 'slug'), 'maxRows' => Channels::MAX_ROWS]);
    }

    public function importLinks(): void
    {
        set_time_limit(300);
        $this->act('shop.channels', 'shop.links.import', function (Connection $db): array {
            $changed = Channels::import($db, $this->uploadedCsv());

            return ['message' => $changed === 1 ? 'Links of 1 product saved.' : "Links of {$changed} products saved.", 'details' => ['products' => $changed]];
        });
    }

    public function exportLinks(): void
    {
        $this->requirePermission('shop.view');
        set_time_limit(300);
        Auth::audit('shop.links.export', $this->module);
        $rows   = Channels::export($this->connection());
        $header = $rows->current();
        $rows->next();
        $this->csv('marketplace-links-' . date('Ymd'), $header, new \NoRewindIterator($rows));
    }

    private function status(string $id, string $status, string $message): never
    {
        $this->act('shop.listings', $status === 'published' ? 'shop.listing.publish' : 'shop.listing.unpublish', static function (Connection $db) use ($id, $status, $message): array {
            Listings::save($db, $id, ['status' => $status]);
            $name = Listings::item($db, $id)['name'];

            return ['message' => "\"{$name}\" {$message}", 'id' => $id, 'details' => ['name' => $name]];
        });
    }

    /** @return array{message: string, id: string, details: array} */
    private function saved(Connection $db, string $id, string $what = ''): array
    {
        $name = Listings::item($db, $id)['name'];

        return ['message' => "{$what}\"{$name}\" saved.", 'id' => $id, 'details' => ['name' => $name]];
    }

    private function item(string $id): array
    {
        try {
            return Listings::item($this->connection(), $id);
        } catch (\DomainException $e) {
            $this->json(['success' => false, 'message' => $e->getMessage()], 404);
        }
    }
}
