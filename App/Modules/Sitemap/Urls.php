<?php

declare(strict_types=1);

namespace App\Modules\Sitemap;

use App\CMS\ModuleLoader;
use Core\Model;

/**
 * The addresses in /sitemap.xml. A module adds its own in module.json:
 *
 *   "sitemap": { "label": "Events", "handler": "SitemapProvider::urls" }
 *
 * The handler receives the address of the site without a slash at the end and returns a list of entries:
 * loc (required, absolute), lastmod (Y-m-d), changefreq and priority. The settings screen shows a checkbox
 * with the label.
 */
final class Urls
{
    /** @return array<string, string> Slug => label of every enabled module that adds addresses */
    public static function sources(): array
    {
        $sources = [];
        foreach (ModuleLoader::manifests() as $slug => $manifest) {
            if (isset($manifest['sitemap']['handler'])) {
                $sources[$slug] = (string) ($manifest['sitemap']['label'] ?? $manifest['name'] ?? $slug);
            }
        }

        return $sources;
    }

    public static function settingKey(string $slug): string
    {
        return "sitemap_include_{$slug}";
    }

    /** @return array<string, string> The saved settings of this module */
    public static function settings(): array
    {
        return array_column((new Model('settings'))->select('key, value')->where('grp', 'sitemap')->get() ?: [], 'value', 'key');
    }

    /** @return list<array{loc: string, lastmod?: string, changefreq?: string, priority?: string}> */
    public static function all(string $siteUrl): array
    {
        $siteUrl  = rtrim($siteUrl, '/');
        $settings = self::settings();
        $urls     = [['loc' => $siteUrl . '/', 'changefreq' => 'daily', 'priority' => '1.0']];

        foreach (array_keys(self::sources()) as $slug) {
            if (($settings[self::settingKey($slug)] ?? '1') === '0') {
                continue;
            }
            try {
                $urls = [...$urls, ...ModuleLoader::handler($slug, ModuleLoader::manifests()[$slug]['sitemap']['handler'])($siteUrl)];
            } catch (\Throwable $e) {
                error_log("Sitemap entries of {$slug} failed: " . $e->getMessage()); // the others still count
            }
        }

        return $urls;
    }
}
