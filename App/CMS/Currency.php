<?php

declare(strict_types=1);

namespace App\CMS;

use Core\Database\Connection;
use Core\Model;

/**
 * The currency of the site, and how it writes numbers. Admin > Settings holds it, unless an
 * enabled module names a handler under "currency" in module.json: then that module decides.
 */
final class Currency
{
    /** Thousands and decimal separator, by the name used in forms. */
    public const FORMATS = ['dot' => ['.', ','], 'comma' => [',', '.'], 'space' => [' ', ','], 'none' => ['', '.']];

    /** To choose from in a setup; Admin > Settings takes any other. The number format is a key of FORMATS. */
    public const COMMON = [
        'IDR' => ['label' => 'Indonesian rupiah (IDR)', 'symbol' => 'Rp', 'decimals' => 0, 'format' => 'dot'],
        'USD' => ['label' => 'US dollar (USD)', 'symbol' => '$', 'decimals' => 2, 'format' => 'comma'],
        'EUR' => ['label' => 'Euro (EUR)', 'symbol' => 'EUR', 'decimals' => 2, 'format' => 'dot'],
        'GBP' => ['label' => 'British pound (GBP)', 'symbol' => 'GBP', 'decimals' => 2, 'format' => 'comma'],
        'SGD' => ['label' => 'Singapore dollar (SGD)', 'symbol' => 'S$', 'decimals' => 2, 'format' => 'comma'],
        'MYR' => ['label' => 'Malaysian ringgit (MYR)', 'symbol' => 'RM', 'decimals' => 2, 'format' => 'comma'],
        'PHP' => ['label' => 'Philippine peso (PHP)', 'symbol' => 'PHP', 'decimals' => 2, 'format' => 'comma'],
        'THB' => ['label' => 'Thai baht (THB)', 'symbol' => 'THB', 'decimals' => 2, 'format' => 'comma'],
        'VND' => ['label' => 'Vietnamese dong (VND)', 'symbol' => 'VND', 'decimals' => 0, 'format' => 'dot'],
        'AUD' => ['label' => 'Australian dollar (AUD)', 'symbol' => 'A$', 'decimals' => 2, 'format' => 'comma'],
        'JPY' => ['label' => 'Japanese yen (JPY)', 'symbol' => 'JPY', 'decimals' => 0, 'format' => 'comma'],
    ];

    private const DEFAULTS = ['currency_code' => 'USD', 'currency_symbol' => '$', 'currency_decimals' => 2, 'decimal_separator' => '.', 'thousands_separator' => ','];

    private static ?array $site = null;

    /** @return array{currency_code: string, currency_symbol: string, currency_decimals: int|string, decimal_separator: string, thousands_separator: string} */
    public static function current(): array
    {
        $module = self::module();

        return $module === null ? self::site() : ModuleLoader::handler($module, ModuleLoader::manifests()[$module]['currency'])();
    }

    /** Slug of the module that decides about the currency, or null when the site's settings do. */
    public static function module(): ?string
    {
        foreach (ModuleLoader::manifests() as $slug => $manifest) {
            if (is_string($manifest['currency'] ?? null)) {
                return $slug;
            }
        }

        return null;
    }

    /** What the site's settings say, whether a module decides or not. */
    public static function site(): array
    {
        return self::$site ??= array_column((new Model('settings'))->select('key, value')->whereIn(['key' => array_keys(self::DEFAULTS)])->get() ?: [], 'value', 'key') + self::DEFAULTS;
    }

    /**
     * Save the site's settings.
     *
     * @throws \DomainException The message is meant for the user
     */
    public static function save(Connection $db, array $currency): void
    {
        self::check($currency);
        foreach (array_keys(self::DEFAULTS) as $key) {
            $row = ['value' => (string) $currency[$key]];
            if (Model::on($db, 'settings')->where('key', $key)->update($row) !== 1) {
                Model::on($db, 'settings')->save($row + ['key' => $key, 'type' => 'string', 'grp' => 'currency', 'label' => ucfirst(str_replace('_', ' ', $key))]);
            }
        }
        // Not read again: until the transaction ends, another connection would still see the old ones
        self::$site = array_intersect_key($currency, self::DEFAULTS) + self::DEFAULTS;
    }

    /**
     * One of COMMON, as save() takes it.
     *
     * @throws \DomainException The message is meant for the user
     */
    public static function common(string $code): array
    {
        $common = self::COMMON[$code] ?? throw new \DomainException('Choose a currency.');
        [$thousands, $decimal] = self::FORMATS[$common['format']];

        return ['currency_code' => $code, 'currency_symbol' => $common['symbol'], 'currency_decimals' => $common['decimals'], 'thousands_separator' => $thousands, 'decimal_separator' => $decimal];
    }

    /**
     * The fields of admin/_currency_fields.php.
     *
     * @param callable(string): string $text Reads a posted field
     * @throws \DomainException The message is meant for the user
     */
    public static function fromForm(callable $text): array
    {
        [$thousands, $decimal] = self::FORMATS[$text('number_format')] ?? throw new \DomainException('Choose how numbers are written.');
        $currency = ['currency_symbol' => mb_substr($text('currency_symbol'), 0, 8), 'thousands_separator' => $thousands, 'decimal_separator' => $decimal];

        // Fields that are switched off are not posted
        return $currency + ($text('currency_code') === '' ? [] : ['currency_code' => strtoupper($text('currency_code')), 'currency_decimals' => (int) $text('currency_decimals')]);
    }

    /** @throws \DomainException The message is meant for the user */
    public static function check(array $currency): void
    {
        if (preg_match('/^[A-Z]{3}$/D', (string) ($currency['currency_code'] ?? '')) !== 1) {
            throw new \DomainException('The currency is a three-letter code, such as IDR.');
        }
        if (!in_array((int) $currency['currency_decimals'], range(0, Money::SCALE), true)) {
            throw new \DomainException('A currency has 0 to ' . Money::SCALE . ' decimals.');
        }
        if (!in_array($currency['decimal_separator'], ['.', ','], true) || !in_array($currency['thousands_separator'], ['.', ',', ' ', "'", ''], true)
            || $currency['decimal_separator'] === $currency['thousands_separator']) {
            throw new \DomainException('Choose two different separators for thousands and decimals.');
        }
    }

    /** Read the settings again, after they changed outside save(). */
    public static function forget(): void
    {
        self::$site = null;
    }
}
