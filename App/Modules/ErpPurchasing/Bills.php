<?php

declare(strict_types=1);

namespace App\Modules\ErpPurchasing;

use App\Modules\ErpAccounting\Accounts;
use App\Modules\ErpAccounting\Booking;
use App\Modules\ErpAccounting\Ledger;
use App\Modules\ErpCore\Money;
use App\Modules\ErpCore\Period;
use App\Modules\ErpCore\Sequence;
use App\Modules\ErpCore\Totals;
use App\Modules\ErpCore\Tx;
use App\Modules\ErpInventory\DocumentLines;
use Core\Database\Connection;
use Core\Model;

/** What suppliers charge, and the credit notes that take some of it back. */
final class Bills
{
    public const SEQUENCE = ['bill' => 'purchase-bill', 'credit' => 'purchase-credit'];

    public const KINDS = ['bill' => 'Bill', 'credit' => 'Credit note'];

    /** What is not settled yet of a posted bill b; positive for bills and for credit notes */
    public const OPEN = "(CASE WHEN b.status <> 'posted' THEN 0 ELSE b.total - COALESCE((SELECT SUM(s.amount) FROM erp_settlements s WHERE s.ended_on IS NULL AND b.payable_line_id IN (s.debit_line_id, s.credit_line_id)), 0) END)";

    /**
     * Create a draft, or replace the content of one.
     *
     * @param array{kind?: string, order_id?: ?string, supplier_id?: string, bill_date: string, due_on?: string, reference: string, note?: string, rounding?: string} $data Kind and order stay as they were
     * @param list<array> $rows As DocumentLines::resolve() takes them, with "order_line_id" for lines of the order
     * @throws \DomainException The message is meant for the user
     */
    public static function saveDraft(Connection $db, ?string $id, array $data, array $rows): string
    {
        Tx::require($db);
        if ($id !== null) {
            $data = array_intersect_key(self::lock($db, $id, 'draft'), ['kind' => 1, 'order_id' => 1]) + $data;
        }
        $order    = ($data['order_id'] ?? null) === null ? null : Orders::lock($db, $data['order_id'], 'confirmed');
        $supplier = Orders::supplier($db, $order['supplier_id'] ?? $data['supplier_id'], $order !== null);
        $billDate = Period::checkDate($data['bill_date']);
        $dueOn    = ($data['due_on'] ?? '') ?: $billDate->modify("+{$supplier['payment_terms_days']} days")->format('Y-m-d');
        Period::checkDate($dueOn);
        if ($dueOn < $data['bill_date']) {
            throw new \DomainException('A bill cannot be due before its own date.');
        }
        if ($data['reference'] === '') {
            throw new \DomainException("Enter the number the supplier gave this document. It prevents entering it twice.");
        }
        self::checkReference($db, $supplier['id'], $data['kind'], $data['reference']);

        $lines    = self::resolve($db, $order, $rows);
        $totals   = Totals::calculate($db, $data['bill_date'], $lines);
        $rounding = Money::toCurrency($data['rounding'] ?? '0');
        $total    = Money::add($totals['total'], $rounding);
        if (Money::cmp($total, '0') <= 0) {
            throw new \DomainException('The total has to be more than zero.');
        }
        $row = [
            'supplier_id' => $supplier['id'], 'bill_date' => $data['bill_date'], 'due_on' => $dueOn, 'reference' => $data['reference'], 'note' => $data['note'] ?? '',
            'net' => $totals['net'], 'tax' => $totals['tax'], 'rounding' => $rounding, 'total' => $total, 'taxes' => json_encode($totals['taxes'], JSON_THROW_ON_ERROR),
        ];
        if ($id === null) {
            $id = (string) Model::on($db, 'erp_purchase_bills')->save($row + ['kind' => $data['kind'], 'order_id' => $order['id'] ?? null, 'status' => 'draft']);
        } else {
            Model::on($db, 'erp_purchase_bills')->where('id', $id)->update($row);
            Model::on($db, 'erp_purchase_bill_lines')->where('bill_id', $id)->delete();
        }
        foreach ($totals['lines'] as $i => $line) {
            Model::on($db, 'erp_purchase_bill_lines')->save(['is_stock' => $line['is_stock'] ? 1 : 0, 'bill_id' => $id, 'position' => $i + 1] + $line);
        }

        return $id;
    }

