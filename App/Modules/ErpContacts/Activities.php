<?php

declare(strict_types=1);

namespace App\Modules\ErpContacts;

use App\CMS\Auth;
use App\Modules\ErpCore\Period;
use Core\Database\Connection;
use Core\Model;

/** Notes, calls and tasks about a contact. One with a due date stays open until it is done. */
final class Activities
{
    public const TYPES = ['note' => 'Note', 'call' => 'Call', 'email' => 'Email', 'meeting' => 'Meeting', 'task' => 'Task'];

    /**
     * @param  array{type: string, subject: string, details: string, due_on: ?string, assigned_to: ?string} $data
     * @throws \DomainException The message is meant for the user
     */
    public static function save(Connection $db, string $contactId, ?string $id, array $data): void
    {
        Contacts::lock($db, $contactId);
        if (!isset(self::TYPES[$data['type']])) {
            throw new \DomainException('Choose the kind of activity.');
        }
        if ($data['subject'] === '') {
            throw new \DomainException('The subject is required.');
        }
        if ($data['due_on'] !== null) {
            Period::checkDate($data['due_on']);
        }
        if ($data['assigned_to'] !== null && !in_array($data['assigned_to'], array_column(self::people(), 'id'), true)) {
            throw new \DomainException('Choose an active user.');
        }

        if ($id === null) {
            Model::on($db, 'erp_contact_activities')->save($data + ['contact_id' => $contactId]);
        } elseif (Model::on($db, 'erp_contact_activities')->where('id', $id)->where('contact_id', $contactId)->update($data) !== 1) {
            throw new \DomainException('This activity no longer exists.');
        }
    }

    /** Mark as done, or open again. */
    public static function setDone(Connection $db, string $contactId, string $id, bool $done): void
    {
        $changed = Model::on($db, 'erp_contact_activities')->where('id', $id)->where('contact_id', $contactId)
            ->update(['done_at' => $done ? date('Y-m-d H:i:s') : null]);
        if ($changed !== 1) {
            throw new \DomainException('This activity no longer exists.');
        }
    }

    /** Activities with a due date that are not done, soonest first. */
    public static function open(?string $userId = null): Model
    {
        $query = (new Model('erp_contact_activities'))
            ->select('erp_contact_activities.*, erp_contacts.name AS contact_name, users.name AS assigned_name')
            ->join('erp_contacts', 'erp_contacts.id = erp_contact_activities.contact_id', 'INNER')
            ->join('users', 'users.id = erp_contact_activities.assigned_to', 'LEFT')
            ->whereNull('erp_contacts.deleted_at')->whereNull('erp_contact_activities.done_at')
            ->whereNotNull('erp_contact_activities.due_on');

        return $userId === null ? $query : $query->where('erp_contact_activities.assigned_to', $userId);
    }

    /** Who an activity can be given to. @return list<array{id: string, name: string}> */
    public static function people(): array
    {
        return (new Model('users'))->select('id, name')->where('status', 'active')->whereNull('deleted_at')->orderBy('name', 'ASC')->get() ?: [];
    }

    /** Figures for the ERP overview. */
    public static function cards(): array
    {
        if (!Auth::can('erp.contacts.view')) {
            return [];
        }

        return [
            ['label' => 'Leads', 'value' => (string) (int) Contacts::query('lead')->totalRows(), 'url' => '/admin/erp/contacts?role=lead'],
            [
                'label' => 'Your activities due',
                'value' => (string) (int) self::open(Auth::id())->where('erp_contact_activities.due_on', date('Y-m-d'), '<=')->totalRows(),
                'url'   => '/admin/erp/contacts/activities',
            ],
        ];
    }
}
