<?php

declare(strict_types=1);

namespace App\Modules\ErpHr\Controllers\Admin;

use App\CMS\Auth;
use App\Models\SettingModel;
use App\Modules\ErpCore\Period;
use App\Modules\ErpHr\Leaves;
use App\Modules\ErpHr\WorkDays;
use Core\Database\Connection;
use Core\Model;

/** Departments, working days, holidays and leave types. */
class SetupController extends HrController
{
    private const PERMISSION = 'erp.hr.settings';

    public function index(): void
    {
        $this->requirePermission(self::PERMISSION);
        $year = preg_match('/^20\d\d$/D', $this->query('year')) === 1 ? (int) $this->query('year') : (int) date('Y');
        $this->adminRender('modules/erp-hr/admin/setup', [
            'departments' => $this->db('erp_departments')->select('erp_departments.*, (SELECT COUNT(*) FROM erp_employees e WHERE e.department_id = erp_departments.id AND e.deleted_at IS NULL AND e.left_on IS NULL) AS people')
                ->whereNull('erp_departments.deleted_at')->orderBy('erp_departments.name', 'ASC')->get() ?: [],
            'types'       => $this->db('erp_leave_types')->whereNull('deleted_at')->orderBy('name', 'ASC')->get() ?: [],
            'holidays'    => $this->db('erp_holidays')->where('holiday_on', "{$year}-01-01", '>=')->where('holiday_on', "{$year}-12-31", '<=')->orderBy('holiday_on', 'ASC')->get() ?: [],
            'year'        => $year, 'workDays' => WorkDays::usual(),
        ], 'HR Setup', 'erp-hr.setup');
    }

    public function workDaysForm(): void
    {
        $this->requirePermission(self::PERMISSION);
        $this->ask('/admin/erp/hr/setup/work-days', ['work_days' => ['label' => 'Usual working days', 'type' => 'checks', 'value' => str_split(WorkDays::usual()), 'options' => WorkDays::NAMES,
            'help' => 'For everybody without working days of their own. Leave that was already entered keeps its number of days.']]);
    }

    public function saveWorkDays(): void
    {
        $this->act(self::PERMISSION, 'erp.hr.work_days', function (): array {
            $days = WorkDays::parse($this->input->post('work_days', false));
            if ($days === '') {
                throw new \DomainException('Tick at least one day.');
            }
            (new SettingModel())->setValue(WorkDays::SETTING, $days);

            return ['message' => 'Working days saved.', 'details' => ['days' => $days]];
        });
    }

    public function departmentForm(string $id = ''): void
    {
        $this->requirePermission(self::PERMISSION);
        $row = $id === '' ? [] : $this->find('erp_departments', $id);
        $this->ask($this->target('departments', $id), $this->codeAndName($row));
    }

    public function saveDepartment(string $id = ''): void
    {
        $this->store('erp_departments', 'erp.department', $id, fn(): array => $this->typedName());
    }

    public function deleteDepartment(string $id): void
    {
        $this->trash('erp_departments', 'erp.department', $id, static function (Connection $db) use ($id): void {
            $people = (int) Model::on($db, 'erp_employees')->where('department_id', $id)->whereNull('deleted_at')->whereNull('left_on')->totalRows();
            if ($people > 0) {
                throw new \DomainException("Give its employees another department first ({$people}).");
            }
        });
    }

    public function typeForm(string $id = ''): void
    {
        $this->requirePermission(self::PERMISSION);
        $row = $id === '' ? ['is_paid' => true, 'needs_approval' => true] : $this->find('erp_leave_types', $id);
        $this->ask($this->target('leave-types', $id), $this->codeAndName($row) + [
            'days_per_year'  => ['label' => 'Days per year', 'value' => isset($row['days_per_year']) ? Leaves::number($row['days_per_year']) : '', 'attrs' => ['maxlength' => 5], 'help' => 'Leave empty for no limit. Everybody gets the full number each year; correct it per employee where that is wrong.'],
            'is_paid'        => ['label' => 'Paid', 'type' => 'check', 'value' => $row['is_paid']],
            'needs_approval' => ['label' => 'Has to be approved', 'type' => 'check', 'value' => $row['needs_approval']],
        ]);
    }

