<?php

declare(strict_types=1);

namespace App\CMS;

/**
 * CSV rows that are safe to open in a spreadsheet. Excel and similar programs
 * run a cell starting with = + - @ as a formula, so visitor-supplied text could
 * execute on the computer of whoever opens the export.
 */
final class Csv
{
    /** @param resource $handle */
    public static function put($handle, array $row): void
    {
        fputcsv($handle, array_map(self::cell(...), $row), ',', '"', '');
    }

    /** A leading apostrophe makes spreadsheets show the value as plain text. */
    public static function cell(mixed $value): mixed
    {
        if (!is_string($value) || is_numeric($value)) {
            return $value;
        }

        return preg_match('/^\s*[=+\-@]|^[\t\r]/', $value) ? "'" . $value : $value;
    }
}
