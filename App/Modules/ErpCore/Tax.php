<?php

declare(strict_types=1);

namespace App\Modules\ErpCore;

use Core\Database\Connection;
use Core\Model;

/**
 * Taxes and their rates over time.
 *
 * A rate is a percentage of a share of the price, because some taxes are charged
 * on less than the full price: Indonesian PPN is 12% of 11/12. Documents store the
 * amounts they were issued with, so a new rate never changes an old document.
 */
final class Tax
{
    /**
     * The rate that applies on a date.
     *
     * @return array{rate: string, base_numerator: int, base_denominator: int, valid_from: string}
     * @throws \DomainException When the tax has no rate yet on that date; the message is meant for the user
     */
    public static function rateOn(Connection $db, string $taxId, string $date): array
    {
        $rate = Model::on($db, 'erp_tax_rates')->where('tax_id', $taxId)->where('valid_from', $date, '<=')
            ->orderBy('valid_from', 'DESC')->get(1);
        if (!$rate) {
            $tax = Model::on($db, 'erp_taxes')->select('name')->where('id', $taxId)->get(1);
            throw new \DomainException('The tax "' . ($tax['name'] ?? $taxId) . "\" has no rate on {$date}. Add one under ERP > Taxes.");
        }

        return $rate;
    }

    /**
     * Split an amount into price and tax, rounded to the currency.
     *
     * @param  array $rate     From rateOn()
     * @param  bool  $included Whether $amount already contains the tax
     * @return array{net: string, base: string, tax: string, gross: string} "base" is the amount the percentage applies to
     */
    public static function calculate(string $amount, array $rate, bool $included = false): array
    {
        // tax = amount * numerator * rate / (denominator * 100), kept as one fraction so nothing is rounded early
        $numerator   = (string) $rate['base_numerator'];
        $denominator = (string) $rate['base_denominator'];
        $share       = bcmul($numerator, (string) $rate['rate'], Money::SCALE);
        $whole       = bcmul($denominator, '100', Money::SCALE);

        if ($included) {
            $gross = Money::toCurrency($amount);
            $net   = Money::toCurrency(bcdiv(bcmul($gross, $whole, 8), bcadd($whole, $share, Money::SCALE), 14));
            $tax   = Money::sub($gross, $net);
        } else {
            $net   = Money::toCurrency($amount);
            $tax   = Money::toCurrency(bcdiv(bcmul($net, $share, 8), $whole, 14));
            $gross = Money::add($net, $tax);
        }

        return ['net' => $net, 'base' => Money::toCurrency(bcdiv(bcmul($net, $numerator, 4), $denominator, 14)), 'tax' => $tax, 'gross' => $gross];
    }

    /** A rate for people: "12%" or "12% of 11/12". */
    public static function describe(array $rate): string
    {
        $share = (int) $rate['base_numerator'] === (int) $rate['base_denominator'] ? '' : " of {$rate['base_numerator']}/{$rate['base_denominator']}";

        return Money::plain((string) $rate['rate']) . '%' . $share;
    }

    /**
     * Add a rate, or replace the one starting on the same date.
     *
     * @param  array{rate: string, base_numerator: int|string, base_denominator: int|string, valid_from: string, source?: string} $rate
     * @throws \DomainException The message is meant for the user
     */
    public static function setRate(Connection $db, string $taxId, array $rate): void
    {
        [$numerator, $denominator] = [(int) $rate['base_numerator'], (int) $rate['base_denominator']];
        if (Money::cmp($rate['rate'], '0') < 0 || Money::cmp($rate['rate'], '100') > 0) {
            throw new \DomainException('A rate is between 0 and 100 percent.');
        }
        if ($numerator < 1 || $denominator < 1 || $numerator > 10000 || $denominator > 10000) {
            throw new \DomainException('The taxed share is a fraction such as 1/1 or 11/12.');
        }
        Period::checkDate($rate['valid_from']);

        $db->query('INSERT INTO erp_tax_rates (tax_id, rate, base_numerator, base_denominator, valid_from, source, created_at, updated_at)
                    VALUES (:tax, :rate, :numerator, :denominator, :from, :source, :now, :now2)
                    ON CONFLICT (tax_id, valid_from) DO UPDATE SET rate = EXCLUDED.rate, base_numerator = EXCLUDED.base_numerator,
                        base_denominator = EXCLUDED.base_denominator, source = EXCLUDED.source, updated_at = EXCLUDED.updated_at');
        $db->arrayBind([
            ':tax' => $taxId, ':rate' => $rate['rate'], ':numerator' => $numerator, ':denominator' => $denominator,
            ':from' => $rate['valid_from'], ':source' => $rate['source'] ?? '', ':now' => date('Y-m-d H:i:s'), ':now2' => date('Y-m-d H:i:s'),
        ]);
        $db->execute();
    }
}
