<?php

declare(strict_types=1);

namespace App\Modules\Catalog;

use App\CMS\ModuleLoader;
use App\CMS\Money;
use App\Modules\Media\Support\MediaPickerUrlResolver;
use Core\Database\Connection;
use Core\Model;

/** What describes a product or a group of variants for customers: images, specifications, weight and size. */
final class Details
{
    public const MAX_IMAGES = 12;

    /** Column => [label, digits before the point, digits after it] */
    public const MEASURES = [
        'weight' => ['Weight in grams', 9, 3], 'length' => ['Length in cm', 6, 2], 'width' => ['Width in cm', 6, 2], 'height' => ['Height in cm', 6, 2],
    ];

    private const MAX_SPECIFICATIONS = 50;

    /**
     * Check these columns, as far as they are there, and bring them into the form the database stores.
     *
     * @param  array      $data    "images" is a list of ids of media files, "specifications" a list of [name, value]
     * @param  array|null $current The record before the change; images it already has may stay when their file is gone
     * @return array Only the columns named here
     * @throws \DomainException The message is meant for the user
     */
    public static function check(Connection $db, array $data, ?array $current): array
    {
        $checked = [];
        foreach (array_intersect_key(self::MEASURES, $data) as $column => [$label, $digits, $decimals]) {
            $value = $data[$column];
            if ($value !== null && (Money::cmp($value, '0') < 0 || Money::cmp($value, '1' . str_repeat('0', $digits)) >= 0)) {
                throw new \DomainException("{$label}: enter a number from 0 to " . str_repeat('9', $digits) . '.');
            }
            $checked[$column] = $value === null || Money::isZero($value) ? null : Money::round($value, $decimals);
        }
        if (isset($data['specifications'])) {
            $checked['specifications'] = self::json(is_string($data['specifications']) ? self::decode($data['specifications']) : $data['specifications']);
        }
        if (isset($data['images'])) {
            $checked['images'] = self::json(self::checkImages($db, is_string($data['images']) ? self::decode($data['images']) : $data['images'], self::decode($current['images'] ?? '[]')));
        }

        return $checked;
    }

    /**
     * Specifications as typed: one per line, such as "Material: Cotton".
     *
     * @return list<array{0: string, 1: string}>
     * @throws \DomainException The message is meant for the user
     */
    public static function specifications(string $text): array
    {
        $list = [];
        foreach (preg_split('/\R/u', $text) ?: [] as $line) {
            if (($line = trim($line)) === '') {
                continue;
            }
            [$name, $value] = array_map(trim(...), explode(':', $line, 2)) + [1 => ''];
            if ($name === '' || $value === '') {
                throw new \DomainException("Write \"{$line}\" as name and value, such as \"Material: Cotton\".");
            }
            if (mb_strlen($name) > 60 || mb_strlen($value) > 500) {
                throw new \DomainException("\"{$name}\": a specification can have 60 characters for the name and 500 for the value.");
            }
            $list[] = [$name, $value];
        }
        if (count($list) > self::MAX_SPECIFICATIONS) {
            throw new \DomainException('There can be at most ' . self::MAX_SPECIFICATIONS . ' specifications.');
        }

        return $list;
    }

    /** The other way round, for a form or a file. */
    public static function text(string $json): string
    {
        return implode("\n", array_map(static fn(array $spec): string => "{$spec[0]}: {$spec[1]}", self::decode($json)));
    }

    /**
     * Add "pictures" to products or groups: the images whose files still exist, in their order.
     *
     * @param  list<array> $rows    With the column "images"
     * @param  string      $baseUrl Put before the addresses
     * @param  bool        $first   Only the main image, for lists
     * @return list<array> Each picture has id, url, thumbnail_url and alt
     */
    public static function withPictures(array $rows, string $baseUrl, bool $first = false): array
    {
        $wanted = array_map(static fn(array $row): array => self::decode($row['images'] ?? '[]'), $rows);
        $files  = self::files(array_values(array_unique(array_merge([], ...$wanted))));
        foreach ($rows as $i => $row) {
            $pictures = [];
            foreach ($wanted[$i] as $id) {
                if (isset($files[$id])) {
                    $pictures[] = ['id' => $id, 'alt' => (string) ($files[$id]['alt_text'] ?? '')] + MediaPickerUrlResolver::resolve($baseUrl, $files[$id]['filename'], $files[$id]['thumbnail_path']);
                }
            }
            $rows[$i]['pictures'] = $first ? array_slice($pictures, 0, 1) : $pictures;
        }

        return $rows;
    }

    public static function decode(?string $json): array
    {
        return (array) json_decode((string) $json, true);
    }

    public static function json(array $value): string
    {
        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    /** @return list<string> */
    private static function checkImages(Connection $db, array $ids, array $current): array
    {
        $ids = array_values(array_unique(array_filter(array_map(strval(...), $ids))));
        if (count($ids) > self::MAX_IMAGES) {
            throw new \DomainException('There can be at most ' . self::MAX_IMAGES . ' images.');
        }
        if (array_diff($ids, $current, array_keys(self::files($ids, $db))) !== []) {
            throw new \DomainException('Choose images from the media library.');
        }

        return $ids;
    }

    /** @return array<string, array> Image files by id; none while the Media module is not there */
    private static function files(array $ids, ?Connection $db = null): array
    {
        $ids = array_values(array_filter($ids, static fn(mixed $id): bool => is_string($id) && preg_match('/^[a-f0-9\-]{36}$/D', $id) === 1));
        if ($ids === [] || !ModuleLoader::isEnabled('media')) {
            return [];
        }
        $query = $db === null ? new Model('media_files') : Model::on($db, 'media_files');
        $rows  = $query->select('id, filename, thumbnail_path, alt_text')->whereIn(['id' => $ids])->whereRaw("mime_type LIKE 'image/%'")->whereNull('deleted_at')->get() ?: [];

        return array_column($rows, null, 'id');
    }
}
