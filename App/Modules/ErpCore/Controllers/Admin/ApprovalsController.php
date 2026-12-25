<?php

declare(strict_types=1);

namespace App\Modules\ErpCore\Controllers\Admin;

use App\CMS\Auth;
use App\Modules\ErpCore\Approvals;
use App\Modules\ErpCore\Money;
use Core\Database\Connection;

class ApprovalsController extends ErpController
{
    public function index(): void
    {
        $this->requirePermission('erp.view');
        $rules = array_column($this->db('erp_approval_rules')->get() ?: [], null, 'type');

        $this->adminRender('modules/erp-core/admin/approvals', [
            'approvals' => Approvals::pending([Auth::class, 'can']),
            'types'     => Approvals::types(),
            'rules'     => $rules,
        ], 'Approvals', 'erp-core.approvals');
    }

    public function form(string $id): void
    {
        $this->requirePermission('erp.view');
        $approval = $this->find('erp_approvals', $id);
        $this->requirePermission(Approvals::types()[$approval['type']]['permission'] ?? 'erp.settings');
        $this->renderPartial('modules/erp-core/admin/_decide_form', [
            'approval' => $approval,
            'action'   => $this->baseUrl . "/admin/erp/approvals/{$id}/decide",
        ]);
    }

    public function decide(string $id): void
    {
        $this->act('erp.view', 'erp.approval.decide', function (Connection $db) use ($id): array {
            $approve = match ($this->text('decision')) {
                'approve' => true,
                'reject'  => false,
                default   => throw new \DomainException('Choose whether to approve or reject.'),
            };
            $approval = Approvals::decide($db, $id, $approve, $this->text('note', 1000), Auth::id(), [Auth::class, 'can']);

            return [
                'message' => "\"{$approval['title']}\" " . ($approve ? 'approved.' : 'rejected.'),
                'id' => $id, 'details' => ['title' => $approval['title'], 'approved' => $approve], 'after' => $approval['after'],
            ];
        });
    }

    public function ruleForm(string $type): void
    {
        $this->requirePermission('erp.settings');
        $declared = Approvals::types()[$type] ?? null;
        if ($declared === null) {
            $this->json(['success' => false, 'message' => 'Unknown document type.'], 404);
        }
        $this->renderPartial('modules/erp-core/admin/_rule_form', [
            'label'  => $declared['label'],
            'always' => !empty($declared['always']),
            'rule'   => $this->db('erp_approval_rules')->where('type', $type)->get(1) ?: null,
            'action' => $this->baseUrl . "/admin/erp/approvals/rules/{$type}",
        ]);
    }

    public function saveRule(string $type): void
    {
        $this->act('erp.settings', 'erp.approval.rule', function (Connection $db) use ($type): array {
            $minimum = !empty(Approvals::types()[$type]['always']) ? '0' : ($this->text('required') === '1' ? Money::parse($this->text('min_amount') ?: '0') : null);
            Approvals::setRule($db, $type, $minimum, $this->text('allow_self') === '1');

            return ['message' => 'Approval rule saved.', 'details' => ['type' => $type, 'min_amount' => $minimum]];
        });
    }
}
