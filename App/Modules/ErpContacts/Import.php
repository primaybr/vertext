<?php

declare(strict_types=1);

namespace App\Modules\ErpContacts;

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

    private const MAX_ERRORS_SHOWN = 5;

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
        $rows  = self::rows($csv);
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
                $errors[] = "Row {$line}: " . $e->getMessage();
            }
        }

        if ($errors !== []) {
            $more = count($errors) - self::MAX_ERRORS_SHOWN;
            throw new \DomainException('Nothing was imported. ' . implode(' ', array_slice($errors, 0, self::MAX_ERRORS_SHOWN)) . ($more > 0 ? " And {$more} more." : ''));
        }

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

    /** @return array<int, array<string, string>> Line number in the file => column => value */
    private static function rows(string $csv): array
    {
        $csv = (string) preg_replace('/^\xEF\xBB\xBF/', '', $csv);
        if (!mb_check_encoding($csv, 'UTF-8')) {
            $csv = mb_convert_encoding($csv, 'UTF-8', 'Windows-1252'); // what Excel writes unless told otherwise
        }
        // Excel separates with ";" where "," is the decimal separator, as in Indonesia
        $first     = (string) strtok($csv, "\r\n");
        $separator = substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $csv);
        rewind($stream);
        $header = array_map(static fn(?string $name): string => str_replace(' ', '_', strtolower(trim((string) $name))), fgetcsv($stream, null, $separator, '"', '') ?: []);
        if (!in_array('name', $header, true)) {
            throw new \DomainException('The first row has to name the columns, and one of them has to be "name".');
        }

        $rows = [];
        for ($line = 2; ($cells = fgetcsv($stream, null, $separator, '"', '')) !== false; $line++) {
            if (trim(implode('', $cells)) === '') {
                continue;
            }
            if (count($rows) === self::MAX_ROWS) {
                throw new \DomainException('A file can have at most ' . self::MAX_ROWS . ' contacts. Split it into several.');
            }
            $row = [];
            foreach ($header as $i => $column) {
                // The export puts an apostrophe before text that looks like a formula, such as +62...
                $row[$column] = trim((string) preg_replace("/^'(?=\\s*[=+\\-@])/", '', (string) ($cells[$i] ?? '')));
            }
            $rows[$line] = array_intersect_key($row, array_flip(self::COLUMNS));
        }
        fclose($stream);
        if ($rows === []) {
            throw new \DomainException('The file has no contacts.');
        }

        return $rows;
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
