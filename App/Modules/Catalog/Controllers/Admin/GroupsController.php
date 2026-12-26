<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Controllers\Admin;

use App\Modules\Catalog\Details;
use App\Modules\Catalog\Groups;
use App\Modules\Catalog\Products;
use Core\Database\Connection;
use Core\Model;

/** Products with variants, such as a shirt in several sizes and colours. */
class GroupsController extends CatalogController
{
    private const PER_PAGE = 30;

    public function index(): void
    {
        $this->requirePermission('catalog.view');
        $db     = ($orm = new Model('catalog_product_groups'))->db;
        $search = $this->query('search');
        $pager  = $this->pager(Groups::count($db, $search), self::PER_PAGE);

        $this->adminRender('modules/catalog/admin/groups', [
            'groups' => Details::withPictures(Groups::list($db, $search, self::PER_PAGE, $pager['offset']), $this->baseUrl, true), 'search' => $search,
        ] + $pager, 'Variants', 'catalog.groups');
    }

    public function show(string $id): void
    {
        $this->requirePermission('catalog.view');
        $db    = ($orm = new Model('catalog_product_groups'))->db;
        $group = $orm->select('catalog_product_groups.*, c.name AS category_name')->join('erp_product_categories c', 'c.id = catalog_product_groups.category_id', 'LEFT')
            ->where('catalog_product_groups.id', $id)->whereNull('catalog_product_groups.deleted_at')->get(1);
        if (!$group) {
            $this->flash('error', 'This product with variants no longer exists.');
            $this->redirect($this->baseUrl . '/admin/catalog/groups');
        }

        $this->adminRender('modules/catalog/admin/group', [
            'group'    => Details::withPictures([$group], $this->baseUrl)[0], 'options' => Details::decode($group['options']), 'specifications' => Details::decode($group['specifications']),
            'variants' => Details::withPictures(Groups::variants($db, $group), $this->baseUrl, true), 'missing' => count(Groups::missing($db, $group)),
        ], $group['name'], 'catalog.groups');
    }

    public function form(string $id = ''): void
    {
        $this->requirePermission('catalog.manage');
        $group   = $id === '' ? [] : $this->find('catalog_product_groups', $id);
        $options = Details::decode($group['options'] ?? '[]');
        $fields  = [
            'name'        => ['label' => 'Name', 'value' => $group['name'] ?? '', 'attrs' => ['maxlength' => Groups::MAX_NAME, 'required' => true]],
            'category_id' => $this->categoryField($group['category_id'] ?? null, 'Category', 'col-md-6'),
            'brand'       => ['label' => 'Brand', 'value' => $group['brand'] ?? '', 'col' => 'col-md-6', 'attrs' => ['maxlength' => 100]],
            'h-options'   => ['label' => 'Options', 'type' => 'heading', 'help' => 'What customers choose, such as "Size" with one value per line: S, M, L.'],
        ];
        for ($i = 0; $i < Groups::MAX_OPTIONS; $i++) {
            $fields["option_name_{$i}"]   = ['label' => 'Option ' . ($i + 1), 'value' => $options[$i]['name'] ?? '', 'col' => 'col-md-4', 'attrs' => ['maxlength' => Groups::MAX_VALUE, 'required' => $i === 0]];
            $fields["option_values_{$i}"] = ['label' => 'Values', 'type' => 'textarea', 'rows' => 3, 'value' => implode("\n", $options[$i]['values'] ?? []), 'col' => 'col-md-8', 'attrs' => ['required' => $i === 0]];
        }
        $this->ask('/admin/catalog/groups/' . ($id === '' ? 'store' : "{$id}/update"), $fields + ['h-details' => ['label' => 'Details', 'type' => 'heading']] + $this->imagesField($group) + [
            'description'    => ['label' => 'Description', 'type' => 'textarea', 'value' => $group['description'] ?? '', 'attrs' => ['maxlength' => 5000]],
            'specifications' => $this->specificationsField($group),
        ]);
    }

    public function store(string $id = ''): void
    {
        $this->act('catalog.manage', $id === '' ? 'catalog.group.create' : 'catalog.group.update', function (Connection $db) use ($id): array {
            $rows = [];
            for ($i = 0; $i < Groups::MAX_OPTIONS; $i++) {
                $rows[] = [$this->text("option_name_{$i}"), $this->text("option_values_{$i}", 5000)];
            }
            $name  = $this->text('name');
            $saved = Groups::save($db, $id === '' ? null : $id, [
                'name' => $name, 'category_id' => $this->text('category_id') ?: null, 'brand' => $this->text('brand', 100), 'options' => Groups::options($rows),
            ] + $this->postedDetails());

            return ['message' => "\"{$name}\" saved.", 'id' => $saved, 'details' => ['name' => $name]] + ($id === '' ? ['redirect' => "/admin/catalog/groups/{$saved}"] : []);
        });
    }

