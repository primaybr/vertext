<?php

declare(strict_types=1);

namespace App\Modules\ErpCore;

use Core\Database\Connection;
use Core\Model;

/** The company this site keeps books for, its currency, and how numbers are written. */
final class Company
{
    private const DEFAULTS = [
        'legal_name' => '', 'currency_code' => 'USD', 'currency_symbol' => '$', 'currency_decimals' => 2,
        'decimal_separator' => '.', 'thousands_separator' => ',', 'fiscal_start_month' => 1, 'country' => '', 'payment_details' => '',
        'currency_locked_at' => null, 'setup_at' => null,
    ];

    private static ?array $current = null;

    public static function current(): array
    {
        return self::$current ??= ((new Model('erp_company'))->get(1) ?: []) + self::DEFAULTS;
    }

    /** Read the company again, after its row changed outside update(). */
    public static function forget(): void
    {
        self::$current = null;
    }

    /**
     * Check and save changes to the profile.
     *
     * @param  array<string, mixed> $data Column => value; columns left out keep their value
     * @throws \DomainException The message is meant for the user
     */
    public static function update(Connection $db, array $data): void
    {
        Tx::require($db);
        $db->query('SELECT * FROM erp_company FOR UPDATE');
        $before = $db->single();
        $after  = $data + $before;

        self::check($after);

        $changed = static fn(string ...$columns): bool => array_filter($columns, static fn(string $c): bool => (string) $after[$c] !== (string) $before[$c]) !== [];
        if ($before['currency_locked_at'] !== null && $changed('currency_code', 'currency_decimals')) {
            throw new \DomainException('The currency cannot change any more: amounts have already been posted in ' . $before['currency_code'] . '.');
        }
        if ($changed('fiscal_start_month') && Model::on($db, 'erp_periods')->select('id')->get(1)) {
            throw new \DomainException('The start of the fiscal year cannot change once accounting periods exist.');
        }

        Model::on($db, 'erp_company')->where('id', $before['id'])->update($data);
        self::forget();
    }

    /** Called by whatever posts the first amount: from then on the currency is fixed. */
    public static function lockCurrency(Connection $db): void
    {
        Tx::require($db);
        if (Model::on($db, 'erp_company')->whereNull('currency_locked_at')->update(['currency_locked_at' => date('Y-m-d H:i:s')]) > 0) {
            self::forget();
        }
    }

    private static function check(array $company): void
    {
        $fail = static function (string $message): never {
            throw new \DomainException($message);
        };

        if (trim((string) $company['legal_name']) === '') {
            $fail('The company name is required.');
        }
        if (preg_match('/^[A-Z]{3}$/', (string) $company['currency_code']) !== 1) {
            $fail('The currency is a three-letter code, such as IDR.');
        }
        if (!in_array((int) $company['currency_decimals'], range(0, Money::SCALE), true)) {
            $fail('A currency has 0 to ' . Money::SCALE . ' decimals.');
        }
        if (!in_array($company['decimal_separator'], ['.', ','], true) || !in_array($company['thousands_separator'], ['.', ',', ' ', "'", ''], true)
            || $company['decimal_separator'] === $company['thousands_separator']) {
            $fail('Choose two different separators for thousands and decimals.');
        }
        if ((int) $company['fiscal_start_month'] < 1 || (int) $company['fiscal_start_month'] > 12) {
            $fail('Choose the month in which the fiscal year starts.');
        }
        if ((string) $company['country'] !== '' && preg_match('/^[A-Z]{2}$/', (string) $company['country']) !== 1) {
            $fail('The country is a two-letter code, such as ID.');
        }
        if ((string) ($company['email'] ?? '') !== '' && !filter_var($company['email'], FILTER_VALIDATE_EMAIL)) {
            $fail('The email address is not valid.');
        }
        self::checkTaxNumber((string) $company['country'], (string) ($company['tax_number'] ?? ''));
    }

    /**
     * Indonesian NPWP: 16 digits, or 15 in the older form. Other countries are not checked.
     *
     * @throws \DomainException The message is meant for the user
     */
    public static function checkTaxNumber(string $country, string $number): void
    {
        if ($country === 'ID' && $number !== '' && !in_array(strlen((string) preg_replace('/[\s.\-]/', '', $number)), [15, 16], true)
            || $country === 'ID' && preg_match('/[^\d\s.\-]/', $number) === 1) {
            throw new \DomainException('An NPWP has 16 digits, or 15 in the older form.');
        }
    }
}
