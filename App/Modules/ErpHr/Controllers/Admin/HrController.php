<?php

declare(strict_types=1);

namespace App\Modules\ErpHr\Controllers\Admin;

use App\Modules\ErpCore\Controllers\Admin\ErpController;
use App\Modules\ErpHr\Leaves;

/** What the HR screens share. */
abstract class HrController extends ErpController
{
    protected const UUID = '/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D';

    protected string $module = 'erp-hr';

    /** The posted id of another record, or null when nothing was chosen. */
    protected function pick(string $field): ?string
    {
        $id = $this->text($field, 36);
        if ($id !== '' && preg_match(self::UUID, $id) !== 1) {
            throw new \DomainException('Choose something from the list.');
        }

        return $id ?: null;
    }

    /** An id from the address, or ''. */
    protected function queryId(string $name): string
    {
        return preg_match(self::UUID, $this->query($name)) === 1 ? $this->query($name) : '';
    }

    /** Choices for a select. @return array<string, string> Name by id */
    protected function options(string $table, string $none = '', ?string $keep = null): array
    {
        $rows = $this->db($table)->select('id, name, deleted_at')->orderBy('name', 'ASC')->get() ?: [];
        $rows = array_filter($rows, static fn(array $row): bool => $row['deleted_at'] === null || $row['id'] === $keep);

        return ($none === '' ? [] : ['' => $none]) + array_column($rows, 'name', 'id');
    }

    /** What a request for leave asks for. */
    protected function leaveFields(): array
    {
        return [
            'type_id'   => ['label' => 'Type', 'type' => 'select', 'options' => $this->options('erp_leave_types')],
            'starts_on' => ['label' => 'First day', 'type' => 'date', 'value' => date('Y-m-d'), 'col' => 'col-md-6', 'attrs' => ['required' => true]],
            'ends_on'   => ['label' => 'Last day', 'type' => 'date', 'value' => date('Y-m-d'), 'col' => 'col-md-6', 'attrs' => ['required' => true], 'help' => 'Days off and holidays in between are not counted.'],
            'is_half'   => ['label' => 'Only half a day', 'type' => 'check'],
            'reason'    => ['label' => 'Reason', 'type' => 'textarea', 'attrs' => ['maxlength' => 500]],
        ];
    }

    protected function typedLeave(): array
    {
        return ['type_id' => $this->pick('type_id') ?? throw new \DomainException('Choose the type of leave.'), 'starts_on' => $this->text('starts_on'), 'ends_on' => $this->text('ends_on'),
            'is_half' => $this->text('is_half') === '1', 'reason' => $this->text('reason', 500)];
    }

    /** The answer after Leaves::request(). */
    protected function saved(array $leave): array
    {
        $days = Leaves::number($leave['days']) . ((float) $leave['days'] <= 1 ? ' day' : ' days');

        return ['message' => $leave['status'] === 'pending' ? "Asked for {$days}. It now waits for approval." : "{$days} of leave saved.", 'id' => $leave['id'], 'details' => ['days' => $leave['days']]];
    }
}
