<?php

declare(strict_types=1);

namespace App\Modules\ErpPurchasing;

use App\CMS\Hooks;
use App\Modules\ErpAccounting\Accounts;
use App\Modules\ErpAccounting\Booking;
use App\Modules\ErpContacts\Contacts;
use App\Modules\ErpCore\Approvals;
use App\Modules\ErpCore\Company;
use App\Modules\ErpCore\Money;
use App\Modules\ErpCore\Period;
use App\Modules\ErpCore\Sequence;
use App\Modules\ErpCore\Totals;
use App\Modules\ErpCore\Tx;
use App\Modules\ErpInventory\DocumentLines;
use Core\Database\Connection;
use Core\Model;

/** Purchase orders. An order itself books nothing; its receipts and bills do. */
final class Orders
{
    public const SEQUENCE = 'purchase-order';

    public const STATUSES = ['draft' => 'Draft', 'pending' => 'Waiting for approval', 'confirmed' => 'Confirmed', 'closed' => 'Closed', 'cancelled' => 'Cancelled'];

    /**
     * Create a draft, or replace the content of one.
     *
     * @param array{supplier_id: string, order_date: string, expected_on?: string, warehouse_id: string, reference?: string, note?: string} $data
     * @param list<array> $rows As DocumentLines::resolve() takes them
     * @throws \DomainException The message is meant for the user
     */
    public static function saveDraft(Connection $db, ?string $id, array $data, array $rows): string
    {
        Tx::require($db);
        if ($id !== null) {
            self::lock($db, $id, 'draft');
        }
        Period::checkDate($data['order_date']);
        $expected = ($data['expected_on'] ?? '') ?: null;
        if ($expected !== null) {
            Period::checkDate($expected);
        }
        $totals = Totals::calculate($db, $data['order_date'], DocumentLines::resolve($db, 'purchase', $rows));
        $row    = [
            'supplier_id' => self::supplier($db, $data['supplier_id'])['id'], 'order_date' => $data['order_date'], 'expected_on' => $expected, 'warehouse_id' => self::warehouse($db, $data['warehouse_id']),
            'reference' => $data['reference'] ?? '', 'note' => $data['note'] ?? '', 'net' => $totals['net'], 'tax' => $totals['tax'], 'total' => $totals['total'], 'taxes' => json_encode($totals['taxes'], JSON_THROW_ON_ERROR),
        ];
        if ($id === null) {
            $id = (string) Model::on($db, 'erp_purchase_orders')->save($row + ['status' => 'draft']);
        } else {
            Model::on($db, 'erp_purchase_orders')->where('id', $id)->update($row);
            Model::on($db, 'erp_purchase_order_lines')->where('order_id', $id)->delete();
        }
        foreach ($totals['lines'] as $i => $line) {
            Model::on($db, 'erp_purchase_order_lines')->save(['is_stock' => $line['is_stock'] ? 1 : 0, 'order_id' => $id, 'position' => $i + 1] + $line);
        }

        return $id;
    }

    /** Confirm a draft, or ask for approval if the rules want that. @return bool Whether it is confirmed now */
    public static function submit(Connection $db, string $id, ?string $userId): bool
    {
        $order = self::lock($db, $id, 'draft');
        self::supplier($db, $order['supplier_id']);
        if (Company::current()['setup_at'] === null) {
            throw new \DomainException('Finish the company setup first, under Company > Overview.');
        }
        if (!Approvals::isNeeded($db, self::SEQUENCE, $order['total'])) {
            self::confirm($db, $order, 'draft');
            return true;
        }
        Tx::advance($db, 'erp_purchase_orders', $id, 'draft', 'pending');
        Approvals::request($db, self::SEQUENCE, [
            'document_id' => $id, 'title' => 'Purchase from ' . Contacts::lock($db, $order['supplier_id'])['name'], 'url' => self::url($id), 'amount' => $order['total'],
        ], $userId);

        return false;
    }

    /** Called by Approvals within the transaction of the decision. @return ?callable What to do once it is saved */
    public static function approvalDecided(Connection $db, array $approval, bool $approved): ?callable
    {
        $order = self::lock($db, $approval['document_id'], 'pending');
        $approved ? self::confirm($db, $order, 'pending') : Tx::advance($db, 'erp_purchase_orders', $order['id'], 'pending', 'draft');

        return $approved ? static fn() => self::announce($order['id']) : null;
    }

