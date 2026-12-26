<?php

declare(strict_types=1);

namespace App\Modules\ErpSales;

use App\CMS\Hooks;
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

/** What customers are charged, and the credit notes that give some of it back. */
final class Invoices
{
    public const SEQUENCE = ['invoice' => 'sales-invoice', 'credit' => 'sales-credit'];

    public const KINDS = ['invoice' => 'Invoice', 'credit' => 'Credit note'];

    /** What is not settled yet of a posted invoice i; positive for invoices and for credit notes */
    public const OPEN = "(CASE WHEN i.status <> 'posted' THEN 0 ELSE i.total - COALESCE((SELECT SUM(s.amount) FROM erp_settlements s WHERE s.ended_on IS NULL AND i.receivable_line_id IN (s.debit_line_id, s.credit_line_id)), 0) END)";

    /**
     * Create a draft, or replace the content of one.
     *
     * @param array{kind?: string, order_id?: ?string, customer_id?: string, invoice_date: string, due_on?: string, reference?: string, note?: string, rounding?: string} $data Kind and order stay as they were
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
        $customer = Orders::customer($db, $order['customer_id'] ?? $data['customer_id'], $order !== null);
        $date     = Period::checkDate($data['invoice_date']);
        $dueOn    = ($data['due_on'] ?? '') ?: $date->modify("+{$customer['payment_terms_days']} days")->format('Y-m-d');
        Period::checkDate($dueOn);
        if ($dueOn < $data['invoice_date']) {
            throw new \DomainException('An invoice cannot be due before its own date.');
        }

        $totals   = Totals::calculate($db, $data['invoice_date'], self::resolve($db, $order, $rows));
        $rounding = Money::toCurrency($data['rounding'] ?? '0');
        $total    = Money::add($totals['total'], $rounding);
        if (Money::cmp($total, '0') <= 0) {
            throw new \DomainException('The total has to be more than zero.');
        }
        $row = [
            'customer_id' => $customer['id'], 'invoice_date' => $data['invoice_date'], 'due_on' => $dueOn, 'reference' => $data['reference'] ?? '', 'note' => $data['note'] ?? '',
            'net' => $totals['net'], 'tax' => $totals['tax'], 'rounding' => $rounding, 'total' => $total, 'taxes' => json_encode($totals['taxes'], JSON_THROW_ON_ERROR),
        ];
        if ($id === null) {
            $id = (string) Model::on($db, 'erp_sales_invoices')->save($row + ['kind' => $data['kind'], 'order_id' => $order['id'] ?? null, 'status' => 'draft']);
        } else {
            Model::on($db, 'erp_sales_invoices')->where('id', $id)->update($row);
            Model::on($db, 'erp_sales_invoice_lines')->where('invoice_id', $id)->delete();
        }
        foreach ($totals['lines'] as $i => $line) {
            Model::on($db, 'erp_sales_invoice_lines')->save(['is_stock' => $line['is_stock'] ? 1 : 0, 'invoice_id' => $id, 'position' => $i + 1] + $line);
        }

        return $id;
    }

    /** What a new invoice or credit note for an order most likely contains. @return list<array> */
    public static function proposal(Connection $db, string $kind, string $orderId): array
    {
        $rows = [];
        foreach (Orders::lines($db, $orderId) as $line) {
            $invoiced = $line['invoiced_quantity'];
            $expected = $line['is_stock'] ? $line['delivered_quantity'] : $line['quantity'];
            $quantity = $kind === 'invoice' ? Money::sub($expected, $invoiced) : ($line['is_stock'] ? Money::sub($invoiced, $line['delivered_quantity']) : '0');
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
        $invoice = self::lock($db, $id, 'draft');
        if ($invoice['order_id'] !== null) {
            Orders::lock($db, $invoice['order_id'], 'confirmed');
        }
        $customer = Orders::customer($db, $invoice['customer_id'], $invoice['order_id'] !== null);
        Period::assertOpen($db, $invoice['invoice_date']);
        $isCredit = $invoice['kind'] === 'credit';
        $signed   = static fn(string $amount): string => $isCredit ? Money::sub('0', $amount) : $amount;
        $earned   = static fn(string $amount): string => Money::sub('0', $signed($amount)); // income and tax are credits

        $amounts    = [[Accounts::forRole($db, 'receivable'), $signed($invoice['total']), ['contact_id' => $customer['id'], 'due_on' => $invoice['due_on']]]];
        $orderLines = $invoice['order_id'] === null ? [] : Orders::lines($db, $invoice['order_id']);
        foreach (Model::on($db, 'erp_sales_invoice_lines')->where('invoice_id', $id)->orderBy('position', 'ASC')->get() as $line) {
            $orderLine = $orderLines[$line['order_line_id'] ?? ''] ?? null;
            if ($orderLine) {
                $invoiced = Money::add($orderLine['invoiced_quantity'], $signed($line['quantity']));
                if (Money::cmp($invoiced, '0') < 0 || Money::cmp($invoiced, $orderLine['quantity']) > 0) {
                    throw new \DomainException("\"{$line['description']}\": " . ($isCredit ? 'only ' . Money::plain($orderLine['invoiced_quantity']) . ' were invoiced.' : 'at most ' . Money::plain(Money::sub($orderLine['quantity'], $orderLine['invoiced_quantity'])) . ' are left to invoice on the order.'));
                }
                Model::on($db, 'erp_sales_order_lines')->where('id', $orderLine['id'])->update(['invoiced_quantity' => $invoiced]);
            }
            $amounts[] = [$line['account_id'] ?? Accounts::forRole($db, 'sales'), $earned($line['net']), ['description' => $line['description']]];
        }
        foreach (json_decode($invoice['taxes'], true) as $tax) {
            $amounts[] = [Accounts::forRole($db, 'output_tax'), $earned($tax['amount']), ['description' => "{$tax['name']} {$tax['rate']}"]];
        }
        if (!Money::isZero($invoice['rounding'])) {
            $amounts[] = [Accounts::forRole($db, 'rounding'), $earned($invoice['rounding'])];
        }

        $number  = Sequence::next($db, self::SEQUENCE[$invoice['kind']], $invoice['invoice_date']);
        $journal = Booking::post($db, [
            'date' => $invoice['invoice_date'], 'description' => self::KINDS[$invoice['kind']] . " to {$customer['name']}", 'reference' => $number,
            'source_type' => self::SEQUENCE[$invoice['kind']], 'source_id' => $id, 'source_url' => "/admin/erp/sales/invoices/{$id}",
        ], $amounts);
        $receivable = Model::on($db, 'erp_journal_lines')->where('journal_id', $journal)->whereNotNull('contact_id')->get(1)['id'];
        Tx::advance($db, 'erp_sales_invoices', $id, 'draft', 'posted', ['number' => $number, 'journal_id' => $journal, 'receivable_line_id' => $receivable, 'customer_tax_number' => $customer['tax_number']]
            + array_diff_key(Orders::snapshot($db, $customer), ['delivery_address' => 1]));
        if ($invoice['order_id'] !== null) {
            self::matchWithinOrder($db, $invoice['order_id'], $customer['id']);
        }

        return $number;
    }

    /** Tell other modules and webhooks that it was posted, or paid. Call it once everything is saved. */
    public static function announce(string $id, string $event = 'erp.invoice.posted'): void
    {
        $invoice = (new Model('erp_sales_invoices'))->where('id', $id)->get(1);
        if ($invoice && $invoice['status'] === 'posted') {
            Hooks::dispatch($event, ['id' => $id] + array_intersect_key($invoice, array_flip(['number', 'kind', 'invoice_date', 'due_on', 'customer_name', 'reference', 'net', 'tax', 'total'])));
        }
    }

    /** Listener: announce each invoice once, when nothing is left to pay, whichever way it was settled. */
    public static function announcePaid(array $payload): void
    {
        $orm = new Model('erp_sales_invoices');
        foreach ($orm->select('id')->whereIn(['receivable_line_id' => $payload['line_ids']])->where('kind', 'invoice')->where('status', 'posted')->whereNull('paid_announced_at')->get() ?: [] as $invoice) {
            if (Money::isZero(self::open($orm->db, $invoice['id'])) && $orm->where('id', $invoice['id'])->whereNull('paid_announced_at')->update(['paid_announced_at' => date('Y-m-d H:i:s')]) === 1) {
                self::announce($invoice['id'], 'erp.invoice.paid');
            }
        }
    }

    public static function reverse(Connection $db, string $id, string $date, string $reason): void
    {
        Tx::require($db);
        $invoice = self::lock($db, $id, 'posted');
        Booking::checkReversal($invoice['invoice_date'], $date, $reason);
        if ($invoice['order_id'] !== null) {
            Orders::lock($db, $invoice['order_id'], 'confirmed');
        }
        if (Money::cmp(self::open($db, $id), $invoice['total']) !== 0) {
            throw new \DomainException('This is matched with a payment or credit note. Reverse the payment, or undo the match under Accounting > Receivables, first.');
        }
        $orderLines = $invoice['order_id'] === null ? [] : Orders::lines($db, $invoice['order_id']);
        foreach (Model::on($db, 'erp_sales_invoice_lines')->where('invoice_id', $id)->whereNotNull('order_line_id')->get() ?: [] as $line) {
            $orderLine = $orderLines[$line['order_line_id']];
            $invoiced  = $invoice['kind'] === 'credit' ? Money::add($orderLine['invoiced_quantity'], $line['quantity']) : Money::sub($orderLine['invoiced_quantity'], $line['quantity']);
            if (Money::cmp($invoiced, '0') < 0 || Money::cmp($invoiced, $orderLine['quantity']) > 0) {
                throw new \DomainException("\"{$line['description']}\" was invoiced or credited again in the meantime. Reverse that first.");
            }
            Model::on($db, 'erp_sales_order_lines')->where('id', $orderLine['id'])->update(['invoiced_quantity' => $invoiced]);
        }
        Ledger::reverse($db, $invoice['journal_id'], $date, $reason);
        Tx::advance($db, 'erp_sales_invoices', $id, 'posted', 'reversed', ['reversed_on' => $date, 'reversal_reason' => $reason]);
    }

    public static function deleteDraft(Connection $db, string $id): void
    {
        Tx::require($db);
        self::lock($db, $id, 'draft');
        Model::on($db, 'erp_sales_invoices')->where('id', $id)->delete();
    }

    /** What is left to pay, or to use of a credit note. */
    public static function open(Connection $db, string $id): string
    {
        $db->query('SELECT ' . self::OPEN . ' AS open FROM erp_sales_invoices i WHERE i.id = :id');
        $db->arrayBind([':id' => $id]);

        return Money::add((string) ($db->single()['open'] ?? '0'));
    }

    /** @return list<array> Posted invoices of a customer that are not fully paid, the oldest due date first, with "open" */
    public static function unpaid(Connection $db, string $customerId, string $kind = 'invoice', ?string $orderId = null): array
    {
        $db->query('SELECT * FROM (SELECT i.*, ' . self::OPEN . " AS open FROM erp_sales_invoices i WHERE i.status = 'posted' AND i.customer_id = :customer AND i.kind = :kind"
            . ($orderId === null ? '' : ' AND i.order_id = :order') . ') x WHERE x.open > 0 ORDER BY x.due_on, x.number');
        $db->arrayBind([':customer' => $customerId, ':kind' => $kind] + ($orderId === null ? [] : [':order' => $orderId]));

        return $db->resultSet() ?: [];
    }

    /** A credit note for an order pays the invoices of the same order. */
    private static function matchWithinOrder(Connection $db, string $orderId, string $customerId): void
    {
        $invoices = self::unpaid($db, $customerId, 'invoice', $orderId);
        foreach (self::unpaid($db, $customerId, 'credit', $orderId) as $credit) {
            foreach ($invoices as &$invoice) {
                $amount = Money::cmp($credit['open'], $invoice['open']) < 0 ? $credit['open'] : $invoice['open'];
                if (!Money::isZero($amount)) {
                    Ledger::settle($db, $invoice['receivable_line_id'], $credit['receivable_line_id'], Money::add($amount));
                    $credit['open']  = Money::sub($credit['open'], $amount);
                    $invoice['open'] = Money::sub($invoice['open'], $amount);
                }
            }
            unset($invoice);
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
                    throw new \DomainException('Line ' . ($i + 1) . ': this line of the order is already on the invoice.');
                }
                $row = ['product_id' => $linked['product_id'] ?? '', 'account_id' => $linked['account_id'] ?? '', 'description' => ($row['description'] ?? '') ?: $linked['description']] + $row;
            }
            $links[$i] = $linked['id'] ?? null;
        }
        unset($row);
        $lines = DocumentLines::resolve($db, 'sales', $rows, array_keys(array_filter($links)));
        foreach ($lines as $i => &$line) {
            $line['order_line_id'] = $links[$i];
            if ($line['is_stock'] && $links[$i] === null) {
                throw new \DomainException('Line ' . ($i + 1) . ": \"{$line['description']}\" is kept in stock, so it needs a sales order and a delivery.");
            }
        }

        return $lines;
    }

    private static function lock(Connection $db, string $id, string $status): array
    {
        $db->query('SELECT * FROM erp_sales_invoices WHERE id = :id FOR UPDATE');
        $db->arrayBind([':id' => $id]);
        $invoice = $db->single() ?: throw new \DomainException('This invoice no longer exists.');
        if ($invoice['status'] !== $status) {
            throw new \DomainException($status === 'draft' ? 'This has already been posted. Reverse it instead.' : 'Only a posted document can be reversed, and only once.');
        }

        return $invoice;
    }
}
