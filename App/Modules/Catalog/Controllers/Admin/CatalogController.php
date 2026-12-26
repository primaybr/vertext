<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Controllers\Admin;

use App\CMS\Auth;
use App\CMS\ModuleLoader;
use App\CMS\Money;
use App\Controllers\Admin\CrudController;
use App\Modules\Catalog\Categories;
use App\Modules\Catalog\Details;
use App\Modules\Catalog\Products;
use Core\Model;

/** Form fields that products, groups and categories share. */
abstract class CatalogController extends CrudController
{
    protected string $module = 'catalog';

    /** @return array Field for the category of a record */
    protected function categoryField(?string $value, string $label = 'Category', string $col = 'col-md-4'): array
    {
        return ['label' => $label, 'type' => 'select', 'options' => ['' => '- None -'] + Categories::options((new Model('erp_product_categories'))->db), 'searchable' => true, 'value' => $value ?? '', 'col' => $col];
    }

    /** Field to choose images, or none for people who cannot open the media library. @return array<string, array> */
    protected function imagesField(array $record, string $label = 'Images', int $max = Details::MAX_IMAGES, string $help = 'The first one is the main image.'): array
    {
        if (!ModuleLoader::isEnabled('media') || !Auth::can('media.view')) {
            return [];
        }

        return ['images' => ['label' => $label, 'type' => 'images', 'max' => $max, 'help' => $help, 'value' => Details::withPictures([$record], $this->baseUrl)[0]['pictures']]];
    }

    protected function specificationsField(array $record): array
    {
        return ['label' => 'Specifications', 'type' => 'textarea', 'rows' => 4, 'value' => Details::text($record['specifications'] ?? '[]'), 'help' => 'One per line, such as "Material: Cotton".'];
    }

    /** @return array<string, array> Type, unit, price and weight, and what other modules add */
    protected function tradeFields(array $product): array
    {
        $units = [];
        foreach ($this->db('erp_units')->orderBy('name', 'ASC')->get() ?: [] as $unit) {
            if ($unit['deleted_at'] === null || $unit['id'] === ($product['unit_id'] ?? null)) {
                $units[$unit['id']] = "{$unit['name']} ({$unit['code']})";
            }
        }
        $types  = ['stock' => 'Goods', 'service' => 'Service'];
        $fixed  = static fn(string $label, string $value): array => ['label' => $label, 'value' => $value, 'col' => 'col-md-4', 'help' => 'Fixed because there are stock movements.', 'attrs' => ['disabled' => true]];
        $fields = ($product['has_history'] ?? false ? [
            'type'    => $fixed('Type', $types[$product['type']]),
            'unit_id' => $fixed('Unit', $units[$product['unit_id']]),
        ] : [
            'type'    => ['label' => 'Type', 'type' => 'select', 'options' => $types, 'value' => $product['type'] ?? 'stock', 'col' => 'col-md-4'],
            'unit_id' => ['label' => 'Unit', 'type' => 'select', 'options' => $units, 'searchable' => true, 'value' => $product['unit_id'] ?? '', 'col' => 'col-md-4'],
        ]) + ['sales_price' => $this->numberField('Sales price', $product['sales_price'] ?? null, 'col-md-4')];
        foreach (Products::handlers('fields') as $more) {
            $fields += $more($product);
        }

        return $fields;
    }

    /** @return array<string, array> */
    protected function measureFields(array $product): array
    {
        $fields = [];
        foreach (Details::MEASURES as $column => [$label]) {
            $fields[$column] = $this->numberField($label, $product[$column] ?? null, 'col-6 col-md-3');
        }

        return $fields;
    }

    /** What was entered in tradeFields() and measureFields(). */
    protected function postedTrade(): array
    {
        $data = ['sales_price' => $this->text('sales_price') === '' ? '0' : Money::parse($this->text('sales_price'))];
        foreach (['type', 'unit_id'] as $field) {
            if ($this->text($field) !== '') { // not posted once they are fixed
                $data[$field] = $this->text($field);
            }
        }
        foreach (array_keys(Details::MEASURES) as $column) {
            $data[$column] = $this->text($column) === '' ? null : Money::parse($this->text($column));
        }
        foreach (Products::handlers('input') as $input) {
            $data += $input($this->text(...));
        }

        return $data;
    }

    /** What was entered in the fields for description, specifications and images. */
    protected function postedDetails(): array
    {
        return ['description' => $this->text('description', 5000), 'specifications' => Details::specifications($this->text('specifications', 30000))]
            + (($images = $this->list('images')) !== null ? ['images' => array_filter($images)] : []); // not posted without access to the media library
    }

    /** What was chosen in GroupsController::optionFields(). @return array<string, string> Option => value */
    protected function postedOptions(array $group): array
    {
        $values = [];
        foreach (Details::decode($group['options'] ?? '[]') as $i => $option) {
            $values[$option['name']] = $this->text("option_{$i}");
        }

        return $values;
    }

    private function numberField(string $label, ?string $value, string $col): array
    {
        return ['label' => $label, 'value' => $value === null || Money::isZero($value) ? '' : Money::plain($value), 'col' => $col, 'attrs' => ['inputmode' => 'decimal']];
    }
}
