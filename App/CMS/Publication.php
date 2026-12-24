<?php

declare(strict_types=1);

namespace App\CMS;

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
}
