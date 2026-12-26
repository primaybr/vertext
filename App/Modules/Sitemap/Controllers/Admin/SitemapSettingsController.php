<?php

declare(strict_types=1);

namespace App\Modules\Sitemap\Controllers\Admin;

use App\Controllers\Admin\BaseController;
use App\CMS\Auth;
use App\Modules\Sitemap\Urls;

/**
 * Sitemap / robots.txt settings.
 *
 * GET  /admin/sitemap/settings
 * POST /admin/sitemap/settings/save
 */
class SitemapSettingsController extends BaseController
{
    protected string $module = 'sitemap';

    private const SETTINGS_GROUP = 'sitemap';

    public function __construct()
    {
        parent::__construct();
    }

    public function index(): void
    {
        $this->requirePermission('sitemap.settings');

        $this->adminRender('modules/sitemap/admin/settings/index', [
            'settings' => Urls::settings(),
            'sources'  => Urls::sources(),
        ], 'Sitemap Settings', 'sitemap');
    }

    public function save(): void
    {
        $this->requirePermission('sitemap.settings');
        $this->validateCsrf();

        // Only what the screen shows; a disabled module keeps its setting
        foreach (array_keys(Urls::sources()) as $slug) {
            $key = Urls::settingKey($slug);
            $this->upsertSetting($key, $this->input->post($key, false) ? '1' : '0', 'bool');
        }

        $extra = trim($this->input->post('robots_extra_disallow', false) ?? '');
        $this->upsertSetting('robots_extra_disallow', $extra, 'text');

        Auth::audit('sitemap.settings.save', 'settings');
        $this->json(['success' => true, 'message' => 'Sitemap settings saved.']);
    }

    private function upsertSetting(string $key, string $value, string $type): void
    {
        $existing = $this->db('settings')
            ->select('id')
            ->where('key', $key)
            ->where('grp', self::SETTINGS_GROUP)
            ->get(1);

        if ($existing) {
            $this->db('settings')
                ->where('key', $key)
                ->where('grp', self::SETTINGS_GROUP)
                ->update(['value' => $value]);
        } else {
            $this->db('settings')->save([
                'key'   => $key,
                'value' => $value,
                'grp'   => self::SETTINGS_GROUP,
                'type'  => $type,
                'label' => ucwords(str_replace('_', ' ', $key)),
            ]);
        }
    }

    private function validateCsrf(): void
    {
        $token = $this->input->post('csrf_token') ?? '';
        if (!$this->csrf->validateToken($token)) {
            $this->json(['success' => false, 'message' => 'Security token invalid.'], 403);
        }
    }
}
