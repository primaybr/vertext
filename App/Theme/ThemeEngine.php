<?php

declare(strict_types=1);

namespace App\Theme;

use App\CMS\I18n;
use App\CMS\ModuleLoader;
use App\CMS\Site;

/**
 * ThemeEngine - wraps public-facing module views in the active site theme.
 *
 * Usage from a front-end controller:
 *   ThemeEngine::render('modules/blog/front/index', $data);
 *
 * $data may include special keys consumed by the layout:
 *   page_title       - text for <title> and og:title
 *   page_description - meta description
 *   page_image       - og:image URL
 *   page_lang        - language of the content, when it is not the visitor's because there is no translation
 *
 * Canonical URL and twitter:card tags are computed automatically for every
 * render() call (see App/Views/_shared/seo-meta.php) - no per-controller
 * opt-in needed beyond the page_title/page_description/page_image keys above.
 *
 * Theme assets live in App/Themes/{name}/ (source, git-tracked).
 * On first request, and when they have changed, they are deployed to Public/themes/{name}/ automatically.
 * A theme can bring its own version of any front-end view: App/Themes/{name}/views/{view}.php.
 */
class ThemeEngine
{
    private static string $resolvedTheme = '';

    // -- Public API -------------------------------------------------------------

    /**
     * Render a front-end view wrapped in the active theme layout.
     *
     * The view file is the theme's own one if it has it, and App/Views/{view}.php otherwise (same
     * convention as the core template parser) so ModuleManager::deployViews() applies.
     */
    public static function render(string $view, array $data = []): void
    {
        $theme = self::activeTheme();
        self::deployIfNeeded($theme);

        $content  = self::renderView($view, $data, $theme);
        $baseUrl  = $data['baseUrl'] ?? '';
        $themeUrl = $baseUrl . '/themes/' . $theme;

        // Derive which module "owns" this page from the view path convention
        // every front controller already follows (e.g. 'modules/blog/front/index'
        // -> 'blog'), so the layout can ask ModuleLoader::frontAssets() for just
        // this module's own front CSS/JS instead of every enabled module's.
        // Null for anything that doesn't match (error pages) - frontAssets()
        // falls back to the old union-of-everything behavior in that case.
        $currentModule = null;
        if (preg_match('#^modules/([a-z0-9\-]+)/#', $view, $__moduleMatch)) {
            $currentModule = $__moduleMatch[1];
        }
        if (isset($data['front_asset_modules']) && is_array($data['front_asset_modules'])) {
            $currentModule = $data['front_asset_modules'];
        }

        // Load general site settings for nav/footer
        $site     = self::siteSettings();
        $siteName = $site['site_name']        ?? 'Vertext';
        $siteDesc = $site['site_description'] ?? '';

        // Extract common page-meta keys so layout can reference them directly.
        // pageDesc falls back to the site-wide description so pages that don't
        // set their own still emit a <meta name="description"> instead of
        // omitting it entirely.
        $pageTitle = $data['page_title']       ?? '';
        $pageDesc  = ($data['page_description'] ?? '') ?: $siteDesc;
        $pageImage = $data['page_image']       ?? '';

        // Canonical URL: the site_url setting if there is one, the language of the content, and no
        // query string, so that it is the clean address and not a paginated or tracked variant.
        // Config/Routes.php has already taken the language off REQUEST_URI.
        $lang         = in_array($data['page_lang'] ?? '', I18n::getSupportedLocales(), true) ? $data['page_lang'] : I18n::getLocale();
        $siteUrl      = Site::url($baseUrl);
        $requestPath  = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        $basePath     = rtrim((string) parse_url($baseUrl, PHP_URL_PATH), '/');
        $requestPath  = $basePath !== '' && str_starts_with($requestPath . '/', $basePath . '/') ? substr($requestPath, strlen($basePath)) : $requestPath;
        $canonicalUrl = I18n::pathIn($lang, $siteUrl, $requestPath);
        $alternates   = [];
        foreach (count(I18n::getSupportedLocales()) > 1 ? I18n::getSupportedLocales() : [] as $locale) {
            $alternates[$locale] = I18n::pathIn($locale, $siteUrl, $requestPath);
        }

        // Inject RSS feed autodiscovery link when Blog module is active
        $feedUrl = '';
        if (\App\CMS\ModuleLoader::isEnabled('blog')) {
            try {
                $bpRow = (new \Core\Model('settings'))
                    ->select('value')
                    ->where('key', 'blog_base_path')
                    ->where('grp', 'blog')
                    ->get(1);
                $rawBase  = trim($bpRow['value'] ?? 'blog', '/');
                $blogBase = $rawBase === '' ? '' : '/' . $rawBase;
                $feedUrl  = rtrim($baseUrl, '/') . $blogBase . '/feed.rss';
            } catch (\Throwable) {}
        }

        $layoutFile = ROOT . 'App' . DS . 'Themes' . DS . $theme . DS . 'layout.php';
        if (!file_exists($layoutFile)) {
            // Graceful degradation: output content without layout
            echo $content;
            return;
        }

        // Make everything available to the layout template
        ob_start();
        extract(compact(
            'content', 'pageTitle', 'pageDesc', 'pageImage', 'canonicalUrl', 'alternates', 'lang',
            'baseUrl', 'themeUrl', 'siteName', 'siteDesc',
            'site', 'data', 'feedUrl', 'currentModule'
        ));
        include $layoutFile;
        $finalHtml = ob_get_clean();
        echo (new \Core\Utilities\Text\HTML())->minify($finalHtml);

        // Track page view (silent - analytics must never break a page)
        if (\App\CMS\ModuleLoader::isEnabled('analytics')) {
            $urlPath  = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
            $refHost  = \App\Modules\Analytics\Tracker::referrerHost();
            \App\Modules\Analytics\Tracker::record($urlPath, $pageTitle, $refHost);
        }
    }

