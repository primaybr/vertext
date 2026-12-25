<?php

declare(strict_types=1);

namespace App\Modules\ErpPurchasing;

use App\Modules\ErpAccounting\Accounts;
use App\Modules\ErpAccounting\Booking;
use App\Modules\ErpAccounting\Ledger;
use App\Modules\ErpCore\Money;
use App\Modules\ErpCore\Period;
use App\Modules\ErpCore\Sequence;
use App\Modules\ErpCore\Tx;
use Core\Database\Connection;
use Core\Model;

/** Money paid to a supplier for one or more bills. */
final class Payments
{
    public const SEQUENCE = 'purchase-payment';

    /**
     * @param array{date: string, account_id: string, reference?: string} $data The cash or bank account it is paid from
     * @param array<string, string> $amounts Bill id => amount; zero is left out
     * @return string Its id
     * @throws \DomainException The message is meant for the user
     */
    public static function post(Connection $db, string $supplierId, array $data, array $amounts): string
    {
        Tx::require($db);
        Period::assertOpen($db, $data['date']);
        $supplier = Model::on($db, 'erp_contacts')->where('id', $supplierId)->get(1) ?: throw new \DomainException('This supplier no longer exists.');
        $cash     = preg_match('/^[a-f0-9\-]{36}$/D', $data['account_id']) === 1 ? Model::on($db, 'erp_accounts')->where('id', $data['account_id'])->where('category', 'cash')->get(1) : null;
        if (!$cash) {
            throw new \DomainException('Choose the cash or bank account.');
        }
        $amounts = array_filter($amounts, static fn(string $amount): bool => !Money::isZero($amount));
        if ($amounts === []) {
            throw new \DomainException('Enter at least one amount.');
        }
        $bills = array_column(Bills::unpaid($db, $supplierId), null, 'id');
        $lines = [];
        foreach ($amounts as $billId => $amount) {
            $bill = $bills[$billId] ?? throw new \DomainException('A bill was paid or reversed in the meantime. Open the form again.');
            if (Money::cmp($amount, '0') < 0 || Money::cmp($amount, $bill['open']) > 0) {
                throw new \DomainException("{$bill['reference']}: the amount has to be between zero and " . Money::withSymbol($bill['open']) . '.');
            }
            $lines[] = [Accounts::forRole($db, 'payable'), $amount, ['contact_id' => $supplierId, 'description' => $bill['reference']]];
        }
        $total  = Money::add(...array_values($amounts));
        $number = Sequence::next($db, self::SEQUENCE, $data['date']);
        $id     = (string) Model::on($db, 'erp_purchase_payments')->save([
            'number' => $number, 'supplier_id' => $supplierId, 'payment_date' => $data['date'], 'account_id' => $cash['id'], 'amount' => $total, 'reference' => $data['reference'] ?? '', 'status' => 'posted',
        ]);
        $journal = Booking::post($db, [
            'date' => $data['date'], 'description' => "Payment to {$supplier['name']}", 'reference' => $number, 'source_type' => self::SEQUENCE, 'source_id' => $id, 'source_url' => "/admin/erp/purchasing/payments/{$id}",
        ], [...$lines, [$cash['id'], Money::sub('0', $total)]]);
        Model::on($db, 'erp_purchase_payments')->where('id', $id)->update(['journal_id' => $journal]);

        $paid = Model::on($db, 'erp_journal_lines')->where('journal_id', $journal)->whereNotNull('contact_id')->orderBy('position', 'ASC')->get();
        foreach (array_keys($amounts) as $i => $billId) {
            Ledger::settle($db, $paid[$i]['id'], $bills[$billId]['payable_line_id'], $amounts[$billId]); // locks both and checks again
            Model::on($db, 'erp_purchase_payment_bills')->save(['payment_id' => $id, 'bill_id' => $billId, 'amount' => $amounts[$billId]]);
        }

        return $id;
    }

    /** The bills it had paid are open again. */
    public static function reverse(Connection $db, string $id, string $date, string $reason): void
    {
        Tx::require($db);
        $payment = Model::on($db, 'erp_purchase_payments')->where('id', $id)->get(1) ?: throw new \DomainException('This payment no longer exists.');
        Booking::checkReversal($payment['payment_date'], $date, $reason);
        Tx::advance($db, 'erp_purchase_payments', $id, 'posted', 'reversed', ['reversed_on' => $date, 'reversal_reason' => $reason]);
        Ledger::reverse($db, $payment['journal_id'], $date, $reason);
    }
}
