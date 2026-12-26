<?php

declare(strict_types=1);

namespace App\CMS;

/**
 * Exact decimal arithmetic for amounts and quantities.
 *
 * Values are bcmath strings such as "1500000.5000", in PHP and in the database;
 * never pass one through a float. round() is the only place that rounds.
 */
class Money
{
    /** Digits kept in the database: NUMERIC(19,4) for money, NUMERIC(18,4) for quantities. */
    public const SCALE = 4;

    /** Digits used while calculating, before the result is rounded. */
    private const WORK = 14;

    /** Digits before the decimal point accepted from a user. */
    private const MAX_INTEGER_DIGITS = 14;

    /** Its code, symbol, decimals and separators. ErpCore\Money answers with those of the company. */
    protected static function currency(): array
    {
        return Currency::current();
    }

    public static function add(string ...$values): string
    {
        return array_reduce($values, static fn(string $sum, string $value): string => bcadd($sum, $value, self::SCALE), '0.0000');
    }

    public static function sub(string $a, string $b): string
    {
        return bcsub($a, $b, self::SCALE);
    }

    /** $a * $b, rounded to $scale digits. */
    public static function mul(string $a, string $b, int $scale = self::SCALE): string
    {
        return self::round(bcmul($a, $b, self::WORK), $scale);
    }

    /** $a / $b, rounded to $scale digits. */
    public static function div(string $a, string $b, int $scale = self::SCALE): string
    {
        return self::round(bcdiv($a, $b, self::WORK), $scale);
    }

    /** -1, 0 or 1, like the spaceship operator. */
    public static function cmp(string $a, string $b): int
    {
        return bccomp($a, $b, self::SCALE);
    }

    public static function isZero(string $value): bool
    {
        return self::cmp($value, '0') === 0;
    }

    /** Round half away from zero: 0.5 becomes 1, and -0.5 becomes -1. */
    public static function round(string $value, int $scale = self::SCALE): string
    {
        $half   = '0.' . str_repeat('0', $scale) . '5';
        $result = str_starts_with($value, '-') ? bcsub($value, $half, $scale) : bcadd($value, $half, $scale);

        return bccomp($result, '0', $scale) === 0 ? ltrim($result, '-') : $result;
    }

    /** Round to what the currency can express, e.g. whole rupiah. */
    public static function toCurrency(string $value): string
    {
        return bcadd(self::round($value, (int) static::currency()['currency_decimals']), '0', self::SCALE);
    }

    /**
     * Read a number typed by a user, written with the separators of the currency setting.
     *
     * @throws \DomainException When it is not a number; the message is meant for the user
     */
    public static function parse(string $input, int $maxDecimals = self::SCALE): string
    {
        $company   = static::currency();
        $point     = preg_quote((string) $company['decimal_separator'], '/');
        $separator = (string) $company['thousands_separator'];
        $thousands = preg_quote($separator, '/');
        $input     = trim(str_replace("\u{00A0}", ' ', $input));

        // Groups have to be complete, so that "1.5" is refused instead of read as 15 where "." separates thousands
        $integer = $thousands === '' ? '\d+' : "(?:\\d{1,3}(?:{$thousands}\\d{3})+|\\d+)";
        if (preg_match("/^(-?)({$integer})(?:{$point}(\\d+))?$/D", $input, $match) !== 1) {
            throw new \DomainException("\"{$input}\" is not a valid number. Write it like " . static::format('1234.5', 2) . '.');
        }
        $digits   = str_replace($separator, '', $match[2]);
        $decimals = rtrim($match[3] ?? '', '0');
        if (strlen(ltrim($digits, '0')) > self::MAX_INTEGER_DIGITS) {
            throw new \DomainException("\"{$input}\" is too large.");
        }
        if (strlen($decimals) > $maxDecimals) {
            throw new \DomainException("\"{$input}\" has more than {$maxDecimals} decimals.");
        }

        return self::round($match[1] . $digits . '.' . ($decimals === '' ? '0' : $decimals));
    }

    /** Write an amount for people, e.g. "1.500.000", with the currency's digits unless told otherwise. */
    public static function format(string $value, ?int $decimals = null): string
    {
        $company = static::currency();
        $rounded = self::round($value, $decimals ?? (int) $company['currency_decimals']);
        $sign    = str_starts_with($rounded, '-') ? '-' : '';
        [$integer, $fraction] = explode('.', ltrim($rounded, '-')) + [1 => ''];
        $integer = strrev(implode(strrev((string) $company['thousands_separator']), str_split(strrev($integer), 3)));

        return $sign . $integer . ($fraction === '' ? '' : $company['decimal_separator'] . $fraction);
    }

    /** Like format(), without decimals that say nothing: "2,5" or "12". For quantities, rates and form fields. */
    public static function plain(string $value): string
    {
        $decimals = strlen(rtrim(explode('.', self::round($value))[1], '0'));

        return static::format($value, $decimals);
    }

    /** An amount with its currency symbol, e.g. "Rp 1.500.000". */
    public static function withSymbol(string $value): string
    {
        $formatted = static::format($value);
        $company   = static::currency();
        $symbol    = trim((string) ($company['currency_symbol'] ?: $company['currency_code']));

        return str_starts_with($formatted, '-') ? "-{$symbol} " . substr($formatted, 1) : "{$symbol} {$formatted}";
    }
}
