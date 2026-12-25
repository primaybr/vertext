<?php

declare(strict_types=1);

namespace App\Modules\ErpHr\Controllers\Admin;

use App\CMS\Auth;
use App\Modules\ErpCore\Money;
use App\Modules\ErpHr\Contracts;
use Core\Database\Connection;

class ContractsController extends HrController
{
    public function form(string $employeeId, string $id = ''): void
    {
        $this->requirePermission('erp.hr.manage');
        $employee = $this->find('erp_employees', $employeeId);
        $contract = $id === '' ? [] : $this->find('erp_contracts', $id);
        $fields   = [
            'type'      => ['label' => 'Type', 'type' => 'select', 'value' => $contract['type'] ?? 'permanent', 'options' => Contracts::TYPES, 'col' => 'col-md-4'],
            'starts_on' => ['label' => 'Starts on', 'type' => 'date', 'value' => $contract['starts_on'] ?? max($employee['joined_on'], date('Y-m-d')), 'col' => 'col-md-4', 'attrs' => ['required' => true, 'min' => $employee['joined_on']]],
            'ends_on'   => ['label' => 'Ends on', 'type' => 'date', 'value' => $contract['ends_on'] ?? '', 'col' => 'col-md-4', 'help' => 'Leave empty if it has no end.'],
        ];
        if (Auth::can('erp.hr.salary')) {
            $fields += [
                'salary'     => ['label' => 'Salary before deductions', 'value' => isset($contract['salary']) ? Money::plain($contract['salary']) : '', 'col' => 'col-md-6', 'attrs' => ['inputmode' => 'decimal', 'autocomplete' => 'off']],
                'salary_per' => ['label' => 'Paid', 'type' => 'select', 'value' => $contract['salary_per'] ?? 'month', 'options' => Contracts::PER, 'col' => 'col-md-6'],
            ];
        }
        $this->ask("/admin/erp/hr/employees/{$employeeId}/contracts/" . ($id === '' ? 'store' : "{$id}/update"),
            $fields + ['note' => ['label' => 'Note', 'type' => 'textarea', 'value' => $contract['note'] ?? '', 'attrs' => ['maxlength' => 500]]], 'Save',
            $id === '' ? 'A new contract ends the current one on the day before. Add one for every new salary or term, so the history stays.' : '');
    }

    public function store(string $employeeId, string $id = ''): void
    {
        $this->act('erp.hr.manage', $id === '' ? 'erp.contract.create' : 'erp.contract.update', function (Connection $db) use ($employeeId, $id): array {
            $data = ['type' => $this->text('type'), 'starts_on' => $this->text('starts_on'), 'ends_on' => $this->text('ends_on') ?: null, 'note' => $this->text('note', 500)];
            if (Auth::can('erp.hr.salary')) {
                $salary = $this->text('salary');
                $data  += ['salary' => $salary === '' ? null : Money::parse($salary), 'salary_per' => $this->text('salary_per')];
            }
            $ended = Contracts::save($db, $employeeId, $id ?: null, $data);

            return ['message' => 'Contract saved.' . ($ended ? ' The one before it now ends the day before.' : ''), 'id' => $employeeId, 'details' => ['type' => $data['type'], 'starts_on' => $data['starts_on']]];
        });
    }

    public function delete(string $employeeId, string $id): void
    {
        $this->act('erp.hr.manage', 'erp.contract.delete', static function (Connection $db) use ($employeeId, $id): array {
            Contracts::delete($db, $employeeId, $id);

            return ['message' => 'Contract deleted.', 'id' => $employeeId];
        });
    }
}