    /**
     * What enabled modules put into a place of the layout. They declare it in module.json:
     *
     *   "layout": { "announcement": "Banner::html", "header_actions": "Cart::button" }
     *
     * A handler receives the base URL and returns safe HTML, or '' for nothing. One that fails is left out.
     */
    public static function slot(string $name, string $baseUrl): string
    {
        $html = '';
        foreach (ModuleLoader::manifests() as $slug => $manifest) {
            if (!isset($manifest['layout'][$name])) {
                continue;
            }
            try {
                $html .= ModuleLoader::handler($slug, $manifest['layout'][$name])($baseUrl);
            } catch (\Throwable $e) {
                error_log("Layout slot {$name} of {$slug} failed: " . $e->getMessage());
            }
        }

        return $html;
    }

    /** Return the active theme slug (cached in static property). */
    public static function activeTheme(): string
    {
        if (self::$resolvedTheme !== '') {
            return self::$resolvedTheme;
        }
        try {
            $row = (new \Core\Model('settings'))
                ->select('value')
                ->where('key', 'active_theme')
                ->get(1);
            self::$resolvedTheme = ($row && !empty($row['value'])) ? $row['value'] : 'default';
        } catch (\Throwable) {
            self::$resolvedTheme = 'default';
        }
        return self::$resolvedTheme;
    }

    /**
     * Scan App/Themes/ for directories containing a valid theme.json.
     * Returns array of theme manifests with an extra 'active' boolean.
     */
    public static function discover(): array
    {
        $themesDir   = ROOT . 'App' . DS . 'Themes' . DS;
        $activeTheme = self::activeTheme();
        $themes      = [];

        if (!is_dir($themesDir)) {
            return $themes;
        }

        foreach (glob($themesDir . '*', GLOB_ONLYDIR) ?: [] as $dir) {
            $jsonFile = $dir . DS . 'theme.json';
            if (!file_exists($jsonFile)) {
                continue;
            }

            $manifest = json_decode((string) file_get_contents($jsonFile), true);
            if (!is_array($manifest) || empty($manifest['slug'])) {
                continue;
            }

            $manifest['active'] = ($manifest['slug'] === $activeTheme);
            $themes[] = $manifest;
        }

        return $themes;
    }