    /** What a new bill or credit note for an order most likely contains. @return list<array> */
    public static function proposal(Connection $db, string $kind, string $orderId): array
    {
        $rows = [];
        foreach (Orders::lines($db, $orderId) as $line) {
            $billed   = $line['billed_quantity'];
            $expected = $line['is_stock'] ? $line['received_quantity'] : $line['quantity'];
            $quantity = $kind === 'bill' ? Money::sub($expected, $billed) : ($line['is_stock'] ? Money::sub($billed, $line['received_quantity']) : '0');
            if (Money::cmp($quantity, '0') > 0) {
                $rows[] = ['order_line_id' => $line['id'], 'quantity' => $quantity] + $line;
            }
        }

        return $rows;
    }

    /** @return string Its number */
    public static function post(Connection $db, string $id): string
    {
        Tx::require($db);
        $bill = self::lock($db, $id, 'draft');
        if ($bill['order_id'] !== null) {
            Orders::lock($db, $bill['order_id'], 'confirmed');
        }
        $supplier = Orders::supplier($db, $bill['supplier_id'], $bill['order_id'] !== null);
        self::checkReference($db, $supplier['id'], $bill['kind'], $bill['reference']);
        Period::assertOpen($db, $bill['bill_date']);
        $number   = Sequence::next($db, self::SEQUENCE[$bill['kind']], $bill['bill_date']);
        $isCredit = $bill['kind'] === 'credit';
        $signed   = static fn(string $amount): string => $isCredit ? Money::sub('0', $amount) : $amount;

        $amounts    = [];
        $orderLines = $bill['order_id'] === null ? [] : Orders::lines($db, $bill['order_id']);
        foreach (Model::on($db, 'erp_purchase_bill_lines')->where('bill_id', $id)->orderBy('position', 'ASC')->get() as $line) {
            $orderLine = $orderLines[$line['order_line_id'] ?? ''] ?? null;
            $cleared   = null;
            if ($orderLine) {
                $billed = Money::add($orderLine['billed_quantity'], $signed($line['quantity']));
                if (Money::cmp($billed, '0') < 0 || Money::cmp($billed, $orderLine['quantity']) > 0) {
                    throw new \DomainException("\"{$line['description']}\": " . ($isCredit ? 'only ' . Money::plain($orderLine['billed_quantity']) . ' were billed.' : 'at most ' . Money::plain(Money::sub($orderLine['quantity'], $orderLine['billed_quantity'])) . ' are left to bill on the order.'));
                }
                $share   = Orders::share($orderLine, $billed);
                $cleared = Money::sub($share, $orderLine['billed_value']);
                Model::on($db, 'erp_purchase_order_lines')->where('id', $orderLine['id'])->update(['billed_quantity' => $billed, 'billed_value' => $share]);
            }
            if ($line['is_stock']) {
                $amounts[] = [Accounts::forRole($db, 'goods_received'), $cleared];
                $amounts[] = [Accounts::forRole($db, 'price_variance'), Money::sub($signed($line['net']), $cleared), ['description' => $line['description']]];
            } else {
                $amounts[] = [$line['account_id'], $signed($line['net']), ['description' => $line['description']]];
            }
            Model::on($db, 'erp_purchase_bill_lines')->where('id', $line['id'])->update(['cleared' => $cleared]);
        }
        foreach (json_decode($bill['taxes'], true) as $tax) {
            $amounts[] = [Accounts::forRole($db, 'input_tax'), $signed($tax['amount']), ['description' => "{$tax['name']} {$tax['rate']}"]];
        }
        if (!Money::isZero($bill['rounding'])) {
            $amounts[] = [Accounts::forRole($db, 'rounding'), $signed($bill['rounding'])];
        }
        $amounts[] = [Accounts::forRole($db, 'payable'), Money::sub('0', $signed($bill['total'])), ['contact_id' => $supplier['id'], 'due_on' => $bill['due_on']]];

        $journal = Booking::post($db, [
            'date' => $bill['bill_date'], 'description' => self::KINDS[$bill['kind']] . " {$bill['reference']}, {$supplier['name']}", 'reference' => $number,
            'source_type' => self::SEQUENCE[$bill['kind']], 'source_id' => $id, 'source_url' => "/admin/erp/purchasing/bills/{$id}",
        ], $amounts);
        $payable = Model::on($db, 'erp_journal_lines')->where('journal_id', $journal)->whereNotNull('contact_id')->get(1)['id'];
        Tx::advance($db, 'erp_purchase_bills', $id, 'draft', 'posted', ['number' => $number, 'journal_id' => $journal, 'payable_line_id' => $payable]);
        if ($bill['order_id'] !== null) {
            self::matchWithinOrder($db, $bill['order_id']);
        }

        return $number;
    }

