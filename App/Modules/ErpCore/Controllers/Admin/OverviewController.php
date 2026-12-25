<?php

declare(strict_types=1);

namespace App\Modules\ErpCore\Controllers\Admin;

use App\CMS\Auth;
use App\CMS\ModuleLoader;
use App\Modules\ErpCore\Approvals;
use App\Modules\ErpCore\Company;
use App\Modules\ErpCore\Setup;

/** ERP start page and first setup. */
class OverviewController extends ErpController
{
    public function index(): void
    {
        $this->requirePermission('erp.view');
        $today = date('Y-m-d');

        $this->adminRender('modules/erp-core/admin/overview', [
            'company'   => Company::current(),
            'period'    => $this->db('erp_periods')->where('starts_on', $today, '<=')->where('ends_on', $today, '>=')->get(1) ?: null,
            'approvals' => Approvals::pending([Auth::class, 'can']),
            'cards'     => self::cards(),
        ], 'ERP Overview', 'erp-core.dashboard');
    }

    /**
     * Figures from the other ERP modules, declared in module.json as "erp_cards": "Contacts::cards".
     * The handler leaves out what the user may not see.
     *
     * @return list<array{label: string, value: string, url: string}>
     */
    private static function cards(): array
    {
        $cards = [];
        foreach (ModuleLoader::manifests() as $slug => $manifest) {
            if (!empty($manifest['erp_cards'])) {
                try {
                    array_push($cards, ...ModuleLoader::handler($slug, (string) $manifest['erp_cards'])());
                } catch (\Throwable $e) {
                    error_log("ERP overview figures of {$slug} failed: " . $e->getMessage());
                }
            }
        }

        return $cards;
    }

    public function setupForm(): void
    {
        $this->requirePermission('erp.settings');
        $this->renderPartial('modules/erp-core/admin/_setup_form', ['presets' => Setup::presets()]);
    }

    public function setup(): void
    {
        $this->act('erp.settings', 'erp.setup', function ($db): array {
            $preset = $this->text('preset');
            Setup::run($db, $preset, [
                'legal_name' => $this->text('legal_name', 200), 'tax_number' => $this->text('tax_number', 40),
                'fiscal_start_month' => (int) $this->text('fiscal_start_month'),
            ], (int) $this->text('fiscal_year'));

            return ['message' => 'Your company is set up.', 'details' => ['preset' => $preset], 'redirect' => '/admin/erp'];
        });
    }
}
