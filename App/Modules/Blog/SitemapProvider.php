<?php

declare(strict_types=1);

namespace App\Modules\Blog;

use App\CMS\I18n;
use App\CMS\Publication;
use Core\Model;

final class SitemapProvider
{
    public static function urls(string $siteUrl): array
    {
        $base = Module::basePath();
        $urls = [];
        if ($base !== '') { // otherwise the blog is the home page, which is there already
            $urls[] = ['loc' => "{$siteUrl}/{$base}", 'changefreq' => 'daily', 'priority' => '0.9'];
        }

        $posts = (new Model('posts'))->select('slug, lang, updated_at, published_at')
            ->whereRaw(...Publication::live())->orderBy('published_at', 'DESC')->get() ?: [];
        $roots = [];
        foreach ($posts as $post) {
            $roots[$post['lang']] ??= I18n::pathIn($post['lang'], $siteUrl, ltrim("{$base}/", '/'));
            $urls[] = [
                'loc'        => $roots[$post['lang']] . $post['slug'],
                'lastmod'    => substr($post['updated_at'] ?? $post['published_at'] ?? '', 0, 10),
                'changefreq' => 'weekly',
                'priority'   => '0.7',
            ];
        }

        return $urls;
    }
}