    public static function reverse(Connection $db, string $id, string $date, string $reason): void
    {
        Tx::require($db);
        $bill = self::lock($db, $id, 'posted');
        Booking::checkReversal($bill['bill_date'], $date, $reason);
        if ($bill['order_id'] !== null) {
            Orders::lock($db, $bill['order_id'], 'confirmed');
        }
        if (Money::cmp(self::open($db, $id), $bill['total']) !== 0) {
            throw new \DomainException('This is matched with a payment or credit note. Reverse the payment, or undo the match under Accounting > Payables, first.');
        }
        $orderLines = $bill['order_id'] === null ? [] : Orders::lines($db, $bill['order_id']);
        foreach (Model::on($db, 'erp_purchase_bill_lines')->where('bill_id', $id)->whereNotNull('order_line_id')->get() ?: [] as $line) {
            $orderLine = $orderLines[$line['order_line_id']];
            $billed    = $bill['kind'] === 'credit' ? Money::add($orderLine['billed_quantity'], $line['quantity']) : Money::sub($orderLine['billed_quantity'], $line['quantity']);
            if (Money::cmp($billed, '0') < 0 || Money::cmp($billed, $orderLine['quantity']) > 0) {
                throw new \DomainException("\"{$line['description']}\" was billed or credited again in the meantime. Reverse that first.");
            }
            Model::on($db, 'erp_purchase_order_lines')->where('id', $orderLine['id'])->update(['billed_quantity' => $billed, 'billed_value' => Money::sub($orderLine['billed_value'], $line['cleared'])]);
        }
        Ledger::reverse($db, $bill['journal_id'], $date, $reason);
        Tx::advance($db, 'erp_purchase_bills', $id, 'posted', 'reversed', ['reversed_on' => $date, 'reversal_reason' => $reason]);
    }

    public static function deleteDraft(Connection $db, string $id): void
    {
        Tx::require($db);
        self::lock($db, $id, 'draft');
        Model::on($db, 'erp_purchase_bills')->where('id', $id)->delete();
    }

    /** What is left to pay, or to use of a credit note. */
    public static function open(Connection $db, string $id): string
    {
        $db->query('SELECT ' . self::OPEN . ' AS open FROM erp_purchase_bills b WHERE b.id = :id');
        $db->arrayBind([':id' => $id]);

        return Money::add((string) ($db->single()['open'] ?? '0'));
    }