    public function saveType(string $id = ''): void
    {
        $this->store('erp_leave_types', 'erp.leave_type', $id, function (): array {
            $days = str_replace(',', '.', $this->text('days_per_year', 5));
            if ($days !== '' && (preg_match('/^\d{1,3}(?:\.[05])?$/D', $days) !== 1 || (float) $days > 366)) {
                throw new \DomainException('Days per year are whole or half days, up to 366.');
            }

            return $this->typedName() + ['days_per_year' => $days === '' ? null : $days, 'is_paid' => $this->text('is_paid') === '1' ? 1 : 0, 'needs_approval' => $this->text('needs_approval') === '1' ? 1 : 0];
        });
    }

    public function deleteType(string $id): void
    {
        $this->trash('erp_leave_types', 'erp.leave_type', $id, static function (Connection $db) use ($id): void {
            if (Model::on($db, 'erp_leaves')->select('id')->where('type_id', $id)->where('status', 'pending')->get(1)) {
                throw new \DomainException('Leave of this type is waiting for approval. Decide on it first.');
            }
        });
    }

    public function holidayForm(string $id = ''): void
    {
        $this->requirePermission(self::PERMISSION);
        $row = $id === '' ? [] : $this->find('erp_holidays', $id);
        $this->ask($this->target('holidays', $id), [
            'name'       => ['label' => 'Name', 'value' => $row['name'] ?? '', 'col' => 'col-md-7', 'attrs' => ['maxlength' => 100, 'required' => true]],
            'holiday_on' => ['label' => 'Date', 'type' => 'date', 'value' => $row['holiday_on'] ?? '', 'col' => 'col-md-5', 'attrs' => ['required' => true]],
        ]);
    }

    public function saveHoliday(string $id = ''): void
    {
        $this->store('erp_holidays', 'erp.holiday', $id, function (Connection $db) use ($id): array {
            $data = ['name' => $this->text('name', 100), 'holiday_on' => $this->text('holiday_on')];
            Period::checkDate($data['holiday_on']);
            $same = Model::on($db, 'erp_holidays')->select('id, name')->where('holiday_on', $data['holiday_on'])->get(1);
            if ($same && $same['id'] !== $id) {
                throw new \DomainException("\"{$same['name']}\" is on this day already.");
            }

            return $data;
        });
    }

    public function deleteHoliday(string $id): void
    {
        $this->act(self::PERMISSION, 'erp.holiday.delete', static function (Connection $db) use ($id): array {
            Model::on($db, 'erp_holidays')->where('id', $id)->delete();

            return ['message' => 'Holiday deleted.', 'id' => $id];
        });
    }

    private function target(string $path, string $id): string
    {
        return "/admin/erp/hr/setup/{$path}/" . ($id === '' ? 'store' : "{$id}/update");
    }

    private function codeAndName(array $row): array
    {
        return [
            'code' => ['label' => 'Code', 'value' => $row['code'] ?? '', 'col' => 'col-md-4', 'attrs' => ['maxlength' => 20, 'required' => true]],
            'name' => ['label' => 'Name', 'value' => $row['name'] ?? '', 'col' => 'col-md-8', 'attrs' => ['maxlength' => 100, 'required' => true]],
        ];
    }

    private function typedName(): array
    {
        return ['code' => $this->code('code'), 'name' => $this->text('name', 100)];
    }

    /** @param callable(Connection): array $typed The checked columns */
    private function store(string $table, string $action, string $id, callable $typed): never
    {
        $this->act(self::PERMISSION, $action . ($id === '' ? '.create' : '.update'), static function (Connection $db) use ($table, $id, $typed): array {
            $data = $typed($db);
            if ($data['name'] === '') {
                throw new \DomainException('The name is required.');
            }
            if ($id === '') {
                $id = (string) Model::on($db, $table)->save($data);
            } elseif (Model::on($db, $table)->where('id', $id)->whereNull('deleted_at')->update($data) !== 1) {
                throw new \DomainException('This no longer exists.');
            }

            return ['message' => "\"{$data['name']}\" saved.", 'id' => $id, 'details' => $data];
        });
    }

    /** @param callable(Connection): void $check Throws when it is still needed */
    private function trash(string $table, string $action, string $id, callable $check): never
    {
        $this->act(self::PERMISSION, "{$action}.delete", static function (Connection $db) use ($table, $id, $check): array {
            $check($db);
            Model::on($db, $table)->where('id', $id)->whereNull('deleted_at')->update(['deleted_at' => date('Y-m-d H:i:s'), 'deleted_by' => Auth::id()]);

            return ['message' => 'Moved to the trash.', 'id' => $id];
        });
    }
}
