<?php

declare(strict_types=1);

namespace App\Modules\ErpContacts;

use App\CMS\Csv;
use App\Modules\ErpCore\Money;
use Core\Database\Connection;

/**
 * Contacts from a CSV file. Its first row names the columns; the order is free
 * and unknown columns are ignored. Either every row is imported or none.
 */
final class Import
{
    /** Columns of the file, also the ones the export writes. */
    public const COLUMNS = [
        'name', 'kind', 'roles', 'reference', 'contact_person', 'email', 'phone', 'website', 'tax_number', 'country',
        'payment_terms_days', 'credit_limit', 'address', 'city', 'postal_code', 'notes',
    ];

    public const MAX_ROWS = 2000;

    /**
     * @param  string $defaultRole customer, supplier or lead: for rows without the column "roles"
     * @return array{added: int, skipped: int} Skipped rows are already there, by email, tax number, or name
     * @throws \DomainException The message is meant for the user
     */
    public static function run(Connection $db, string $csv, string $defaultRole): array
    {
        if (!isset(Contacts::ROLES[$defaultRole])) {
            throw new \DomainException('Choose customer, supplier, or lead.');
        }
        $rows  = Csv::read($csv, self::COLUMNS, 'name', self::MAX_ROWS, 'contacts');
        $known = self::known($db);
        $added = $skipped = 0;
        $errors = [];

        foreach ($rows as $line => $row) {
            $keys = self::keys($row);
            if (array_intersect_key($keys, $known) !== []) {
                $skipped++;
                continue;
            }
            try {
                self::add($db, $row, $defaultRole);
                $known += $keys + self::nameKey($row);
                $added++;
            } catch (\DomainException $e) {
                $errors[$line] = $e->getMessage();
            }
        }

        Csv::refuse($errors);

        return ['added' => $added, 'skipped' => $skipped];
    }

    private static function add(Connection $db, array $row, string $defaultRole): void
    {
        $roles = array_filter(preg_split('/[\s,;|]+/', strtolower($row['roles'] ?? '')) ?: []) ?: [$defaultRole];
        if ($unknown = array_diff($roles, array_keys(Contacts::ROLES))) {
            throw new \DomainException('"' . reset($unknown) . '" is not a role; use customer, supplier, or lead.');
        }
        $days = $row['payment_terms_days'] ?? '';
        if ($days !== '' && !ctype_digit($days)) {
            throw new \DomainException("\"{$days}\" is not a number of days.");
        }

        $data = array_intersect_key($row, Contacts::TEXTS) + ['kind' => strtolower($row['kind'] ?? '') ?: 'company', 'source' => 'import', 'payment_terms_days' => (int) $days];
        foreach ($roles as $role) {
            $data["is_{$role}"] = 1;
        }
        if (($row['credit_limit'] ?? '') !== '') {
            $data['credit_limit'] = Money::parse($row['credit_limit']);
        }

        $id = Contacts::save($db, null, $data);
        if (($row['address'] ?? '') !== '') {
            Addresses::save($db, $id, null, array_intersect_key($row, Addresses::TEXTS));
        }
    }

    /** @return array<string, true> */
    private static function known(Connection $db): array
    {
        $db->query('SELECT name, email, tax_number FROM erp_contacts WHERE deleted_at IS NULL');

        return array_merge([], ...array_map(static fn(array $row): array => self::keys($row) + self::nameKey($row), $db->resultSet() ?: []));
    }

    /** What identifies a contact: email and tax number, or the name when it has neither. @return array<string, true> */
    private static function keys(array $row): array
    {
        $keys = [];
        foreach (['email', 'tax_number'] as $column) {
            if (($row[$column] ?? '') !== '') {
                $keys["{$column}:" . strtolower($row[$column])] = true;
            }
        }

        return $keys ?: self::nameKey($row);
    }

    /** @return array<string, true> */
    private static function nameKey(array $row): array
    {
        return ['name:' . mb_strtolower($row['name'] ?? '') => true];
    }
}
