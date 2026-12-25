<?php

declare(strict_types=1);

namespace App\Modules\ErpCore;

use Core\Database\Connection;
use Core\Model;

/** Adds up the lines of an order or invoice. Tax is rounded once per tax and document, not per line. */
final class Totals
{
    /**
     * @param list<array{quantity: string, unit_price: string, discount: string, tax_id: ?string}> $lines "discount" is a percentage
     * @return array{lines: list<array>, net: string, tax: string, total: string, taxes: list<array{tax_id: string, name: string, rate: string, base: string, amount: string}>}
     *         The lines with their "net"
     * @throws \DomainException The message is meant for the user
     */
    public static function calculate(Connection $db, string $date, array $lines): array
    {
        $perTax = [];
        foreach ($lines as &$line) {
            $line['net'] = self::net($line['quantity'], $line['unit_price'], $line['discount']);
            if ($line['tax_id'] !== null) {
                $perTax[$line['tax_id']] = Money::add($perTax[$line['tax_id']] ?? '0', $line['net']);
            }
        }
        unset($line);

        $taxes = [];
        foreach ($perTax as $taxId => $net) {
            $rate    = Tax::rateOn($db, (string) $taxId, $date);
            $amounts = Tax::calculate($net, $rate);
            $taxes[] = ['tax_id' => (string) $taxId, 'name' => Model::on($db, 'erp_taxes')->where('id', (string) $taxId)->get(1)['name'], 'rate' => Tax::describe($rate), 'base' => $amounts['base'], 'amount' => $amounts['tax']];
        }
        $net = Money::add('0', ...array_column($lines, 'net'));
        $tax = Money::add('0', ...array_column($taxes, 'amount'));

        return ['lines' => $lines, 'net' => $net, 'tax' => $tax, 'total' => Money::add($net, $tax), 'taxes' => $taxes];
    }

    /** Price of a line after its discount, rounded to the currency. */
    public static function net(string $quantity, string $unitPrice, string $discount = '0'): string
    {
        return Money::toCurrency(bcdiv(bcmul(bcmul($quantity, $unitPrice, 8), bcsub('100', $discount, 4), 12), '100', 12));
    }
}
