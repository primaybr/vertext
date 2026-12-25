<?php

declare(strict_types=1);

namespace App\Modules\Blog;

use App\CMS\Hooks;
use App\CMS\Publication;

/** Tells other modules and webhook endpoints when a post goes public or is deleted. */
final class PostEvents
{
    /** Scheduled task: publish the posts whose time has come. */
    public static function publishDue(): void
    {
        foreach (Publication::releaseDue('posts') as $post) {
            self::published($post);
        }
    }

    /** @param array $post Row with id, title and slug */
    public static function published(array $post): void
    {
        Hooks::dispatch('post.published', self::payload($post) + ['status' => 'published']);
    }

    /** Called by App\CMS\Trash with the restored row. */
    public static function restored(array $post): void
    {
        if ($post['status'] === 'published') {
            self::published($post);
        }
    }

    /** @param array $post Row with id, title and slug */
    public static function deleted(array $post): void
    {
        Hooks::dispatch('post.deleted', self::payload($post));
    }

    private static function payload(array $post): array
    {
        return ['id' => (string) $post['id'], 'title' => (string) $post['title'], 'slug' => (string) $post['slug']];
    }
}
