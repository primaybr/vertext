<?php

declare(strict_types=1);

namespace App\Modules\ThemeCustomizer;

use App\CMS\ModuleLoader;

class ThemeCustomizerHelper
{
    private static ?array $settings = null;

    /** Pending, unsaved settings for the live-preview iframe (see preview()
     *  action) - picked up automatically by getCss() so theme layout.php
     *  files don't need to know about preview mode at all. */
    private static array $previewOverrides = [];

    public static function setPreviewOverrides(array $overrides): void
    {
        self::$previewOverrides = $overrides;
    }

    private static function load(): array
    {
        if (self::$settings !== null) {
            return self::$settings;
        }
        try {
            $rows = (new \Core\Model('settings'))
                ->select('key, value')
                ->where('grp', 'theme-customizer')
                ->get() ?: [];
            self::$settings = array_column($rows, 'value', 'key');
        } catch (\Exception) {
            self::$settings = [];
        }
        return self::$settings;
    }

    public static function getLogoUrl(): string
    {
        if (!ModuleLoader::isEnabled('theme-customizer')) {
            return '';
        }
        $s = self::load();
        return trim($s['logo_url'] ?? '');
    }

    private const RADIUS_SCALES = [
        'sharp'   => ['sm' => '0px',    'md' => '0px'],
        'subtle'  => null, // theme's own defaults - no override emitted
        'rounded' => ['sm' => '0.625rem', 'md' => '0.875rem'],
    ];

    /** About the lightest surface of the bundled themes in dark mode */
    private const DARK_PAGE = '#1D2133';

    /** Directory (relative to Public/) where generated CSS files are written. */
    private const GENERATED_REL = 'assets/generated/';

    /**
     * Builds the raw CSS text (no wrapping tags) for the current settings, merged
     * with any active preview overrides.
     */
    private static function buildCss(): string
    {
        $s = array_merge(self::load(), self::$previewOverrides);

        $primary     = self::sanitizeColor($s['primary_color'] ?? ''); // empty: the theme's own
        $fontSans    = self::sanitizeFont($s['font_family'] ?? '');
        $cornerStyle = self::sanitizeCornerStyle($s['corner_style'] ?? '');
        $customCss   = $s['custom_css'] ?? '';

        $vars = $dark = '';
        $body = '';
        if ($primary !== '') {
            $hover  = self::darkenHex($primary, 15);
            $light  = self::hexWithAlpha($primary, 0.1);
            $rgb    = self::hexToRgbList($primary);
            $vars  .= "--ps-primary:{$primary};";
            $vars  .= "--ps-primary-hover:{$hover};";
            $vars  .= "--ps-primary-light:{$light};";
            $vars  .= "--ps-primary-rgb:{$rgb};";
            // Front-end themes (App/Themes/*) read --clr-* tokens, not --ps-* -
            // bridge them here so the accent picker actually affects the public site.
            // Like the themes themselves, --clr-accent-fill (behind white text) is the same in
            // both modes, while --clr-accent (text, lines) gets lighter on a dark page if needed.
            $vars  .= "--clr-accent:{$primary};";
            $vars  .= "--clr-accent-fill:{$primary};";
            $vars  .= "--clr-accent-rgb:{$rgb};";
            $vars  .= "--clr-link:{$primary};";
            $onDark = self::onDark($primary);
            if ($onDark !== $primary) {
                $dark = "--clr-accent:{$onDark};--clr-accent-rgb:" . self::hexToRgbList($onDark) . ";--clr-link:{$onDark};";
            }
        }
        if ($fontSans !== '') {
            $vars .= "--ps-font-sans:{$fontSans};";
            // Front themes hardcode font-family on body rather than a variable.
            $body .= "body{font-family:{$fontSans};}";
        }
        $radiusScale = self::RADIUS_SCALES[$cornerStyle] ?? null;
        if ($radiusScale !== null) {
            $vars .= "--radius-sm:{$radiusScale['sm']};--radius-md:{$radiusScale['md']};";
        }

        // Twice :root, because the dark colours of a theme for "follow the system" are as specific as that
        $out = ($vars !== '' ? ":root:root{{$vars}}" : '') . $body;
        if ($dark !== '') {
            $out .= ":root:root[data-theme=dark]{{$dark}}@media (prefers-color-scheme:dark){:root:root:not([data-theme=light]){{$dark}}}";
        }
        if (trim($customCss) !== '') {
            $out .= $customCss;
        }
        return $out;
    }

    /**
     * Returns the <link>-able URL for the current theme CSS.
     *
     * Writes to a real file rather than echoing an inline <style> block, because
     * the site's CSP sends `style-src 'self'` with no `unsafe-inline` - an inline
     * <style> tag is silently ignored by the browser under that policy (this was a
     * real bug: color/font/corner-style/custom-CSS settings looked like they saved
     * but never visibly applied, on both the live site and the customizer preview).
     * A same-origin external stylesheet is allowed under `style-src 'self'` with no
     * CSP changes needed.
     *
     * While a live-preview override is active (setPreviewOverrides() was called
     * earlier in this request), it is the address of a stylesheet made for just these
     * settings, so editing the customizer never touches what real visitors see, nor the
     * preview of someone else.
     */
    public static function cssUrl(string $baseUrl): string
    {
        if (!ModuleLoader::isEnabled('theme-customizer')) {
            return '';
        }
        if (self::$previewOverrides !== []) {
            return rtrim($baseUrl, '/') . '/admin/theme-customizer/preview-css?' . http_build_query(self::$previewOverrides);
        }

        $dir = ROOT . 'Public' . DS . 'assets' . DS . 'generated' . DS;
        if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
            return ''; // Can't write - layout simply omits the <link>; base theme.css still applies.
        }

