<?php

declare(strict_types=1);

namespace App\Modules\ErpCore;

use Core\Database\Connection;
use Core\Model;

/**
 * Document numbers without gaps or duplicates.
 *
 * A module registers its sequences when it is installed and takes a number in the
 * transaction that confirms the document. The counter stays locked until that
 * transaction ends; if it fails, the number is free again.
 *
 * Patterns: "INV/{YYYY}/{ROMAN}/{SEQ:4}" gives "INV/2026/III/0042".
 *   {YYYY} {YY}  year      {MM} {ROMAN}  month      {SEQ} {SEQ:n}  number, with at least n digits
 */
final class Sequence
{
    /** How often counting starts again, with the date part that tells the counters apart. */
    public const RESETS = ['never' => '', 'year' => 'Y', 'month' => 'Y-m'];

    private const ROMAN = [1 => 'I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'];

    /** Create a sequence unless it exists; an administrator's changes are kept. */
    public static function register(Connection $db, string $code, string $name, string $pattern, string $reset = 'year'): void
    {
        self::check($pattern, $reset);
        $db->query('INSERT INTO erp_sequences (code, name, pattern, reset_every, created_at, updated_at)
                    VALUES (:code, :name, :pattern, :reset, :now, :now2) ON CONFLICT (code) DO NOTHING');
        $db->arrayBind([
            ':code' => $code, ':name' => $name, ':pattern' => $pattern, ':reset' => $reset,
            ':now' => date('Y-m-d H:i:s'), ':now2' => date('Y-m-d H:i:s'),
        ]);
        $db->execute();
    }

    /** Forget a sequence and its counters, when the module it belongs to is uninstalled with all its records. */
    public static function remove(Connection $db, string $code): void
    {
        foreach (['DELETE FROM erp_sequence_counters WHERE sequence_id IN (SELECT id FROM erp_sequences WHERE code = :code)', 'DELETE FROM erp_sequences WHERE code = :code'] as $sql) {
            $db->query($sql);
            $db->arrayBind([':code' => $code]);
            $db->execute();
        }
    }

    /** Take the next number for a document dated $date (Y-m-d). */
    public static function next(Connection $db, string $code, string $date): string
    {
        Tx::require($db);
        // Shared lock: numbers can be taken side by side, but not while the pattern is being changed
        $db->query('SELECT * FROM erp_sequences WHERE code = :code FOR SHARE');
        $db->arrayBind([':code' => $code]);
        $sequence = $db->single();
        if (!$sequence) {
            throw new \LogicException("Unknown document sequence \"{$code}\".");
        }

        $db->query('INSERT INTO erp_sequence_counters (sequence_id, period_key, last_number) VALUES (:id, :key, 1)
                    ON CONFLICT (sequence_id, period_key) DO UPDATE SET last_number = erp_sequence_counters.last_number + 1
                    RETURNING last_number');
        $db->arrayBind([':id' => $sequence['id'], ':key' => self::periodKey($sequence['reset_every'], $date)]);

        return self::format($sequence['pattern'], $date, (int) $db->single()['last_number']);
    }

    /** What next() would return, without taking the number. */
    public static function preview(array $sequence, string $date): string
    {
        $counter = (new Model('erp_sequence_counters'))->where('sequence_id', $sequence['id'])
            ->where('period_key', self::periodKey($sequence['reset_every'], $date))->get(1);

        return self::format($sequence['pattern'], $date, (int) ($counter['last_number'] ?? 0) + 1);
    }

    /**
     * Change how a sequence looks. Counting goes on from the last number.
     *
     * @throws \DomainException The message is meant for the user
     */
    public static function change(Connection $db, string $id, string $pattern, string $reset): void
    {
        Tx::require($db);
        self::check($pattern, $reset);
        $db->query('SELECT * FROM erp_sequences WHERE id = :id FOR UPDATE');
        $db->arrayBind([':id' => $id]);
        $sequence = $db->single();
        if (!$sequence) {
            throw new \DomainException('This sequence no longer exists.');
        }
        // Another rhythm would start a new counter at 1 and could hand out a number twice
        if ($reset !== $sequence['reset_every'] && self::isUsed($db, $id)) {
            throw new \DomainException('Numbers have already been issued, so how often counting restarts cannot change.');
        }

        Model::on($db, 'erp_sequences')->where('id', $id)->update(['pattern' => $pattern, 'reset_every' => $reset]);
    }

    public static function isUsed(Connection $db, string $id): bool
    {
        return (bool) Model::on($db, 'erp_sequence_counters')->withoutTimestamps()->select('period_key')->where('sequence_id', $id)->get(1);
    }

    /** @throws \DomainException The message is meant for the user */
    public static function check(string $pattern, string $reset): void
    {
        if (!isset(self::RESETS[$reset])) {
            throw new \DomainException('Choose how often counting restarts.');
        }
        if (preg_match_all('/\{SEQ(?::[1-9])?\}/', $pattern) !== 1) {
            throw new \DomainException('The pattern needs exactly one {SEQ}, for example INV/{YYYY}/{SEQ:5}.');
        }
        $literal = preg_replace('/\{(?:YYYY|YY|MM|ROMAN|SEQ(?::[1-9])?)\}/', '', $pattern);
        if (preg_match('#^[A-Za-z0-9/._-]*$#D', (string) $literal) !== 1 || strlen($pattern) > 60) {
            throw new \DomainException('Use letters, digits, / . _ - and the placeholders {YYYY} {YY} {MM} {ROMAN} {SEQ:5}.');
        }
        $has = static fn(string ...$tokens): bool => array_filter($tokens, static fn(string $t): bool => str_contains($pattern, $t)) !== [];
        if ($reset !== 'never' && !$has('{YYYY}', '{YY}')) {
            throw new \DomainException('Counting restarts, so the pattern has to contain the year; otherwise numbers repeat.');
        }
        if ($reset === 'month' && !$has('{MM}', '{ROMAN}')) {
            throw new \DomainException('Counting restarts every month, so the pattern has to contain the month; otherwise numbers repeat.');
        }
    }

    private static function periodKey(string $reset, string $date): string
    {
        return self::RESETS[$reset] === '' ? '' : Period::checkDate($date)->format(self::RESETS[$reset]);
    }

    private static function format(string $pattern, string $date, int $number): string
    {
        $day = Period::checkDate($date);

        return (string) preg_replace_callback('/\{(YYYY|YY|MM|ROMAN|SEQ)(?::(\d))?\}/', static fn(array $m): string => match ($m[1]) {
            'YYYY'  => $day->format('Y'),
            'YY'    => $day->format('y'),
            'MM'    => $day->format('m'),
            'ROMAN' => self::ROMAN[(int) $day->format('n')],
            'SEQ'   => str_pad((string) $number, (int) ($m[2] ?? 1), '0', STR_PAD_LEFT),
        }, $pattern);
    }
}
