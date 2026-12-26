<?php

declare(strict_types=1);

namespace App\CMS;

use Core\Database\Connection;
use Core\Model;

/** Slugs that are unique among the rows that are not in the trash, and the notation of codes. */
final class Slug
{
    /**
     * $wanted, or $wanted-2, $wanted-3, ... when another row already uses it.
     *
     * @param string|null           $exceptId Row that may keep the slug, when editing
     * @param array<string, string> $scope    Columns the slug is unique within, e.g. ['lang' => 'en']
     */
    public static function unique(string $table, string $wanted, ?string $exceptId = null, array $scope = [], ?Connection $on = null): string
    {
        $slug = $wanted;
        for ($suffix = 2; self::taken($table, $slug, $exceptId, $scope, $on); $suffix++) {
            $slug = "{$wanted}-{$suffix}";
        }

        return $slug;
    }

    /**
     * A code such as an SKU, in capitals: letters, digits, dots, dashes and underscores.
     *
     * @throws \DomainException The message is meant for the user
     */
    public static function code(string $text): string
    {
        $code = strtoupper($text);
        if (preg_match('/^[A-Z0-9][A-Z0-9._-]*$/D', $code) !== 1) {
            throw new \DomainException('Use letters, digits, dots, dashes, or underscores for the code.');
        }

        return $code;
    }

    private static function taken(string $table, string $slug, ?string $exceptId, array $scope, ?Connection $on): bool
    {
        $query = ($on ? Model::on($on, $table) : new Model($table))->select('id')->where('slug', $slug)->whereNull('deleted_at');
        foreach ($scope as $column => $value) {
            $query->where($column, $value);
        }
        if ($exceptId !== null) {
            $query->where('id', $exceptId, '!=');
        }

        return (bool) $query->get(1);
    }
}