        $file = $dir . 'theme-custom.css';
        if (!is_file($file)) {
            self::regenerateCustomCssFile();
        }
        if (!is_file($file)) {
            return '';
        }
        return rtrim($baseUrl, '/') . '/' . self::GENERATED_REL . 'theme-custom.css?v=' . filemtime($file);
    }

    /** The saved settings with these instead, as a stylesheet. */
    public static function previewCss(array $overrides): string
    {
        self::$previewOverrides = $overrides;

        return self::buildCss();
    }

    /**
     * Let the customizer show this page in its frame. A page rendered with ThemeEngine has the headers of
     * Core\Middleware\SecurityHeadersMiddleware, which refuse any framing; the rest of them stays as strict as it is.
     */
    public static function allowPreviewFrame(): void
    {
        if (!headers_sent()) {
            header('X-Frame-Options: SAMEORIGIN');
            header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data: blob:; font-src 'self' data:; frame-ancestors 'self'");
        }
    }

    /** The next page writes the file again, from what is saved by then. */
    public static function forgetCustomCssFile(): void
    {
        @unlink(ROOT . 'Public' . DS . 'assets' . DS . 'generated' . DS . 'theme-custom.css');
    }

    /** Regenerates the live (saved-settings) CSS file. Call after Save. */
    public static function regenerateCustomCssFile(): void
    {
        $dir = ROOT . 'Public' . DS . 'assets' . DS . 'generated' . DS;
        if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
            return;
        }
        @file_put_contents($dir . 'theme-custom.css', self::buildCss(), LOCK_EX);
    }

    private static function sanitizeColor(string $val): string
    {
        $val = trim($val);
        if (preg_match('/^#[0-9A-Fa-f]{6}$/', $val)) {
            return strtoupper($val);
        }
        return '';
    }

    private static function sanitizeCornerStyle(string $val): string
    {
        $val = trim($val);
        return isset(self::RADIUS_SCALES[$val]) ? $val : 'subtle';
    }

    private static function sanitizeFont(string $val): string
    {
        $val = trim($val);
        if ($val === '' || $val === 'system') {
            return '';
        }
        // Strip any characters that could break out of a CSS string context
        return preg_replace('/[^a-zA-Z0-9\s,\'\-]/', '', $val);
    }

    /** This colour, or the nearest lighter one that can be read as text on a dark page. */
    public static function onDark(string $hex): string
    {
        [$r, $g, $b] = sscanf($hex, '#%2x%2x%2x');
        for ($white = 0; $white <= 100; $white += 5) {
            $mixed = vsprintf('#%02X%02X%02X', array_map(static fn(int $part): int => (int) round($part + (255 - $part) * $white / 100), [$r, $g, $b]));
            if (self::contrast($mixed, self::DARK_PAGE) >= 4.5) {
                return $mixed;
            }
        }

        return '#FFFFFF';
    }

    /** Contrast of two colours as WCAG defines it, from 1 to 21. */
    public static function contrast(string $one, string $other): float
    {
        $light = static function (string $hex): float {
            $parts = array_map(static fn(int $part): float => $part / 255 <= 0.04045 ? $part / 255 / 12.92 : (($part / 255 + 0.055) / 1.055) ** 2.4, sscanf($hex, '#%2x%2x%2x'));

            return 0.2126 * $parts[0] + 0.7152 * $parts[1] + 0.0722 * $parts[2];
        };
        $values = [$light($one), $light($other)];

        return (max($values) + 0.05) / (min($values) + 0.05);
    }

    private static function darkenHex(string $hex, int $amount): string
    {
        $hex = ltrim($hex, '#');
        $r   = max(0, hexdec(substr($hex, 0, 2)) - $amount);
        $g   = max(0, hexdec(substr($hex, 2, 2)) - $amount);
        $b   = max(0, hexdec(substr($hex, 4, 2)) - $amount);
        return sprintf('#%02X%02X%02X', $r, $g, $b);
    }

    private static function hexWithAlpha(string $hex, float $alpha): string
    {
        $hex = ltrim($hex, '#');
        $r   = hexdec(substr($hex, 0, 2));
        $g   = hexdec(substr($hex, 2, 2));
        $b   = hexdec(substr($hex, 4, 2));
        return "rgba({$r},{$g},{$b},{$alpha})";
    }

    private static function hexToRgbList(string $hex): string
    {
        $hex = ltrim($hex, '#');
        $r   = hexdec(substr($hex, 0, 2));
        $g   = hexdec(substr($hex, 2, 2));
        $b   = hexdec(substr($hex, 4, 2));
        return "{$r}, {$g}, {$b}";
    }
}
