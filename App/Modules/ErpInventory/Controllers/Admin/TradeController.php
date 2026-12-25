<?php

declare(strict_types=1);

namespace App\Modules\ErpInventory\Controllers\Admin;

use App\CMS\Auth;
use App\Modules\ErpAccounting\Accounts;
use App\Modules\ErpCore\Controllers\Admin\ErpController;
use App\Modules\ErpCore\Money;

/** What the screens for buying and selling have in common. */
abstract class TradeController extends ErpController
{
    protected const PER_PAGE = 30;

    /** Address of the module, such as /admin/erp/purchasing */
    protected const URL = '';

    /** Accounts, taxes and warehouses for the selects of a document. @return array{accounts: list<array>, taxes: list<array>, warehouses: list<array>} */
    protected function choices(array $lines = []): array
    {
        $used = array_column($lines, 'tax_id');

        return [
            'accounts'   => array_filter($this->db('erp_accounts')->select('id, code, name, category')->where('is_active', 1)->orderBy('code', 'ASC')->get() ?: [], static fn(array $a): bool => !in_array($a['category'], [...Accounts::CONTROL, 'cash'], true)),
            'taxes'      => array_filter($this->db('erp_taxes')->orderBy('name', 'ASC')->get() ?: [], static fn(array $tax): bool => $tax['deleted_at'] === null || in_array($tax['id'], $used, true)),
            'warehouses' => $this->db('erp_warehouses')->where('is_active', 1)->orderBy('code', 'ASC')->get() ?: [],
        ];
    }

    /** The lines of an order or bill form, without those left empty. */
    protected function documentLines(array $more = []): array
    {
        $rows = array_filter($this->rows(['quantity', 'product_id', 'account_id', 'line_text', 'unit_price', 'discount', 'tax_id', ...$more]), static function (array $row): bool {
            $isLinked = ($row['order_line_id'] ?? '') !== '';
            unset($row['tax_id']);

            return $isLinked ? $row['quantity'] !== '' && !Money::isZero(Money::parse($row['quantity'])) : implode('', $row) !== '';
        });

        return array_values(array_map(static fn(array $row): array => ['description' => $row['line_text']] + $row, $rows));
    }

    /** The journal of a document, for those who may open it. */
    protected function journalUrl(?string $journalId): ?string
    {
        return $journalId !== null && Auth::can('erp.accounting.view') ? $this->baseUrl . "/admin/erp/accounting/journals/{$journalId}" : null;
    }

    /** Go back to a list, because what was asked for does not exist. */
    protected function missing(string $list): never
    {
        $this->flash('error', 'This document no longer exists.');
        $this->redirect($this->baseUrl . static::URL . $list);
    }

    protected static function like(string $search): string
    {
        return '%' . addcslashes($search, '%_\\') . '%';
    }
}
