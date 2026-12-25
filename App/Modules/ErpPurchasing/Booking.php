<?php

declare(strict_types=1);

namespace App\Modules\ErpPurchasing;

use App\Modules\ErpAccounting\Ledger;
use App\Modules\ErpCore\Money;
use App\Modules\ErpCore\Period;
use Core\Database\Connection;

/** Small helpers shared by receipts, bills and payments. */
final class Booking
{
    /**
     * Post signed amounts: positive is a debit, negative a credit.
     *
     * @param list<array{0: string, 1: string, 2?: array}> $amounts Account, amount, and other fields of the journal line
     * @return ?string The journal, or null when every amount is zero
     */
    public static function post(Connection $db, array $entry, array $amounts): ?string
    {
        $lines = [];
        foreach ($amounts as $row) {
            if (!Money::isZero($row[1])) {
                $lines[] = ['account_id' => $row[0], Money::cmp($row[1], '0') > 0 ? 'debit' : 'credit' => ltrim($row[1], '-')] + ($row[2] ?? []);
            }
        }

        return $lines === [] ? null : Ledger::post($db, $entry, $lines);
    }

    /** @throws \DomainException The message is meant for the user */
    public static function checkReversal(string $documentDate, string $date, string $reason): void
    {
        Period::checkDate($date);
        if ($date < $documentDate) {
            throw new \DomainException('The reversal cannot be dated before the document.');
        }
        if (trim($reason) === '') {
            throw new \DomainException('Say why this is reversed.');
        }
    }
}
