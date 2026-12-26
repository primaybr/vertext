<?php

declare(strict_types=1);

namespace App\CMS;

use Core\Database\Connection;
use Core\Model;

/**
 * Restores or permanently deletes what the enabled modules have soft-deleted.
 *
 * A module lists its tables in module.json. "table", "label", "title" (the
 * column shown to the user) and "permission" are required:
 *
 *   "trash": [ {
 *     "table": "pages", "label": "Pages", "title": "title", "permission": "pages.delete",
 *     "slug": true, "scope": ["lang"],
 *     "restored": "PageEvents::restored"
 *   } ]
 *
 * slug      the table has a slug that is unique among live rows, within "scope";
 *           a restored row gets a new one if its own was taken meanwhile
 * unique    columns no other live row may share, such as "email"
 * children  {"table": "foreign key"}: rows trashed together with their parent
 * related   {"table": "column"}: rows without a foreign key, deleted for good
 *           together with the parent
 * restored  handler that receives the row after it was restored
 */
final class Trash
{
    /**
     * What can be trashed on this site, by table name.
     *
     * @param  callable(string): bool|null $can Permission check; leave out for everything
     * @return array<string, array>
     */
    public static function types(?callable $can = null): array
    {
        $types = [];
        foreach (ModuleLoader::manifests() as $slug => $manifest) {
            foreach ((array) ($manifest['trash'] ?? []) as $type) {
                if (self::isValid($type) && ($can === null || $can($type['permission']))) {
                    $types[$type['table']] = $type + [
                        'module' => $slug, 'slug' => false, 'scope' => [], 'unique' => [], 'children' => [], 'related' => [], 'restored' => null,
                    ];
                }
            }
        }

        return $types;
    }

    public static function count(string $table): int
    {
        return (int) (new Model($table))->whereNotNull('deleted_at')->totalRows();
    }

    /** @return list<array{id: string, title: string, deleted_at: string, deleted_by_name: ?string}> */
    public static function items(array $type, int $limit, int $offset): array
    {
        $table = $type['table'];

        return (new Model($table))
            ->select("{$table}.id, {$table}.{$type['title']} AS title, {$table}.deleted_at, users.name AS deleted_by_name")
            ->join('users', "users.id = {$table}.deleted_by", 'LEFT')
            ->whereNotNull("{$table}.deleted_at")
            ->orderBy("{$table}.deleted_at", 'DESC')
            ->limitOffset($limit, $offset)
            ->get() ?: [];
    }

    /**
     * Put a row back the way it was.
     *
     * @return array|null The restored row, or null when it is not in the trash
     * @throws \DomainException When another row has taken its place; the message is meant for the user
     */
    public static function restore(array $type, string $id): ?array
    {
        $table = $type['table'];
        $work  = static function (Model $orm) use ($type, $table, $id): ?array {
            $row = self::lock($orm->db, $table, $id);
            if ($row === null) {
                return null;
            }

            foreach ($type['unique'] as $column) {
                if (Model::on($orm->db, $table)->select('id')->where($column, (string) $row[$column])->whereNull('deleted_at')->get(1)) {
                    throw new \DomainException("Cannot restore: \"{$row[$column]}\" is in use again. Remove the current entry first.");
                }
            }

            $back = ['deleted_at' => null, 'deleted_by' => null];
            if ($type['slug']) {
                $scope        = array_intersect_key($row, array_flip($type['scope']));
                $back['slug'] = Slug::unique($table, (string) $row['slug'], $id, $scope, $orm->db);
            }
            Model::on($orm->db, $table)->where('id', $id)->update($back);

            // Only what went to the trash in the same action, not what was deleted before
            foreach ($type['children'] as $child => $key) {
                Model::on($orm->db, $child)->where($key, $id)->where('deleted_at', (string) $row['deleted_at'])
                    ->update(['deleted_at' => null, 'deleted_by' => null]);
            }

            return $back + $row;
        };
        try {
            $row = (new Model($table))->transaction($work);
        } catch (\Throwable $e) {
            throw DbError::isDuplicate($e) ? new \DomainException('Cannot restore: another entry has taken its place. Change or remove that one first.', 0, $e) : $e;
        }

        if ($row !== null) {
            Publication::changed($table, [$id]);
            if ($type['restored'] !== null) {
                ModuleLoader::handler($type['module'], $type['restored'])($row);
            }
        }

        return $row;
    }

    /**
     * Delete one trashed row for good. Rows that are not in the trash are left alone.
     *
     * @throws \DomainException When other records still refer to it; the message is meant for the user
     */
    public static function purge(array $type, string $id): bool
    {
        try {
            return self::purgeRow($type, $id);
        } catch (\Throwable $e) {
            if (DbError::isInUse($e)) {
                throw new \DomainException('This is still used by other records, so it can only stay in the trash.', 0, $e);
            }
            throw $e;
        }
    }

    private static function purgeRow(array $type, string $id): bool
    {
        return (new Model($type['table']))->transaction(static function (Model $orm) use ($type, $id): bool {
            if (self::lock($orm->db, $type['table'], $id) === null) {
                return false;
            }
            foreach ($type['related'] as $table => $column) {
                Model::on($orm->db, $table)->where($column, $id)->delete();
            }

            return Model::on($orm->db, $type['table'])->where('id', $id)->delete() > 0;
        });
    }

    /** Delete everything of one type that is in the trash, except what is still in use. @return int Number of rows deleted */
    public static function purgeAll(array $type): int
    {
        $deleted = 0;
        foreach ((new Model($type['table']))->select('id')->whereNotNull('deleted_at')->get() ?: [] as $row) {
            try {
                $deleted += (int) self::purge($type, (string) $row['id']);
            } catch (\DomainException) {
                // Still in use: it stays
            }
        }

        return $deleted;
    }

    /** The trashed row, locked until the transaction ends, or null when there is none. */
    private static function lock(Connection $db, string $table, string $id): ?array
    {
        $db->query("SELECT * FROM {$table} WHERE id = :id AND deleted_at IS NOT NULL FOR UPDATE");
        $db->arrayBind([':id' => $id]);

        return $db->single() ?: null;
    }

    /** Table and column names go into SQL as they are, so they have to be plain identifiers. */
    private static function isValid(mixed $type): bool
    {
        if (!is_array($type) || empty($type['label']) || empty($type['permission'])) {
            return false;
        }
        $names = array_merge(
            [$type['table'] ?? '', $type['title'] ?? ''],
            $type['scope'] ?? [], $type['unique'] ?? [],
            array_keys($type['children'] ?? []), array_values($type['children'] ?? []),
            array_keys($type['related'] ?? []), array_values($type['related'] ?? [])
        );

        return array_filter($names, static fn(mixed $name): bool => preg_match('/^[a-z_][a-z0-9_]*$/', (string) $name) !== 1) === [];
    }
}
