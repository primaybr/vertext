<?php

declare(strict_types=1);

namespace App\CMS;

/** Tells why the database refused a statement, however deep the PDOException is wrapped. */
final class DbError
{
    private const UNIQUE = '23505';

    /** A row other rows refer to: 23503, or 23001 from PostgreSQL 18 on for ON DELETE RESTRICT. */
    private const IN_USE = ['23503', '23001'];

    public static function isInUse(\Throwable $e): bool
    {
        return in_array(self::state($e), self::IN_USE, true);
    }

    public static function isDuplicate(\Throwable $e): bool
    {
        return self::state($e) === self::UNIQUE;
    }

    /** The SQLSTATE code, or null when the exception did not come from the database. */
    private static function state(?\Throwable $e): ?string
    {
        for (; $e !== null; $e = $e->getPrevious()) {
            if ($e instanceof \PDOException) {
                return (string) ($e->errorInfo[0] ?? $e->getCode());
            }
        }

        return null;
    }
}
