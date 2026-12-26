<?php

declare(strict_types=1);

namespace App\Modules\Pages;

use App\CMS\I18n;
use App\CMS\Publication;
use Core\Model;

final class SitemapProvider
{
    /** One address per page and language, the same as in the canonical and hreflang links. */
    public static function urls(string $siteUrl): array
    {
        $roots = [];
        $urls  = [];
        foreach ((new Model('pages'))->select('slug, lang, updated_at')->whereRaw(...Publication::live())->get() ?: [] as $page) {
            $roots[$page['lang']] ??= I18n::pathIn($page['lang'], $siteUrl, '');
            $urls[] = [
                'loc'        => $roots[$page['lang']] . ltrim($page['slug'], '/'),
                'lastmod'    => substr($page['updated_at'] ?? '', 0, 10),
                'changefreq' => 'monthly',
                'priority'   => '0.8',
            ];
        }

        return $urls;
    }
}