    public function delete(string $id): void
    {
        $this->act('catalog.manage', 'catalog.group.delete', static function (Connection $db) use ($id): array {
            $group = Groups::trash($db, $id);

            return ['message' => "\"{$group['name']}\" moved to the trash. Its variants are separate products now.", 'id' => $id, 'details' => ['name' => $group['name']]];
        });
    }

    public function variantsForm(string $id): void
    {
        $this->requirePermission('catalog.manage');
        $group    = $this->find('catalog_product_groups', $id);
        $db       = ($orm = new Model('catalog_product_groups'))->db;
        $variants = Groups::variants($db, $group);
        $choices  = [];
        foreach (Groups::missing($db, $group) as $values) {
            $choices[implode('; ', $values)] = implode(' / ', $values);
        }
        $like = $variants === [] ? [] : ['has_history' => false] + end($variants);

        $this->ask("/admin/catalog/groups/{$id}/variants", [
            'variants' => ['label' => 'Variants', 'type' => 'checks', 'options' => $choices, 'value' => $variants === [] ? array_map(strval(...), array_keys($choices)) : []],
            'prefix'   => ['label' => 'Codes begin with', 'help' => 'SHIRT becomes SHIRT-M-RED. Without it, the codes are numbers.', 'attrs' => ['maxlength' => 20]],
        ] + $this->tradeFields($like) + $this->measureFields($like), 'Add Variants', $choices === [] ? 'There is a variant for every combination already.' : 'All of them get these values. You can change each one afterwards.');
    }

    public function variants(string $id): void
    {
        $this->act('catalog.manage', 'catalog.group.variants', function (Connection $db) use ($id): array {
            $names        = array_column(Details::decode(Model::on($db, 'catalog_product_groups')->where('id', $id)->get(1)['options'] ?? '[]'), 'name');
            $combinations = [];
            foreach ($this->list('variants') ?? [] as $choice) {
                $values = explode('; ', $choice);
                if (count($values) !== count($names)) {
                    throw new \DomainException('The options have changed in the meantime. Reload the page and try again.');
                }
                $combinations[] = array_combine($names, $values);
            }
            $added = Groups::generate($db, $id, $combinations, $this->postedTrade(), $this->text('prefix', 20));

            return ['message' => $added === 1 ? '1 variant added.' : "{$added} variants added.", 'id' => $id, 'details' => ['variants' => $added]];
        });
    }

    public function attachForm(string $id): void
    {
        $this->requirePermission('catalog.manage');
        $this->ask("/admin/catalog/groups/{$id}/attach", [
            'product_id' => ['label' => 'Product', 'type' => 'select', 'options' => ['' => '- Choose -'], 'ajax' => '/admin/catalog/products/search?single=1'],
        ] + self::optionFields($this->find('catalog_product_groups', $id), []), 'Add', 'The product keeps its code, price and stock. Its name, category and brand become those of this product.');
    }

    public function attach(string $id): void
    {
        $this->act('catalog.manage', 'catalog.group.attach', function (Connection $db) use ($id): array {
            $product = $this->text('product_id');
            Groups::attach($db, $id, $product, $this->postedOptions(Model::on($db, 'catalog_product_groups')->where('id', $id)->get(1) ?: []));

            return ['message' => 'Variant added.', 'id' => $product, 'details' => ['group' => $id]];
        });
    }

    /** Make a variant a separate product again. */
    public function detach(string $id, string $productId): void
    {
        $this->act('catalog.manage', 'catalog.group.detach', static function (Connection $db) use ($id, $productId): array {
            if (!Model::on($db, 'erp_products')->select('id')->where('id', $productId)->where('group_id', $id)->whereNull('deleted_at')->get(1)) {
                throw new \DomainException('This variant no longer exists.');
            }
            Products::save($db, $productId, ['group_id' => null]);

            return ['message' => 'It is a separate product now.', 'id' => $productId, 'details' => ['group' => $id]];
        });
    }

    /** One select per option of a group. @return array<string, array> */
    public static function optionFields(array $group, array $values): array
    {
        $fields = [];
        foreach (Details::decode($group['options']) as $i => $option) {
            $fields["option_{$i}"] = ['label' => $option['name'], 'type' => 'select', 'options' => array_combine($option['values'], $option['values']), 'value' => $values[$option['name']] ?? '', 'col' => 'col-md-4'];
        }

        return $fields;
    }
}
