<?php

declare(strict_types=1);

namespace App\Modules\ErpSales;

use App\CMS\Hooks;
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

/** Quotes and sales orders: a quote becomes an order when the customer accepts it. Neither books anything. */
final class Orders
{
    public const SEQUENCE       = 'sales-order';
    public const QUOTE_SEQUENCE = 'sales-quote';

    public const STATUSES = ['draft' => 'Draft', 'quoted' => 'Quoted', 'pending' => 'Waiting for approval', 'confirmed' => 'Confirmed', 'closed' => 'Closed', 'declined' => 'Declined', 'cancelled' => 'Cancelled'];

    /**
     * Create a draft, or replace the content of one.
     *
     * @param array{customer_id: string, order_date: string, valid_until?: string, expected_on?: string, warehouse_id: string, reference?: string, note?: string} $data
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
        foreach (['valid_until', 'expected_on'] as $field) {
            $data[$field] = ($data[$field] ?? '') ?: null;
            if ($data[$field] !== null) {
                Period::checkDate($data[$field]);
            }
        }
        if ($data['valid_until'] !== null && $data['valid_until'] < $data['order_date']) {
            throw new \DomainException('A quote cannot end before its own date.');
        }
        $totals = Totals::calculate($db, $data['order_date'], DocumentLines::resolve($db, 'sales', $rows));
        $row    = [
            'customer_id' => self::customer($db, $data['customer_id'])['id'], 'order_date' => $data['order_date'], 'valid_until' => $data['valid_until'], 'expected_on' => $data['expected_on'],
            'warehouse_id' => self::warehouse($db, $data['warehouse_id']), 'reference' => $data['reference'] ?? '', 'note' => $data['note'] ?? '',
            'net' => $totals['net'], 'tax' => $totals['tax'], 'total' => $totals['total'], 'taxes' => json_encode($totals['taxes'], JSON_THROW_ON_ERROR),
        ];
        if ($id === null) {
            $id = (string) Model::on($db, 'erp_sales_orders')->save($row + ['status' => 'draft']);
        } else {
            Model::on($db, 'erp_sales_orders')->where('id', $id)->update($row);
            Model::on($db, 'erp_sales_order_lines')->where('order_id', $id)->delete();
        }
        foreach ($totals['lines'] as $i => $line) {
            Model::on($db, 'erp_sales_order_lines')->save(['is_stock' => $line['is_stock'] ? 1 : 0, 'order_id' => $id, 'position' => $i + 1] + $line);
        }

        return $id;
    }

    /** Fix a draft as a quote with a number, to be sent to the customer. */
    public static function quote(Connection $db, string $id): void
    {
        $order = self::lock($db, $id, 'draft');
        if ($order['number'] !== null) {
            throw new \DomainException('This is already an order. Confirm it again instead.');
        }
        self::checkSetup();
        Tx::advance($db, 'erp_sales_orders', $id, 'draft', 'quoted', ['quote_number' => $order['quote_number'] ?? Sequence::next($db, self::QUOTE_SEQUENCE, $order['order_date'])] + self::snapshot($db, Contacts::lock($db, $order['customer_id'])));
    }

    public static function decline(Connection $db, string $id): void
    {
        self::lock($db, $id, 'quoted');
        Tx::advance($db, 'erp_sales_orders', $id, 'quoted', 'declined');
    }

    /**
     * Confirm a draft or an accepted quote, or ask for approval if the rules want that.
     *
     * @param bool $mayExceed Whether this user may go above the customer's credit limit
     * @return bool Whether it is confirmed now
     */
    public static function submit(Connection $db, string $id, ?string $userId, bool $mayExceed = false): bool
    {
        $order    = self::lock($db, $id, 'draft', 'quoted');
        $customer = self::customer($db, $order['customer_id']); // locked, so two orders cannot use the same credit
        self::checkSetup();
        if (!$mayExceed && $customer['credit_limit'] !== null) {
            $owed = Money::add(self::exposure($db, $customer['id']), $order['total']);
            if (Money::cmp($owed, $customer['credit_limit']) > 0) {
                throw new \DomainException("With this order \"{$customer['name']}\" would owe " . Money::withSymbol($owed) . ', more than the credit limit of ' . Money::withSymbol($customer['credit_limit'])
                    . '. Someone who may exceed credit limits has to confirm it.');
            }
        }
        if (!Approvals::isNeeded($db, self::SEQUENCE, $order['total'])) {
            self::confirm($db, $order);
            return true;
        }
        Tx::advance($db, 'erp_sales_orders', $id, $order['status'], 'pending');
        Approvals::request($db, self::SEQUENCE, ['document_id' => $id, 'title' => "Sale to {$customer['name']}", 'url' => self::url($id), 'amount' => $order['total']], $userId);

        return false;
    }

