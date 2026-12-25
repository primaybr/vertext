<?php

declare(strict_types=1);

namespace App\Modules\Pages;

use App\CMS\Hooks;
use App\CMS\Publication;

/** Tells other modules and webhook endpoints when a page goes public or is deleted. */
final class PageEvents
{
    /** Scheduled task: publish the pages whose time has come. */
    public static function publishDue(): void
    {
        foreach (Publication::releaseDue('pages') as $page) {
            self::published($page);
        }
    }

    /** @param array $page Row with id, title and slug */
    public static function published(array $page): void
    {
        Hooks::dispatch('page.published', self::payload($page) + ['status' => 'published']);
    }

    /** Called by App\CMS\Trash with the restored row. */
    public static function restored(array $page): void
    {
        if ($page['status'] === 'published') {
            self::published($page);
        }
    }

    /** @param array $page Row with id, title and slug */
    public static function deleted(array $page): void
    {
        Hooks::dispatch('page.deleted', self::payload($page));
    }

    private static function payload(array $page): array
    {
        return ['id' => (string) $page['id'], 'title' => (string) $page['title'], 'slug' => (string) $page['slug']];
    }
}
