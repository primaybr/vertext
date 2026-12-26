# Sitemap Module

The Sitemap module (`slug: sitemap`) automatically generates `/sitemap.xml` and `/robots.txt` from your published content, with a small settings screen to control what's included.

## Features

- Automatic XML sitemap at `/sitemap.xml` from the public content of every enabled module that adds addresses: Pages, Blog, Events, Gallery, and Videos
- One address per language for pages and posts, the same as in their canonical link
- `/robots.txt` with a default `Disallow: /admin/` plus any admin-configured extra paths, and a `Sitemap:` line pointing at `/sitemap.xml`
- Home page and blog index included with appropriate priorities
- Any module can add its own addresses, see [below](#adding-addresses-from-a-module)
- Site URL resolved from settings, falls back to the current HTTP host
- 1-hour `Cache-Control` header on the sitemap to avoid hammering the database on every crawl
- A module that fails is written to the PHP error log and left out; the rest of the sitemap stays

## Installation

Go to **Admin > Modules** and click **Install** next to Sitemap (or **Update** if you already have an older version installed). No database tables are created. Settings keys:

| Setting key | Default | Description |
|-------------|---------|--------------|
| `sitemap_include_{slug}` | `1` | Include the content of this module, such as `sitemap_include_blog`. A disabled module is left out and keeps its setting |
| `robots_extra_disallow` | `` (empty) | Newline-separated extra `Disallow:` paths for `/robots.txt` |

Edit these from **Admin → Sitemap** (requires the `sitemap.settings` permission).

## Routes

| Method | Path | Description |
|--------|------|--------------|
| GET | `/sitemap.xml` | XML sitemap (no auth required) |
| GET | `/robots.txt` | Plain-text robots file (no auth required) |
| GET | `/admin/sitemap/settings` | Settings screen |
| POST | `/admin/sitemap/settings/save` | Save settings |

## URL Priorities

| URL | Priority | Change frequency |
|-----|----------|-------------------|
| Home page (`/`) | 1.0 | daily |
| Blog index (`/{blog_base}`) | 0.9 | daily |
| Published pages | 0.8 | monthly |
| Events index (`/events`) | 0.8 | daily |
| Published events | 0.6 | weekly |
| Published blog posts | 0.7 | weekly |
| Gallery / Videos index | 0.6 | weekly |
| Published gallery albums / videos | 0.5 | monthly |

## Sample robots.txt

```text
User-agent: *
Disallow: /admin/
Disallow: /private/

Sitemap: https://example.com/sitemap.xml
```

## Sample sitemap.xml

```xml
<?xml version="1.0" encoding="UTF-8"?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
  <url>
    <loc>https://example.com/</loc>
    <lastmod>2026-06-25</lastmod>
    <changefreq>daily</changefreq>
    <priority>1.0</priority>
  </url>
  <url>
    <loc>https://example.com/about</loc>
    <lastmod>2026-06-20</lastmod>
    <changefreq>monthly</changefreq>
    <priority>0.8</priority>
  </url>
  <url>
    <loc>https://example.com/blog/my-first-post</loc>
    <lastmod>2026-06-18</lastmod>
    <changefreq>weekly</changefreq>
    <priority>0.7</priority>
  </url>
</urlset>
```

## Adding Addresses from a Module

Name a handler in `module.json`. The label appears next to a checkbox on the settings screen.

```json
"sitemap": { "label": "Items", "handler": "SitemapProvider::urls" }
```

The handler is a public static method, relative to the module's namespace. It receives the address of the site
without a slash at the end, and returns a list of entries. Only `loc` is required.

```php
namespace App\Modules\MyModule;

use Core\Model;

final class SitemapProvider
{
    public static function urls(string $siteUrl): array
    {
        $items = (new Model('my_items'))->select('slug, updated_at')
            ->where('status', 'published')->whereNull('deleted_at')->get() ?: [];

        return array_map(static fn (array $item): array => [
            'loc'        => $siteUrl . '/items/' . $item['slug'],
            'lastmod'    => substr($item['updated_at'] ?? '', 0, 10),
            'changefreq' => 'weekly',
            'priority'   => '0.6',
        ], $items);
    }
}
```

It is called only while the module is enabled and its checkbox is on. For content in several languages, build the
address with `I18n::pathIn($lang, $siteUrl, $path)`, as `App/Modules/Pages/SitemapProvider.php` does. See also
[examples/sitemap-provider.php](../examples/sitemap-provider.php).

The interface `App\Modules\Sitemap\SitemapProvider` of earlier versions is gone. It had no way to register a class of
your own, so only the modules that come with Vertext used it.

## Permissions

`sitemap.settings` - required to view/edit the settings screen. `/sitemap.xml` and `/robots.txt` remain public routes with no permission check, accessible to all visitors and search engine crawlers.

## Notes

- Both `sitemap.xml` and `robots.txt` are registered as standard Vertext routes, so they respect the `baseUrl` setting.
- Submit your sitemap to search engines via Google Search Console or Bing Webmaster Tools at `https://yourdomain.com/sitemap.xml`.
- If your site is behind a load balancer or reverse proxy, ensure `settings.site_url` is set to the correct canonical URL so `<loc>` entries (and the `<link rel="canonical">` tag on every page) are correct.
