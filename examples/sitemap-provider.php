<?php
/**
 * Adding the addresses of a module to /sitemap.xml
 *
 * 1. Name the handler in App/Modules/Recipes/module.json. The label appears next to
 *    a checkbox under Admin > Sitemap:
 *
 *    "sitemap": { "label": "Recipes", "handler": "SitemapProvider::urls" }
 *
 * 2. Put this class into App/Modules/Recipes/SitemapProvider.php.
 *
 * The handler is called only while the module is enabled and its checkbox is on. If it
 * throws, the error is logged and the other modules stay in the sitemap.
 *
 * Working examples: App/Modules/{Pages,Blog,Events,Gallery,Videos}/SitemapProvider.php
 */

declare(strict_types=1);

namespace App\Modules\Recipes;

use App\CMS\Publication;
use Core\Model;

final class SitemapProvider
{
    /**
     * @param  string $siteUrl Such as "https://example.com", without a slash at the end
     * @return list<array{loc: string, lastmod?: string, changefreq?: string, priority?: string}>
     */
    public static function urls(string $siteUrl): array
    {
        $urls = [['loc' => $siteUrl . '/recipes', 'changefreq' => 'daily', 'priority' => '0.8']];

        // Only what visitors may see right now: not drafts, expired or trashed entries
        $recipes = (new Model('recipes'))->select('slug, updated_at')->whereRaw(...Publication::live())->get() ?: [];
        foreach ($recipes as $recipe) {
            $urls[] = [
                'loc'        => $siteUrl . '/recipes/' . $recipe['slug'],
                'lastmod'    => substr($recipe['updated_at'] ?? '', 0, 10),
                'changefreq' => 'weekly',
                'priority'   => '0.6',
            ];
        }

        return $urls;
    }
}
