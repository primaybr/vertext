<?php

declare(strict_types=1);

namespace App\Modules\Media\Support;

use Core\Model;

/** Finds the content that shows a media file, so nobody breaks a page by deleting it. */
final class MediaUsage
{
    /**
     * label => [table, title column, column with the file's id, columns that can contain its path]
     * Trashed content does not count. Albums are looked up separately.
     */
    private const SOURCES = [
        'Post'       => ['posts', 'title', 'featured_image_id', ['featured_image_url', 'body']],
        'Page'       => ['pages', 'title', null, ['content']],
        'Album'      => ['galleries', 'title', 'cover_image_id', ['description']],
        'Event'      => ['events', 'title', null, ['featured_image', 'body']],
        'Newsletter' => ['newsletter_campaigns', 'subject', null, ['body_html']],
        'Theme'      => ['theme_landing_blocks', 'theme_slug', null, ['blocks']],
        'Setting'    => ['settings', 'key', null, ['value']],
    ];

    /**
     * @param  list<string> $fileIds
     * @return list<string> Such as 'Post "Hello"', each place once
     */
    public static function find(array $fileIds): array
    {
        if ($fileIds === []) {
            return [];
        }

        $files = (new Model('media_files'))->select('id, filename, thumbnail_path')->whereIn(['id' => $fileIds])->get() ?: [];
        if ($files === []) {
            return [];
        }

        $tables = array_column((new Model('information_schema.tables'))->select('table_name')
            ->where('table_schema', 'public')->get() ?: [], 'table_name');

        $places = [];
        foreach (self::SOURCES as $label => [$table, $title, $idColumn, $textColumns]) {
            if (!in_array($table, $tables, true)) {
                continue;
            }
            [$condition, $binds] = self::condition($files, $idColumn, $textColumns);
            $rows = (new Model($table))->select("{$title} AS title")
                ->whereNull('deleted_at')->whereRaw($condition, $binds)->orderBy($title, 'ASC')->get() ?: [];
            foreach ($rows as $row) {
                $places[] = "{$label} \"{$row['title']}\"";
            }
        }

        if (in_array('gallery_items', $tables, true)) {
            $rows = (new Model('gallery_items'))->select('galleries.title')
                ->join('galleries', 'galleries.id = gallery_items.gallery_id', 'INNER')
                ->whereIn(['gallery_items.media_file_id' => array_column($files, 'id')])
                ->whereNull('gallery_items.deleted_at')->whereNull('galleries.deleted_at')
                ->orderBy('galleries.title', 'ASC')->get() ?: [];
            foreach ($rows as $row) {
                $places[] = "Album \"{$row['title']}\"";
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

    /** @return array{0: string, 1: array<string, string>} Condition and binds: any of the files, in any of the columns */
    private static function condition(array $files, ?string $idColumn, array $textColumns): array
    {
        $any = $binds = [];
        foreach (array_values($files) as $i => $file) {
            if ($idColumn !== null) {
                $any[] = "{$idColumn} = :id{$i}";
                $binds[":id{$i}"] = (string) $file['id'];
            }
            foreach (array_unique(array_filter([$file['filename'], $file['thumbnail_path']])) as $n => $path) {
                foreach ($textColumns as $c => $column) {
                    // The landing page stores JSON, where a slash is written as \/
                    $key         = ":path{$i}_{$n}_{$c}";
                    $any[]       = "REPLACE({$column}, '\\/', '/') LIKE {$key}";
                    $binds[$key] = '%' . addcslashes((string) $path, '%_\\') . '%';
                }
            }
        }

        return ['(' . implode(' OR ', $any) . ')', $binds];
    }
}
