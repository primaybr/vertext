<?php

declare(strict_types=1);

namespace App\Modules\ErpCore\Controllers\Admin;

use App\CMS\Auth;
use App\Modules\ErpCore\Period;
use Core\Database\Connection;

class PeriodsController extends ErpController
{
    public function index(): void
    {
        $this->requirePermission('erp.periods');
        $periods = $this->db('erp_periods')->orderBy('starts_on', 'ASC')->get() ?: [];
        $years   = [];
        foreach ($periods as $period) {
            $years[$period['fiscal_year']][] = $period;
        }

        $this->adminRender('modules/erp-core/admin/periods', [
            'years'    => array_reverse($years, true),
            'nextYear' => $years === [] ? (int) date('Y') : array_key_last($years) + 1,
            // The only two that can change: the first open one closes, the last closed one opens
            'closable'   => array_values(array_filter($periods, static fn(array $p): bool => $p['status'] === 'open'))[0]['id'] ?? null,
            'reopenable' => array_values(array_filter(array_reverse($periods), static fn(array $p): bool => $p['status'] === 'closed'))[0]['id'] ?? null,
        ], 'Accounting Periods', 'erp-core.periods');
    }

    public function addYear(): void
    {
        $this->act('erp.periods', 'erp.period.add_year', function (Connection $db): array {
            $year = (int) $this->text('year');
            Period::createYear($db, $year);

            return ['message' => "Fiscal year {$year} added.", 'details' => ['year' => $year]];
        });
    }

    public function close(string $id): void
    {
        $this->act('erp.periods', 'erp.period.close', static function (Connection $db) use ($id): array {
            $name = Period::close($db, $id, Auth::id());

            return ['message' => "{$name} is closed.", 'id' => $id, 'details' => ['period' => $name]];
        });
    }

    public function reopen(string $id): void
    {
        $this->act('erp.periods', 'erp.period.reopen', static function (Connection $db) use ($id): array {
            $name = Period::reopen($db, $id);

            return ['message' => "{$name} is open again.", 'id' => $id, 'details' => ['period' => $name]];
        });
    }
}
