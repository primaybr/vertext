<?php

declare(strict_types=1);

namespace App\Modules\ErpInventory;

use App\CMS\Auth;
use App\Modules\Catalog\Products as Catalog;
use App\Modules\ErpCore\Company;
use App\Modules\ErpCore\Money;
use App\Modules\ErpCore\Sequence;
use Core\Database\Connection;
use Core\Model;

/** What the ERP adds to a product of the catalogue: taxes, purchase price and reorder level. Declared under "catalog" in module.json. */
final class ProductFields
{
    public const SEQUENCE = 'product';

    private const COLUMNS = ['sales_tax_id' => null, 'purchase_price' => null, 'purchase_tax_id' => null, 'min_stock' => null];

    public static function fields(array $product): array
    {
        if (!Auth::can('erp.inventory.products')) {
            return [];
        }
        $taxes = ['' => '- None -'];
        foreach ((new Model('erp_taxes'))->orderBy('name', 'ASC')->get() ?: [] as $tax) {
            if ($tax['deleted_at'] === null || in_array($tax['id'], [$product['sales_tax_id'] ?? null, $product['purchase_tax_id'] ?? null], true)) {
                $taxes[$tax['id']] = $tax['name'];
            }
        }
        $number = static fn(string $label, string $column, string $help): array => [
            'label' => $label, 'value' => Money::isZero($product[$column] ?? '0') ? '' : Money::plain($product[$column]), 'col' => 'col-md-6', 'help' => $help, 'attrs' => ['inputmode' => 'decimal'],
        ];
        $tax = static fn(string $label, string $column): array => ['label' => $label, 'type' => 'select', 'options' => $taxes, 'value' => $product[$column] ?? '', 'col' => 'col-md-6'];

        return [
            'sales_tax_id'    => $tax('Sales tax', 'sales_tax_id') + ['help' => 'Added to the sales price, which is without tax.'],
            'purchase_price'  => $number('Purchase price', 'purchase_price', 'Without tax.'),
            'purchase_tax_id' => $tax('Purchase tax', 'purchase_tax_id'),
            'min_stock'       => $number('Reorder at', 'min_stock', 'Warns when this much or less is left. Leave empty for no warning.'),
        ];
    }

    public static function input(callable $text): array
    {
        if (!Auth::can('erp.inventory.products')) {
            return [];
        }

        return [
            'sales_tax_id'    => $text('sales_tax_id') ?: null,
            'purchase_price'  => $text('purchase_price') === '' ? '0' : Money::parse($text('purchase_price')),
            'purchase_tax_id' => $text('purchase_tax_id') ?: null,
            'min_stock'       => $text('min_stock') === '' ? null : Money::parse($text('min_stock')),
        ];
    }

    public static function check(Connection $db, array $product, array $data, ?array $current): array
    {
        $own = array_intersect_key($data, self::COLUMNS);
        foreach (['sales_tax_id' => 'sales tax', 'purchase_tax_id' => 'purchase tax'] as $column => $label) {
            if (isset($own[$column])) {
                Catalog::checkChoice($db, 'erp_taxes', $label, $own[$column], $current[$column] ?? null);
            }
        }
        if (Money::cmp($own['purchase_price'] ?? '0', '0') < 0) {
            throw new \DomainException('The purchase price cannot be negative.');
        }
        if ($product['type'] === 'service') {
            $own['min_stock'] = null;
        }
        $level = ($own + ($current ?? self::COLUMNS))['min_stock'];
        if ($level !== null) {
            Stock::checkQuantity($db, $product['unit_id'], $level);
            if (Money::cmp($level, '0') <= 0) {
                throw new \DomainException('The reorder level has to be more than zero. Leave it empty for no warning.');
            }
        }

        return $level === ($current['min_stock'] ?? null) ? $own : $own + ['low_announced_at' => null];
    }

    /** Columns for the import and export of products. */
    public static function csv(Connection $db): array
    {
        if (!Auth::can('erp.inventory.products')) {
            return [];
        }
        $taxes  = array_column(Model::on($db, 'erp_taxes')->select('id, code')->whereNull('deleted_at')->orderBy('code', 'ASC')->get() ?: [], 'code', 'id');
        $number = static fn(?string $value): string => $value === null ? '' : Money::plain($value);
        $tax    = static fn(string $column): array => [
            'export' => static fn(array $product): string => $taxes[$product[$column] ?? ''] ?? '',
            'import' => static fn(string $code): array => [$column => $code === '' ? null : (array_search(strtoupper($code), array_map(strtoupper(...), $taxes), true)
                ?: throw new \DomainException("There is no tax \"{$code}\". Possible are: " . implode(', ', $taxes) . '.'))],
        ];

        return [
            'sales_tax'      => $tax('sales_tax_id'),
            'purchase_price' => ['export' => static fn(array $product): string => $number($product['purchase_price']), 'import' => static fn(string $cell): array => $cell === '' ? [] : ['purchase_price' => Money::parse($cell)]],
            'purchase_tax'   => $tax('purchase_tax_id'),
            'min_stock'      => ['export' => static fn(array $product): string => $number($product['min_stock']), 'import' => static fn(string $cell): array => ['min_stock' => $cell === '' ? null : Money::parse($cell)]],
        ];
    }

    /** SQL for the sales price with the sales tax of today, as Tax::calculate() adds it. A tax without a rate yet adds nothing. */
    public static function priceSql(string $alias): string
    {
        $decimals = (int) Company::current()['currency_decimals'];
        $net      = "ROUND({$alias}.sales_price, {$decimals})";

        return "({$net} + COALESCE((SELECT ROUND({$net} * r.base_numerator * r.rate / (r.base_denominator * 100), {$decimals}) FROM erp_tax_rates r
            WHERE r.tax_id = {$alias}.sales_tax_id AND r.valid_from <= '" . date('Y-m-d') . "' ORDER BY r.valid_from DESC LIMIT 1), 0))";
    }

    /** The next code, following Admin > ERP > Document Numbers. */
    public static function number(Connection $db): string
    {
        return Sequence::next($db, self::SEQUENCE, date('Y-m-d'));
    }

    public static function delete(Connection $db, array $product): void
    {
        $stock = Model::on($db, 'erp_stock_totals')->where('product_id', $product['id'])->get(1);
        if ($stock && !Money::isZero($stock['quantity'])) {
            throw new \DomainException("\"{$product['name']}\" is still in stock. Deactivate it, or book the stock out first.");
        }
    }
}
