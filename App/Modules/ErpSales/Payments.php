<?php

declare(strict_types=1);

namespace App\Modules\ErpSales;

use App\Modules\ErpAccounting\Accounts;
use App\Modules\ErpAccounting\Booking;
use App\Modules\ErpAccounting\Ledger;
use App\Modules\ErpCore\Money;
use App\Modules\ErpCore\Period;
use App\Modules\ErpCore\Sequence;
use App\Modules\ErpCore\Tx;
use Core\Database\Connection;
use Core\Model;

/** Money received from a customer for one or more invoices. */
final class Payments
{
    public const SEQUENCE = 'sales-payment';

    /**
     * @param array{date: string, account_id: string, reference?: string} $data The cash or bank account it arrives in
     * @param array<string, string> $amounts Invoice id => amount; zero is left out
     * @return string Its id
     * @throws \DomainException The message is meant for the user
     */
    public static function post(Connection $db, string $customerId, array $data, array $amounts): string
    {
        Tx::require($db);
        Period::assertOpen($db, $data['date']);
        $customer = Model::on($db, 'erp_contacts')->where('id', $customerId)->get(1) ?: throw new \DomainException('This customer no longer exists.');
        $cash     = preg_match('/^[a-f0-9\-]{36}$/D', $data['account_id']) === 1 ? Model::on($db, 'erp_accounts')->where('id', $data['account_id'])->where('category', 'cash')->get(1) : null;
        if (!$cash) {
            throw new \DomainException('Choose the cash or bank account.');
        }
        $amounts = array_filter($amounts, static fn(string $amount): bool => !Money::isZero($amount));
        if ($amounts === []) {
            throw new \DomainException('Enter at least one amount.');
        }
        $invoices = array_column(Invoices::unpaid($db, $customerId), null, 'id');
        $lines = [];
        foreach ($amounts as $invoiceId => $amount) {
            $invoice = $invoices[$invoiceId] ?? throw new \DomainException('An invoice was paid or reversed in the meantime. Open the form again.');
            if (Money::cmp($amount, '0') < 0 || Money::cmp($amount, $invoice['open']) > 0) {
                throw new \DomainException("{$invoice['number']}: the amount has to be between zero and " . Money::withSymbol($invoice['open']) . '.');
            }
            $lines[] = [Accounts::forRole($db, 'receivable'), Money::sub('0', $amount), ['contact_id' => $customerId, 'description' => $invoice['number']]];
        }
        $total  = Money::add(...array_values($amounts));
        $number = Sequence::next($db, self::SEQUENCE, $data['date']);
        $id     = (string) Model::on($db, 'erp_sales_payments')->save([
            'number' => $number, 'customer_id' => $customerId, 'payment_date' => $data['date'], 'account_id' => $cash['id'], 'amount' => $total, 'reference' => $data['reference'] ?? '', 'status' => 'posted',
        ]);
        $journal = Booking::post($db, [
            'date' => $data['date'], 'description' => "Payment from {$customer['name']}", 'reference' => $number, 'source_type' => self::SEQUENCE, 'source_id' => $id, 'source_url' => "/admin/erp/sales/payments/{$id}",
        ], [[$cash['id'], $total], ...$lines]);
        Model::on($db, 'erp_sales_payments')->where('id', $id)->update(['journal_id' => $journal]);

        $paid = Model::on($db, 'erp_journal_lines')->where('journal_id', $journal)->whereNotNull('contact_id')->orderBy('position', 'ASC')->get();
        foreach (array_keys($amounts) as $i => $invoiceId) {
            Ledger::settle($db, $invoices[$invoiceId]['receivable_line_id'], $paid[$i]['id'], $amounts[$invoiceId]); // locks both and checks again
            Model::on($db, 'erp_sales_payment_invoices')->save(['payment_id' => $id, 'invoice_id' => $invoiceId, 'amount' => $amounts[$invoiceId]]);
        }

        return $id;
    }

    /** The invoices it had paid are open again. */
    public static function reverse(Connection $db, string $id, string $date, string $reason): void
    {
        Tx::require($db);
        $payment = Model::on($db, 'erp_sales_payments')->where('id', $id)->get(1) ?: throw new \DomainException('This payment no longer exists.');
        Booking::checkReversal($payment['payment_date'], $date, $reason);
        Tx::advance($db, 'erp_sales_payments', $id, 'posted', 'reversed', ['reversed_on' => $date, 'reversal_reason' => $reason]);
        Ledger::reverse($db, $payment['journal_id'], $date, $reason);
    }
}
