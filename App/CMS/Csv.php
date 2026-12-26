<?php

declare(strict_types=1);

namespace App\CMS;

/**
 * CSV rows that are safe to open in a spreadsheet. Excel and similar programs
 * run a cell starting with = + - @ as a formula, so visitor-supplied text could
 * execute on the computer of whoever opens the export. read() takes such files back in.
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

    /**
     * The rows of a file whose first row names the columns. Their order is free, and unknown columns are ignored.
     *
     * @param  list<string> $columns  Known columns
     * @param  string       $required One the file has to have
     * @param  string       $noun     What the rows are, for messages
     * @return array<int, array<string, string>> Line number => column => trimmed text; columns the file lacks are left out
     * @throws \DomainException The message is meant for the user
     */
    public static function read(string $csv, array $columns, string $required, int $maxRows, string $noun): array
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
        if (!in_array($required, $header, true)) {
            throw new \DomainException("The first row has to name the columns, and one of them has to be \"{$required}\".");
        }

        $rows = [];
        for ($line = 2; ($cells = fgetcsv($stream, null, $separator, '"', '')) !== false; $line++) {
            if (trim(implode('', $cells)) === '') {
                continue;
            }
            if (count($rows) === $maxRows) {
                throw new \DomainException("A file can have at most {$maxRows} {$noun}. Split it into several.");
            }
            $row = [];
            foreach ($header as $i => $column) {
                // put() adds an apostrophe before text that looks like a formula, such as +62...
                $row[$column] = trim((string) preg_replace("/^'(?=\\s*[=+\\-@])/", '', str_replace("\0", '', (string) ($cells[$i] ?? ''))));
            }
            $rows[$line] = array_intersect_key($row, array_flip($columns));
        }
        fclose($stream);
        if ($rows === []) {
            throw new \DomainException("The file has no {$noun}.");
        }

        return $rows;
    }

    /**
     * Refuse an import with the first few of its mistakes.
     *
     * @param  array<int, string> $errors Line number => message
     * @throws \DomainException When there are any; the message is meant for the user
     */
    public static function refuse(array $errors, int $shown = 5): void
    {
        if ($errors === []) {
            return;
        }
        $texts = array_map(static fn(int $line, string $message): string => "Row {$line}: {$message}", array_keys($errors), $errors);
        $more  = count($texts) - $shown;

        throw new \DomainException('Nothing was imported. ' . implode(' ', array_slice($texts, 0, $shown)) . ($more > 0 ? " And {$more} more." : ''));
    }
}