    private static function confirm(Connection $db, array $order, string $from): void
    {
        $supplier = Contacts::lock($db, $order['supplier_id']);
        $address  = Model::on($db, 'erp_contact_addresses')->where('contact_id', $supplier['id'])->where('is_billing', 1)->get(1);
        Company::lockCurrency($db);
        Tx::advance($db, 'erp_purchase_orders', $order['id'], $from, 'confirmed', [
            'number' => $order['number'] ?? Sequence::next($db, self::SEQUENCE, $order['order_date']), 'confirmed_at' => date('Y-m-d H:i:s'),
            'supplier_name' => $supplier['name'], 'supplier_address' => $address ? trim("{$address['address']}\n{$address['postal_code']} {$address['city']}") : '',
        ]);
    }

    /** Tell other modules and webhooks. Call it once everything is saved. */
    public static function announce(string $id): void
    {
        $order = (new Model('erp_purchase_orders'))->where('id', $id)->get(1);
        if ($order && $order['status'] === 'confirmed') {
            Hooks::dispatch('erp.purchase.confirmed', ['id' => $id] + array_intersect_key($order, array_flip(['number', 'order_date', 'supplier_name', 'net', 'tax', 'total'])));
        }
    }

    /** Take an order back to change it, as long as nothing was entered for it. */
    public static function toDraft(Connection $db, string $id): void
    {
        $order = self::lock($db, $id, 'pending', 'confirmed');
        if (self::has($db, 'erp_purchase_receipts', $id) || self::has($db, 'erp_purchase_bills', $id)) {
            throw new \DomainException('There are receipts or bills for this order, so it cannot be changed. Close it and write a new one for the difference.');
        }
        Approvals::withdraw($db, self::SEQUENCE, $id);
        Tx::advance($db, 'erp_purchase_orders', $id, $order['status'], 'draft');
    }

    public static function cancel(Connection $db, string $id): void
    {
        $order = self::lock($db, $id, 'draft', 'pending', 'confirmed');
        if ($order['number'] === null && $order['status'] === 'draft') {
            throw new \DomainException('This is only a draft. Delete it instead.');
        }
        foreach (self::lines($db, $id) as $line) {
            if (!Money::isZero($line['received_quantity']) || !Money::isZero($line['billed_quantity'])) {
                throw new \DomainException('Goods or bills have arrived for this order. Reverse them first, or close the order.');
            }
        }
        self::noDraftBills($db, $id);
        Approvals::withdraw($db, self::SEQUENCE, $id);
        Tx::advance($db, 'erp_purchase_orders', $id, $order['status'], 'cancelled');
    }

    /** Nothing more is expected. What was received has to be billed first, so that no value is left hanging. */
    public static function close(Connection $db, string $id): void
    {
        $order = self::lock($db, $id, 'confirmed');
        $left  = '0';
        foreach (self::lines($db, $id) as $line) {
            // Free goods need no bill
            if ($line['is_stock'] && !Money::isZero($line['net']) && Money::cmp($line['received_quantity'], $line['billed_quantity']) !== 0) {
                throw new \DomainException("\"{$line['description']}\": " . Money::plain($line['received_quantity']) . ' received and ' . Money::plain($line['billed_quantity']) . ' billed. Both have to be the same before the order can be closed.');
            }
            // Reversals can leave a difference of the smallest coin although the quantities agree
            if ($line['is_stock'] && Money::cmp($line['received_value'], $line['billed_value']) !== 0) {
                $left = Money::add($left, Money::sub($line['received_value'], $line['billed_value']));
                Model::on($db, 'erp_purchase_order_lines')->where('id', $line['id'])->update(['received_value' => $line['billed_value']]);
            }
        }
        self::noDraftBills($db, $id);
        $times = (int) Model::on($db, 'erp_journals')->where('source_type', self::SEQUENCE)->where('source_id', $id)->totalRows();
        Booking::post($db, [
            'date' => date('Y-m-d'), 'description' => "Rounding of order {$order['number']}", 'reference' => $order['number'], 'source_type' => self::SEQUENCE, 'source_id' => $id, 'kind' => 'close-' . ($times + 1), 'source_url' => self::url($id),
        ], [[Accounts::forRole($db, 'goods_received'), $left], [Accounts::forRole($db, 'price_variance'), Money::sub('0', $left)]]);
        Tx::advance($db, 'erp_purchase_orders', $id, 'confirmed', 'closed');
    }

