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
    /** Statuses that make content public, now or later */
    private const PUBLIC = ['published', 'scheduled'];

    /** What a user without the publish permission is told */
    public const REFUSED = 'You are not allowed to publish or unpublish. Save it as a draft and ask someone who can.';

    /**
     * May the signed-in user move content from one status to another? Making it
     * public and taking it offline both need the publish permission.
     *
     * @param string|null $from Current status; null for new content
     */
    public static function mayChange(string $permission, ?string $from, string $to): bool
    {
        return $from === $to
            || array_intersect([$from, $to], self::PUBLIC) === []
            || Auth::can($permission);
    }

    /**
     * $data without the dates that decide when public content is visible, unless
     * the signed-in user may publish.
     */
    public static function keepSchedule(string $permission, string $status, array $data): array
    {
        return in_array($status, self::PUBLIC, true) && !Auth::can($permission)
            ? array_diff_key($data, ['published_at' => 1, 'expire_at' => 1])
            : $data;
    }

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
            self::changed($table, array_column($released, 'id'));
        }

        return $released;
    }

    /**
     * Call this after public content was created, changed, trashed or restored. It clears the cached pages and
     * sends the event "content.changed", so that the search index and others can follow.
     *
     * @param list<string> $ids Rows of $table; empty when it can be any, such as after a change of all addresses
     */
    public static function changed(string $table, array $ids = []): void
    {
        PageCache::flushPages();
        Hooks::dispatch('content.changed', ['table' => $table, 'ids' => array_values($ids)]);
    }
}
