<?php

declare(strict_types=1);

namespace App\Modules\Videos;

use Core\Model;

final class SitemapProvider
{
    public static function urls(string $siteUrl): array
    {
        $urls = [];

        $urls[] = [
            'loc'        => $siteUrl . '/videos',
            'changefreq' => 'weekly',
            'priority'   => '0.6',
        ];

        $videos = (new Model('videos'))
            ->select('slug, updated_at')
            ->where('status', 'published')
            ->whereNull('deleted_at')
            ->get() ?: [];

        foreach ($videos as $video) {
            $urls[] = [
                'loc'        => $siteUrl . '/videos/' . $video['slug'],
                'lastmod'    => substr($video['updated_at'] ?? '', 0, 10),
                'changefreq' => 'monthly',
                'priority'   => '0.5',
            ];
        }

        return $urls;
    }
}