    /** Called by Approvals within the transaction of the decision. @return ?callable What to do once it is saved */
    public static function approvalDecided(Connection $db, array $approval, bool $approved): ?callable
    {
        $order = self::lock($db, $approval['document_id'], 'pending');
        $approved ? self::confirm($db, $order) : Tx::advance($db, 'erp_sales_orders', $order['id'], 'pending', 'draft');

        return $approved ? static fn() => self::announce($order['id']) : null;
    }

    private static function confirm(Connection $db, array $order): void
    {
        Company::lockCurrency($db);
        Tx::advance($db, 'erp_sales_orders', $order['id'], $order['status'], 'confirmed', [
            'number' => $order['number'] ?? Sequence::next($db, self::SEQUENCE, $order['order_date']), 'confirmed_at' => date('Y-m-d H:i:s'),
        ] + self::snapshot($db, Contacts::lock($db, $order['customer_id'])));
    }

    /** Tell other modules and webhooks. Call it once everything is saved. */
    public static function announce(string $id): void
    {
        $order = (new Model('erp_sales_orders'))->where('id', $id)->get(1);
        if ($order && $order['status'] === 'confirmed') {
            Hooks::dispatch('erp.sales.confirmed', ['id' => $id] + array_intersect_key($order, array_flip(['number', 'order_date', 'customer_name', 'net', 'tax', 'total'])));
        }
    }

    /**
     * What a customer owes: open items in the books, and confirmed orders that are not invoiced yet.
     */
    public static function exposure(Connection $db, string $customerId): string
    {
        $db->query("SELECT COALESCE((SELECT SUM(l.debit - l.credit) FROM erp_journal_lines l JOIN erp_journals j ON j.id = l.journal_id JOIN erp_accounts a ON a.id = l.account_id
                        WHERE j.status = 'posted' AND a.category = 'receivable' AND l.contact_id = :contact), 0)
                    + COALESCE((SELECT SUM(l.net * (l.quantity - l.invoiced_quantity) / l.quantity * o.total / o.net) FROM erp_sales_order_lines l JOIN erp_sales_orders o ON o.id = l.order_id
                        WHERE o.status = 'confirmed' AND o.net > 0 AND o.customer_id = :customer), 0) AS owed");
        $db->arrayBind([':contact' => $customerId, ':customer' => $customerId]);