    /** @return list<array> Posted bills of a supplier that are not fully paid, the oldest due date first, with "open" */
    public static function unpaid(Connection $db, string $supplierId, string $kind = 'bill', ?string $orderId = null): array
    {
        $db->query('SELECT * FROM (SELECT b.*, ' . self::OPEN . " AS open FROM erp_purchase_bills b WHERE b.status = 'posted' AND b.supplier_id = :supplier AND b.kind = :kind"
            . ($orderId === null ? '' : ' AND b.order_id = :order') . ') x WHERE x.open > 0 ORDER BY x.due_on, x.number');
        $db->arrayBind([':supplier' => $supplierId, ':kind' => $kind] + ($orderId === null ? [] : [':order' => $orderId]));

        return $db->resultSet() ?: [];
    }

    /** A credit note for an order pays the bills of the same order. */
    private static function matchWithinOrder(Connection $db, string $orderId): void
    {
        $supplier = Model::on($db, 'erp_purchase_orders')->where('id', $orderId)->get(1)['supplier_id'];
        $bills    = self::unpaid($db, $supplier, 'bill', $orderId);
        foreach (self::unpaid($db, $supplier, 'credit', $orderId) as $credit) {
            foreach ($bills as &$bill) {
                $amount = Money::cmp($credit['open'], $bill['open']) < 0 ? $credit['open'] : $bill['open'];
                if (!Money::isZero($amount)) {
                    Ledger::settle($db, $credit['payable_line_id'], $bill['payable_line_id'], Money::add($amount));
                    $credit['open'] = Money::sub($credit['open'], $amount);
                    $bill['open']   = Money::sub($bill['open'], $amount);
                }
            }
            unset($bill);
        }
    }

    /** @return list<array> Checked lines with "order_line_id" */
    private static function resolve(Connection $db, ?array $order, array $rows): array
    {
        $orderLines = $order === null ? [] : Orders::lines($db, $order['id']);
        $links      = [];
        foreach ($rows as $i => &$row) {
            $linked = ($row['order_line_id'] ?? '') === '' ? null : ($orderLines[$row['order_line_id']] ?? throw new \DomainException('Line ' . ($i + 1) . ': it does not belong to the order.'));
            if ($linked) {
                if (in_array($linked['id'], $links, true)) {
                    throw new \DomainException('Line ' . ($i + 1) . ': this line of the order is already on the bill.');
                }
                $row = ['product_id' => $linked['product_id'] ?? '', 'account_id' => $linked['account_id'] ?? '', 'description' => ($row['description'] ?? '') ?: $linked['description']] + $row;
            }
            $links[$i] = $linked['id'] ?? null;
        }
        unset($row);
        $lines = DocumentLines::resolve($db, 'purchase', $rows, array_keys(array_filter($links)));
        foreach ($lines as $i => &$line) {
            $line['order_line_id'] = $links[$i];
            if ($line['is_stock'] && $links[$i] === null) {
                throw new \DomainException('Line ' . ($i + 1) . ": \"{$line['description']}\" is kept in stock, so it needs a purchase order and a goods receipt.");
            }
        }

        return $lines;
    }

    private static function checkReference(Connection $db, string $supplierId, string $kind, string $reference): void
    {
        $twin = Model::on($db, 'erp_purchase_bills')->where('supplier_id', $supplierId)->where('kind', $kind)->where('status', 'posted')->whereRaw('LOWER(reference) = LOWER(:reference)', [':reference' => $reference])->get(1);
        if ($twin) {
            throw new \DomainException("\"{$reference}\" of this supplier has already been entered as {$twin['number']}.");
        }
    }

    private static function lock(Connection $db, string $id, string $status): array
    {
        $db->query('SELECT * FROM erp_purchase_bills WHERE id = :id FOR UPDATE');
        $db->arrayBind([':id' => $id]);
        $bill = $db->single() ?: throw new \DomainException('This bill no longer exists.');
        if ($bill['status'] !== $status) {
            throw new \DomainException($status === 'draft' ? 'This has already been posted. Reverse it instead.' : 'Only a posted document can be reversed, and only once.');
        }

        return $bill;
    }
}