    public static function reopen(Connection $db, string $id): void
    {
        self::lock($db, $id, 'closed');
        Tx::advance($db, 'erp_purchase_orders', $id, 'closed', 'confirmed');
    }

    public static function deleteDraft(Connection $db, string $id): void
    {
        if (self::lock($db, $id, 'draft')['number'] !== null) {
            throw new \DomainException('This order already has a number. Cancel it instead.');
        }
        Model::on($db, 'erp_purchase_orders')->where('id', $id)->delete();
    }

    /** @throws \DomainException When it is missing or in none of these states */
    public static function lock(Connection $db, string $id, string ...$statuses): array
    {
        Tx::require($db);
        $db->query('SELECT * FROM erp_purchase_orders WHERE id = :id FOR UPDATE');
        $db->arrayBind([':id' => $id]);
        $order = $db->single() ?: throw new \DomainException('This order no longer exists.');
        if (!in_array($order['status'], $statuses, true)) {
            throw new \DomainException('This is not possible, because the order is ' . lcfirst(self::STATUSES[$order['status']]) . '.');
        }

        return $order;
    }

    /** @return array<string, array> Line id => line with product_code and unit */
    public static function lines(Connection $db, string $id): array
    {
        return array_column(Model::on($db, 'erp_purchase_order_lines')
            ->select('erp_purchase_order_lines.*, erp_products.code AS product_code, erp_units.code AS unit, erp_accounts.code AS account_code, erp_accounts.name AS account_name, erp_taxes.name AS tax_name')
            ->join('erp_products', 'erp_products.id = erp_purchase_order_lines.product_id', 'LEFT')->join('erp_units', 'erp_units.id = erp_products.unit_id', 'LEFT')
            ->join('erp_accounts', 'erp_accounts.id = erp_purchase_order_lines.account_id', 'LEFT')->join('erp_taxes', 'erp_taxes.id = erp_purchase_order_lines.tax_id', 'LEFT')
            ->where('erp_purchase_order_lines.order_id', $id)->orderBy('erp_purchase_order_lines.position', 'ASC')->get() ?: [], null, 'id');
    }

    /**
     * What $quantity pieces of a line cost at the price of the order. Receipts and bills both use
     * this for "goods received, not billed", which is empty again once their quantities agree.
     */
    public static function share(array $line, string $quantity): string
    {
        return Money::cmp($quantity, $line['quantity']) === 0 ? $line['net'] : Money::toCurrency(Money::div(Money::mul($line['net'], $quantity, 8), $line['quantity'], 8));
    }

    /** @param bool $isOrdered Whether an order was confirmed with them: it can be finished even if they were retired since */
    public static function supplier(Connection $db, string $id, bool $isOrdered = false): array
    {
        $supplier = preg_match('/^[a-f0-9\-]{36}$/D', $id) === 1 ? Contacts::lock($db, $id, $isOrdered) : throw new \DomainException('Choose a supplier.');

        return $supplier['is_supplier'] || $isOrdered ? $supplier : throw new \DomainException("\"{$supplier['name']}\" is not a supplier.");
    }

    public static function warehouse(Connection $db, string $id): string
    {
        $warehouse = preg_match('/^[a-f0-9\-]{36}$/D', $id) === 1 ? Model::on($db, 'erp_warehouses')->where('id', $id)->where('is_active', 1)->get(1) : null;

        return $warehouse['id'] ?? throw new \DomainException('Choose a warehouse.');
    }

    public static function url(string $id): string
    {
        return "/admin/erp/purchasing/orders/{$id}";
    }

    private static function has(Connection $db, string $table, string $orderId): bool
    {
        return (bool) Model::on($db, $table)->select('id')->where('order_id', $orderId)->get(1);
    }

    private static function noDraftBills(Connection $db, string $id): void
    {
        if (Model::on($db, 'erp_purchase_bills')->select('id')->where('order_id', $id)->where('status', 'draft')->get(1)) {
            throw new \DomainException('There is a draft bill for this order. Post or delete it first.');
        }
    }
}
