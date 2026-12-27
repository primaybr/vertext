<?php

declare(strict_types=1);

namespace App\Modules\ThemeCustomizer\Controllers\Admin;

use App\Controllers\Admin\BaseController;
use App\CMS\Auth;
use App\CMS\PageCache;
use App\Modules\ThemeCustomizer\ThemeCustomizerHelper;
use App\Theme\ThemeEngine;

class ThemeCustomizerController extends BaseController
{
    protected string $module = 'theme-customizer';

    private const GRP = 'theme-customizer';

    public function __construct()
    {
        parent::__construct();
    }

    public function index(): void
    {
        $this->requirePermission('theme-customizer.manage');

        $rows     = $this->db('settings')->where('grp', self::GRP)->get() ?: [];
        $settings = array_column($rows, 'value', 'key');

        $this->adminRender('modules/theme-customizer/admin/theme-customizer/index', [
            'settings' => $settings,
            'themes'   => ThemeEngine::discover(),
        ], 'Theme Customizer', 'theme-customizer');
    }

    public function save(): void
    {
        $this->requirePermission('theme-customizer.manage');

        $token = $this->input->post('csrf_token') ?? '';
        if (!$this->csrf->validateToken($token)) {
            $this->flash('error', 'Security token invalid.');
            $this->redirect('/admin/theme-customizer');
            return;
        }

        // Read raw (unsanitized): each of these is validated/allowlisted immediately
        // below, or (custom_css) is CSS text rather than HTML - htmlspecialchars()'s
        // default sanitization was silently corrupting any value containing a quote
        // or ampersand (every font choice except "system" has a quote in its CSS
        // value; any logo URL with a query string has an ampersand; most real CSS has
        // both), which was never providing safety here, just breaking legitimate input.
        $primaryColor         = $this->input->post('theme_color') ? '' : trim($this->input->post('primary_color', false) ?? '');
        $fontFamily           = trim($this->input->post('font_family', false)   ?? 'system');
        $cornerStyle          = trim($this->input->post('corner_style', false)  ?? 'subtle');
        $logoUrl              = trim($this->input->post('logo_url', false)      ?? '');
        $customCss            = $this->input->post('custom_css', false) ?? '';
        $landingBlocksEnabled = $this->input->post('landing_blocks_enabled') ? '1' : '0';

        // Validate hex color; empty means the theme's own
        if (!preg_match('/^#[0-9A-Fa-f]{6}$/', $primaryColor)) {
            $primaryColor = '';
        }

        if (!in_array($cornerStyle, ['sharp', 'subtle', 'rounded'], true)) {
            $cornerStyle = 'subtle';
        }

        // Strip logo URL to relative paths or https only - also rejects protocol-relative
        // //host URLs, which the old inline regex here let through as if they were relative.
        $logoUrl = \App\CMS\HtmlSanitizer::isSafeUrl($logoUrl);

        $updates = [
            'primary_color'          => $primaryColor,
            'font_family'            => $fontFamily,
            'corner_style'           => $cornerStyle,
            'logo_url'               => $logoUrl,
            'custom_css'             => $customCss,
            'landing_blocks_enabled' => $landingBlocksEnabled,
        ];

        foreach ($updates as $key => $val) {
            $row = $this->db('settings')
                ->select('id')->where('key', $key)->where('grp', self::GRP)->get(1);
            if ($row) {
                $this->db('settings')->where('id', $row['id'])->save(['value' => $val], true);
            } else {
                $this->db('settings')->save(['key' => $key, 'value' => $val, 'grp' => self::GRP]);
            }
        }

        ThemeCustomizerHelper::regenerateCustomCssFile();
        PageCache::flushPages();
        PageCache::forgetFragment(null);

        Auth::audit('theme-customizer.save', 'settings', '');
        $this->flash('success', 'Theme settings saved.');
        $this->redirect('/admin/theme-customizer');
    }

    /**
     * GET /admin/theme-customizer/preview?primary_color=&font_family=&corner_style=
     * Renders the active theme with pending (unsaved) settings applied, for the
     * live-preview iframe. Nothing is persisted here.
     */
    public function preview(): void
    {
        $this->requirePermission('theme-customizer.manage');
        ThemeCustomizerHelper::allowPreviewFrame();
        ThemeCustomizerHelper::setPreviewOverrides($this->overrides());

        ThemeEngine::render('modules/theme-customizer/front/preview-demo', [
            'baseUrl'    => $this->baseUrl,
            'page_title' => 'Live Preview',
            'preview'    => true,
        ]);
    }

    /** GET /admin/theme-customizer/preview-css: the stylesheet of such a preview, so that several people can have one at the same time. */
    public function previewCss(): void
    {
        $this->requirePermission('theme-customizer.manage');
        header('Content-Type: text/css; charset=UTF-8');
        header('Cache-Control: no-store');
        echo ThemeCustomizerHelper::previewCss($this->overrides());
    }

    /** @return array<string, string> The settings in the address that can be used */
    private function overrides(): array
    {
        $overrides = [];

        $primaryColor = $this->input->get('primary_color', false);
        if (is_string($primaryColor) && preg_match('/^(#[0-9A-Fa-f]{6})?$/D', $primaryColor)) {
            $overrides['primary_color'] = $primaryColor;
        }

        // Raw (unsanitized): font values like "Georgia, 'Times New Roman', serif"
        // contain a quote that htmlspecialchars() would mangle into &apos;, corrupting
        // the CSS before it's even checked - there's no HTML context here to protect.
        $fontFamily = $this->input->get('font_family', false);
        if (is_string($fontFamily)) {
            $overrides['font_family'] = $fontFamily;
        }

        $cornerStyle = $this->input->get('corner_style', false);
        if (in_array($cornerStyle, ['sharp', 'subtle', 'rounded'], true)) {
            $overrides['corner_style'] = $cornerStyle;
        }

        return $overrides;
    }
}
