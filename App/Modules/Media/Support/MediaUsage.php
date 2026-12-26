<?php

declare(strict_types=1);

namespace App\Modules\Media\Support;

use Core\Model;

/**
 * Finds the content that shows a media file, so nobody breaks a page by deleting it.
 *
 * A module names its places in module.json:
 *
 *   "media_usage": [ {
 *     "label": "Post", "table": "posts", "title": "title",
 *     "id": "featured_image_id",                 column with the id of a file
 *     "ids": ["images"],                         columns with a JSON list of ids
 *     "text": ["featured_image_url", "body"],    columns that can contain the address of a file
 *     "items": { "table": "gallery_items", "parent": "gallery_id", "id": "media_file_id" }    rows below it
 *   } ]
 *
 * Only label, table and title are required. Content of a disabled module counts too, because it comes back
 * when the module is enabled again. Trashed content does not.
 */
final class MediaUsage
{
    /**
     * @param  list<string> $fileIds
     * @return list<string> Such as 'Post "Hello"', each place once
     */
    public static function find(array $fileIds): array
    {
        $files = $fileIds === [] ? [] : ((new Model('media_files'))->whereIn(['id' => $fileIds])->get() ?: []);
        if ($files === []) {
            return [];
        }

        $places = [];
        foreach (self::sources() as $source) {
            [$condition, $binds] = self::condition($source, $files);
            $query = (new Model($source['table']))->select("{$source['title']} AS title")->whereRaw($condition, $binds)->orderBy($source['title'], 'ASC');
            foreach (($source['trash'] ? $query->whereNull('deleted_at') : $query)->get() ?: [] as $row) {
                $places[] = "{$source['label']} \"{$row['title']}\"";
            }
        }

        return array_values(array_unique($places));
    }

    /** One sentence for the delete dialog; '' when the files are not in use. */
    public static function warning(array $fileIds, int $shown = 5): string
    {
        $places = self::find($fileIds);
        if ($places === []) {
            return '';
        }
        $rest = count($places) - $shown;

        return 'Still in use: ' . implode(', ', array_slice($places, 0, $shown))
            . ($rest > 0 ? " and {$rest} more" : '') . '. The image will be missing there.';
    }

    /** @return list<array> The declared places whose tables exist, without columns that do not (yet) */
    private static function sources(): array
    {
        $columns = [];
        foreach ((new Model('information_schema.columns'))->select('table_name, column_name')->where('table_schema', 'public')->get() ?: [] as $row) {
            $columns[$row['table_name']][$row['column_name']] = true;
        }

        $declared = [];
        foreach (glob(ROOT . 'App/Modules/*/module.json') ?: [] as $file) {
            array_push($declared, ...(json_decode((string) file_get_contents($file), true)['media_usage'] ?? []));
        }
        $declared[] = ['label' => 'Setting', 'table' => 'settings', 'title' => 'key', 'text' => ['value']];

        $sources = [];
        foreach ($declared as $source) {
            $known = $columns[$source['table']] ?? [];
            $has   = static fn(string $column): bool => isset($known[$column]);
            $items = $source['items'] ?? null;
            $source = [
                'id'    => isset($source['id']) && $has($source['id']) ? $source['id'] : null,
                'ids'   => array_filter($source['ids'] ?? [], $has),
                'text'  => array_filter($source['text'] ?? [], $has),
                'items' => $items !== null && isset($columns[$items['table']][$items['parent']], $columns[$items['table']][$items['id']]) ? $items : null,
                'trash' => $has('deleted_at'),
            ] + $source;
            if ($has($source['title']) && ($source['id'] !== null || $source['ids'] !== [] || $source['text'] !== [] || $source['items'] !== null)) {
                $sources[] = $source;
            }
        }

        return $sources;
    }

    /** @return array{0: string, 1: array<string, string>} Condition and binds: any of the files, in any of the columns */
    private static function condition(array $source, array $files): array
    {
        $any = $binds = [];
        foreach (array_values($files) as $i => $file) {
            $id = ":id{$i}";
            if ($source['id'] !== null) {
                $any[] = "{$source['id']} = {$id}";
            }
            if ($source['items'] !== null) {
                ['table' => $table, 'parent' => $parent, 'id' => $column] = $source['items'];
                $any[] = "EXISTS (SELECT 1 FROM {$table} item WHERE item.{$parent} = {$source['table']}.id AND item.{$column} = {$id} AND item.deleted_at IS NULL)";
            }
            if ($source['id'] !== null || $source['items'] !== null) {
                $binds[$id] = (string) $file['id'];
            }
            foreach ($source['ids'] as $column) {
                $any[]                = "CAST({$column} AS TEXT) LIKE :list{$i}";
                $binds[":list{$i}"] = "%\"{$file['id']}\"%";
            }
            foreach ($source['text'] === [] ? [] : array_values(array_unique(array_filter([$file['filename'], $file['thumbnail_path'], $file['medium_path'] ?? null]))) as $n => $path) {
                $binds[":path{$i}_{$n}"] = '%' . addcslashes((string) $path, '%_\\') . '%';
                foreach ($source['text'] as $column) {
                    // The landing page stores JSON, where a slash is written as \/
                    $any[] = "REPLACE({$column}, '\\/', '/') LIKE :path{$i}_{$n}";
                }
            }
        }

        return ['(' . implode(' OR ', $any) . ')', $binds];
    }
}