        return Money::toCurrency((string) $db->single()['owed']);
    }

    /** Take a quote or order back to change it, as long as nothing was entered for it. */
    public static function toDraft(Connection $db, string $id): void
    {
        $order = self::lock($db, $id, 'quoted', 'declined', 'pending', 'confirmed');
        if (self::has($db, 'erp_sales_deliveries', $id) || self::has($db, 'erp_sales_invoices', $id)) {
            throw new \DomainException('There are deliveries or invoices for this order, so it cannot be changed. Close it and write a new one for the difference.');
        }
        Approvals::withdraw($db, self::SEQUENCE, $id);
        Tx::advance($db, 'erp_sales_orders', $id, $order['status'], 'draft');
    }

    public static function cancel(Connection $db, string $id): void
    {
        $order = self::lock($db, $id, 'draft', 'pending', 'confirmed');
        if ($order['status'] === 'draft' && $order['number'] === null && $order['quote_number'] === null) {
            throw new \DomainException('This is only a draft. Delete it instead.');
        }
        foreach (self::lines($db, $id) as $line) {
            if (!Money::isZero($line['delivered_quantity']) || !Money::isZero($line['invoiced_quantity'])) {
                throw new \DomainException('Something was delivered or invoiced for this order. Reverse that first, or close the order.');
            }
        }
        self::noDraftInvoices($db, $id);
        Approvals::withdraw($db, self::SEQUENCE, $id);
        Tx::advance($db, 'erp_sales_orders', $id, $order['status'], 'cancelled');
    }

    /** Nothing more will be delivered. What was delivered has to be invoiced first, so that nothing is forgotten. */
    public static function close(Connection $db, string $id): void
    {
        self::lock($db, $id, 'confirmed');
        foreach (self::lines($db, $id) as $line) {
            // Free goods need no invoice
            if ($line['is_stock'] && !Money::isZero($line['net']) && Money::cmp($line['delivered_quantity'], $line['invoiced_quantity']) !== 0) {
                throw new \DomainException("\"{$line['description']}\": " . Money::plain($line['delivered_quantity']) . ' delivered and ' . Money::plain($line['invoiced_quantity']) . ' invoiced. Both have to be the same before the order can be closed.');
            }
        }
        self::noDraftInvoices($db, $id);
        Tx::advance($db, 'erp_sales_orders', $id, 'confirmed', 'closed');
    }

    public static function reopen(Connection $db, string $id): void
    {
        self::lock($db, $id, 'closed');
        Tx::advance($db, 'erp_sales_orders', $id, 'closed', 'confirmed');
    }

    public static function deleteDraft(Connection $db, string $id): void
    {
        $order = self::lock($db, $id, 'draft');
        if ($order['number'] !== null || $order['quote_number'] !== null) {
            throw new \DomainException('This already has a number. Cancel it instead.');
        }
        Model::on($db, 'erp_sales_orders')->where('id', $id)->delete();
    }

    /** @throws \DomainException When it is missing or in none of these states */
    public static function lock(Connection $db, string $id, string ...$statuses): array
    {
        Tx::require($db);
        $db->query('SELECT * FROM erp_sales_orders WHERE id = :id FOR UPDATE');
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
        return array_column(Model::on($db, 'erp_sales_order_lines')
            ->select('erp_sales_order_lines.*, erp_products.code AS product_code, erp_units.code AS unit, erp_accounts.code AS account_code, erp_accounts.name AS account_name, erp_taxes.name AS tax_name')
            ->join('erp_products', 'erp_products.id = erp_sales_order_lines.product_id', 'LEFT')->join('erp_units', 'erp_units.id = erp_products.unit_id', 'LEFT')
            ->join('erp_accounts', 'erp_accounts.id = erp_sales_order_lines.account_id', 'LEFT')->join('erp_taxes', 'erp_taxes.id = erp_sales_order_lines.tax_id', 'LEFT')
            ->where('erp_sales_order_lines.order_id', $id)->orderBy('erp_sales_order_lines.position', 'ASC')->get() ?: [], null, 'id');
    }

    /**
     * The customer, locked until the transaction ends.
     *
     * @param bool $isOrdered Whether an order was confirmed for them: it can be finished even if they were retired since
     */
    public static function customer(Connection $db, string $id, bool $isOrdered = false): array
    {
        $customer = preg_match('/^[a-f0-9\-]{36}$/D', $id) === 1 ? Contacts::lock($db, $id, $isOrdered) : throw new \DomainException('Choose a customer.');

        return $customer['is_customer'] || $isOrdered ? $customer : throw new \DomainException("\"{$customer['name']}\" is not a customer.");
    }

    public static function warehouse(Connection $db, string $id): string
    {
        $warehouse = preg_match('/^[a-f0-9\-]{36}$/D', $id) === 1 ? Model::on($db, 'erp_warehouses')->where('id', $id)->where('is_active', 1)->get(1) : null;

        return $warehouse['id'] ?? throw new \DomainException('Choose a warehouse.');
    }

    /** Name and addresses as they are now, so later changes do not alter the document. */
    public static function snapshot(Connection $db, array $customer): array
    {
        $address = static function (string $flag) use ($db, $customer): ?string {
            $row = Model::on($db, 'erp_contact_addresses')->where('contact_id', $customer['id'])->where($flag, 1)->get(1);

            return $row ? trim("{$row['address']}\n" . trim("{$row['postal_code']} {$row['city']}")) : null;
        };
        $billing = $address('is_billing') ?? '';

        return ['customer_name' => $customer['name'], 'customer_address' => $billing, 'delivery_address' => $address('is_shipping') ?? $billing];
    }

    public static function url(string $id): string
    {
        return "/admin/erp/sales/orders/{$id}";
    }

    private static function checkSetup(): void
    {
        if (Company::current()['setup_at'] === null) {
            throw new \DomainException('Finish the company setup first, under Company > Overview.');
        }
    }

    private static function has(Connection $db, string $table, string $orderId): bool
    {
        return (bool) Model::on($db, $table)->select('id')->where('order_id', $orderId)->get(1);
    }

    private static function noDraftInvoices(Connection $db, string $id): void
    {
        if (Model::on($db, 'erp_sales_invoices')->select('id')->where('order_id', $id)->where('status', 'draft')->get(1)) {
            throw new \DomainException('There is a draft invoice for this order. Post or delete it first.');
        }
    }
}