    /** Return the public URL for a theme asset (e.g. 'css/theme.css'). */
    public static function assetUrl(string $path, string $baseUrl = '', string $theme = ''): string
    {
        $theme   = $theme   ?: self::activeTheme();
        $baseUrl = $baseUrl ?: '';
        return $baseUrl . '/themes/' . $theme . '/' . ltrim($path, '/');
    }

    /**
     * Manually deploy a theme's assets from App/Themes/{name}/ to Public/themes/{name}/.
     * Called automatically on first render and after an update; can also be triggered from an admin action.
     */
    public static function deploy(string $theme = ''): bool
    {
        $theme  = $theme ?: self::activeTheme();
        $srcDir = ROOT . 'App' . DS . 'Themes' . DS . $theme . DS;
        $dstDir = ROOT . 'Public' . DS . 'themes' . DS . $theme . DS;

        if (!is_dir($srcDir)) {
            return false;
        }

        return self::copyAssets($srcDir, $dstDir);
    }

    /**
     * A part of a page without the layout, such as a card that several views show. A theme can replace it like any view.
     *
     * @param string $view Such as 'modules/shop/front/_card'
     */
    public static function partial(string $view, array $data = []): string
    {
        return self::renderView($view, $data, self::activeTheme());
    }

    // -- Internal helpers -------------------------------------------------------

    private static function renderView(string $view, array $data, string $theme): string
    {
        $name   = str_replace(['/', '\\'], DS, $view) . '.php';
        $__file = ROOT . 'App' . DS . 'Themes' . DS . $theme . DS . 'views' . DS . $name;
        if (!is_file($__file)) {
            $__file = ROOT . 'App' . DS . 'Views' . DS . $name;
        }
        if (!is_file($__file)) {
            return '';
        }
        unset($view, $theme, $name); // the view gets $data only
        extract($data, EXTR_SKIP);
        ob_start();
        include $__file;
        return (string) ob_get_clean();
    }

    private static function deployIfNeeded(string $theme): void
    {
        $src = ROOT . 'App' . DS . 'Themes' . DS . $theme . DS;
        $dst = ROOT . 'Public' . DS . 'themes' . DS . $theme . DS;
        foreach (array_merge(glob($src . 'css' . DS . '*') ?: [], glob($src . 'js' . DS . '*') ?: []) as $file) {
            if ((int) @filemtime($dst . substr($file, strlen($src))) < filemtime($file)) { // missing, or older than the source
                self::deploy($theme);

                return;
            }
        }
    }

    private static function copyAssets(string $src, string $dst): bool
    {
        $ok = true;
        foreach (['css', 'js', 'fonts', 'images'] as $sub) {
            $srcSub = $src . $sub . DS;
            if (!is_dir($srcSub)) {
                continue;
            }
            $dstSub = $dst . $sub . DS;
            if (!is_dir($dstSub) && !mkdir($dstSub, 0755, true)) {
                $ok = false;
                continue;
            }
            foreach (glob($srcSub . '*') ?: [] as $f) {
                if (is_file($f) && !copy($f, $dstSub . basename($f))) {
                    $ok = false;
                }
            }
        }
        return $ok;
    }

    private static function siteSettings(): array
    {
        try {
            $rows = (new \Core\Model('settings'))->whereIn(['grp' => ['general', 'analytics']])->get() ?: [];
            $s    = [];
            foreach ($rows as $r) {
                $s[$r['key']] = $r['value'];
            }
            return $s;
        } catch (\Throwable) {
            return [];
        }
    }
}
