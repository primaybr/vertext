<?php

declare(strict_types=1);

namespace App\Modules\ErpContacts\Controllers\Admin;

use App\CMS\Auth;
use App\Modules\ErpContacts\Activities;
use App\Modules\ErpCore\Controllers\Admin\ErpController;
use Core\Database\Connection;
use Core\Model;

class ActivitiesController extends ErpController
{
    protected string $module = 'erp-contacts';

    private const PER_PAGE = 50;

    /** Open activities with a due date, the user's own or everybody's. */
    public function index(): void
    {
        $this->requirePermission('erp.contacts.view');
        $all    = $this->input->get('who') === 'all';
        $userId = $all ? null : Auth::id();
        $counts = ['mine' => (int) Activities::open(Auth::id())->totalRows(), 'all' => (int) Activities::open()->totalRows()];
        $pages  = max(1, (int) ceil($counts[$all ? 'all' : 'mine'] / self::PER_PAGE));
        $page   = min($pages, max(1, (int) $this->input->get('page')));

        $this->adminRender('modules/erp-contacts/admin/activities', [
            'activities' => Activities::open($userId)->orderBy('erp_contact_activities.due_on', 'ASC')->limitOffset(self::PER_PAGE, ($page - 1) * self::PER_PAGE)->get() ?: [],
            'who' => $all ? 'all' : 'mine', 'counts' => $counts, 'page' => $page, 'pages' => $pages, 'today' => date('Y-m-d'),
        ], 'Activities', 'erp-contacts.activities');
    }

    public function form(string $contactId, string $id = ''): void
    {
        $this->requirePermission('erp.contacts.manage');
        $this->find('erp_contacts', $contactId);
        $this->renderPartial('modules/erp-contacts/admin/_activity_form', [
            'activity' => $id === '' ? ['assigned_to' => Auth::id()] : $this->find('erp_contact_activities', $id),
            'people'   => Activities::people(),
            'action'   => $this->baseUrl . "/admin/erp/contacts/{$contactId}/activities/" . ($id === '' ? 'store' : "{$id}/update"),
        ]);
    }

    public function store(string $contactId, string $id = ''): void
    {
        $this->act('erp.contacts.manage', 'erp.contact.activity', function (Connection $db) use ($contactId, $id): array {
            Activities::save($db, $contactId, $id === '' ? null : $id, [
                'type' => $this->text('type'), 'subject' => $this->text('subject', 200), 'details' => $this->text('details', 20000),
                'due_on' => $this->text('due_on') ?: null, 'assigned_to' => $this->text('assigned_to') ?: null,
            ]);

            return ['message' => 'Activity saved.', 'id' => $contactId];
        });
    }

    public function done(string $contactId, string $id): void
    {
        $this->setDone($contactId, $id, true);
    }

    public function reopen(string $contactId, string $id): void
    {
        $this->setDone($contactId, $id, false);
    }

    public function delete(string $contactId, string $id): void
    {
        $this->act('erp.contacts.manage', 'erp.contact.activity_delete', static function (Connection $db) use ($contactId, $id): array {
            Model::on($db, 'erp_contact_activities')->where('id', $id)->where('contact_id', $contactId)->delete();

            return ['message' => 'Activity deleted.', 'id' => $contactId];
        });
    }

    private function setDone(string $contactId, string $id, bool $done): never
    {
        $this->act('erp.contacts.manage', $done ? 'erp.contact.activity_done' : 'erp.contact.activity_reopen', static function (Connection $db) use ($contactId, $id, $done): array {
            Activities::setDone($db, $contactId, $id, $done);

            return ['message' => $done ? 'Done.' : 'Open again.', 'id' => $contactId];
        });
    }
}
