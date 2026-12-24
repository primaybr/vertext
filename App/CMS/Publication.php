<?php

declare(strict_types=1);

namespace App\CMS;

use Core\Model;

/**
 * The one rule for whether a post or page is public right now: not trashed,
 * published or scheduled for a time that has passed, and not expired.
 *
 * published_at and expire_at are stored in the site's timezone, while the
 * database session runs in UTC, so the current time comes from PHP. SQL NOW()
 * would shift every schedule by the site's UTC offset.
 */
final class Publication
{
    /**
     * Condition and binds for Core\Model::whereRaw(...Publication::live('posts')).
     *
     * @param string $table Table name or alias used in the query; '' for unqualified columns
     * @return array{0: string, 1: array<string, string>}
     */
    public static function live(string $table = ''): array
    {
        $c = $table === '' ? '' : $table . '.';

        return [
            "({$c}deleted_at IS NULL"
            . " AND ({$c}status = 'published' OR ({$c}status = 'scheduled' AND {$c}published_at <= :live_now))"
            . " AND ({$c}expire_at IS NULL OR {$c}expire_at > :live_now))",
            [':live_now' => date('Y-m-d H:i:s')],
        ];
    }

    /**
     * Turn scheduled rows whose time has come into published ones. Visitors see
     * them on time either way; this makes the change visible to the rest of the
     * system and refreshes cached pages.
     *
     * @return list<array{id: string, title: string, slug: string}> The rows this call published
     */
    public static function releaseDue(string $table): array
    {
        $due = (new Model($table))->select('id, title, slug')
            ->where('status', 'scheduled')->whereRaw(...self::live())->get() ?: [];

        // The status check in the update keeps two overlapping runs from both reporting a row
        $released = array_values(array_filter($due, static fn (array $row): bool => (new Model($table))
            ->where('id', $row['id'])->where('status', 'scheduled')->update(['status' => 'published']) === 1));

        if ($released !== []) {
            PageCache::flushPages();
        }

        return $released;
    }
}
