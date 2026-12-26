<?php

declare(strict_types=1);

namespace App\Modules\Search;

use App\CMS\ModuleLoader;
use App\CMS\Publication;
use App\CMS\Tx;
use Core\Database\Connection;
use Core\Model;

/**
 * Keeps the search index in step with the content of all enabled modules.
 *
 * A module makes its content searchable in module.json:
 *
 *   "search": [ { "type": "post", "table": "posts", "label": "Blog", "items": "SearchSource::items" } ]
 *
 * items    receives (Connection $db, list<string> $ids) and returns the entries with these ids, or all of them
 *          for an empty list, each as id, title, body (HTML is fine) and url (without the base URL). It includes
 *          scheduled content: whether something is public is decided at the time of the search.
 * visible  optional handler that receives the alias of the table and returns [condition, binds] for entries
 *          visitors may see; without it, Publication::live()
 *
 * After a change the module calls Publication::changed($table, $ids).
 */
final class Indexer
{
    /** @return array<string, array{module: string, table: string, label: string, items: string, visible: ?string}> By type */
    public static function sources(): array
    {
        $sources = [];
        foreach (ModuleLoader::manifests() as $slug => $manifest) {
            foreach ((array) ($manifest['search'] ?? []) as $source) {
                if (preg_match('/^\w{1,20}$/D', $source['type'] ?? '') && preg_match('/^\w+$/D', $source['table'] ?? '') && isset($source['items'])) {
                    $sources[$source['type']] = $source + ['module' => $slug, 'label' => ucfirst($source['type']), 'visible' => null];
                }
            }
        }

        return $sources;
    }

    /** Read everything again. Also runs once a day, for changes nobody announced. */
    public static function rebuild(): void
    {
        $sources = self::sources();
        Tx::run(static function (Connection $db) use ($sources): void {
            $db->query('DELETE FROM search_index' . ($sources === [] ? '' : " WHERE content_type NOT IN ('" . implode("', '", array_keys($sources)) . "')"));
            $db->execute();
        });
        foreach (array_keys($sources) as $type) {
            self::refresh($type);
        }
    }

    /** Listener for "content.changed". */
    public static function onChange(array $payload): void
    {
        foreach (self::sources() as $type => $source) {
            if ($source['table'] === $payload['table']) {
                self::refresh($type, $payload['ids']);
            }
        }
    }

    /**
     * Condition for the rows of search_index that visitors may see right now, so that something trashed,
     * withdrawn or expired is never found, whatever the index says.
     *
     * @return array{0: string, 1: array<string, mixed>}
     */
    public static function visibleSql(): array
    {
        $parts = $binds = [];
        foreach (self::sources() as $type => $source) {
            [$live, $more] = $source['visible'] === null ? Publication::live('src') : ModuleLoader::handler($source['module'], $source['visible'])('src');
            $parts[]       = "(content_type = '{$type}' AND EXISTS (SELECT 1 FROM {$source['table']} src WHERE src.id = search_index.content_id AND {$live}))";
            $binds         = $more + $binds;
        }

        return [$parts === [] ? '(1 = 0)' : '(' . implode(' OR ', $parts) . ')', $binds];
    }

    /** @param list<string> $ids Empty for everything of this type */
    private static function refresh(string $type, array $ids = []): void
    {
        $source = self::sources()[$type];
        $items  = ModuleLoader::handler($source['module'], $source['items']);

        Tx::run(static function (Connection $db) use ($type, $ids, $items): void {
            $old = Model::on($db, 'search_index')->where('content_type', $type);
            ($ids === [] ? $old : $old->whereIn(['content_id' => $ids]))->delete();

            foreach ($items($db, $ids) as $item) {
                $db->query(
                    'INSERT INTO search_index (content_type, content_id, title, body, url, indexed_at)
                     VALUES (:type, :id, :title, :body, :url, :at)
                     ON CONFLICT (content_type, content_id) DO UPDATE
                     SET title = EXCLUDED.title, body = EXCLUDED.body, url = EXCLUDED.url, indexed_at = EXCLUDED.indexed_at'
                );
                $db->arrayBind([
                    ':type'  => $type,
                    ':id'    => $item['id'],
                    ':title' => mb_substr((string) $item['title'], 0, 255),
                    ':body'  => self::text((string) $item['body']),
                    ':url'   => $item['url'],
                    ':at'    => date('Y-m-d H:i:s'),
                ]);
                $db->execute();
            }
        });
    }

    private static function text(string $html): string
    {
        $html = preg_replace('#<(script|style)\b.*?</\1\s*>#is', ' ', $html) ?? $html;
        $text = html_entity_decode(strip_tags(str_replace('<', ' <', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    }
}
