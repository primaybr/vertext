<?php

declare(strict_types=1);

namespace App\Modules\ErpContacts\Controllers\Admin;

use App\CMS\Auth;
use App\CMS\ModuleLoader;
use App\Models\SettingModel;
use App\Modules\ErpContacts\Contacts;
use App\Modules\ErpContacts\Import;
use App\Modules\ErpContacts\Leads;
use App\Modules\ErpCore\Company;
use App\Modules\ErpCore\Controllers\Admin\ErpController;
use App\Modules\ErpCore\Money;
use Core\Database\Connection;
use Core\Model;

class ContactsController extends ErpController
{
    protected string $module = 'erp-contacts';

    private const PER_PAGE    = 25;
    private const MAX_CSV     = 5 * 1024 * 1024;
    private const EXPORT_STEP = 500;

    public function index(): void
    {
        $this->requirePermission('erp.contacts.view');
        $role   = isset(Contacts::ROLES[$this->query('role')]) ? $this->query('role') : '';
        $search = $this->query('search');
        $total  = (int) Contacts::query($role, $search)->totalRows();
        $pages  = max(1, (int) ceil($total / self::PER_PAGE));
        $page   = min($pages, max(1, (int) $this->input->get('page')));

        $counts = ['' => (int) Contacts::query()->totalRows()];
        foreach (array_keys(Contacts::ROLES) as $key) {
            $counts[$key] = (int) Contacts::query($key)->totalRows();
        }

        $this->adminRender('modules/erp-contacts/admin/index', [
            'contacts' => Contacts::query($role, $search)->orderBy('name', 'ASC')->limitOffset(self::PER_PAGE, ($page - 1) * self::PER_PAGE)->get() ?: [],
            'roles'    => ['' => 'All'] + Contacts::ROLES,
            'counts'   => $counts, 'role' => $role, 'search' => $search, 'total' => $total, 'page' => $page, 'pages' => $pages,
        ], 'Contacts', 'erp-contacts.dashboard');
    }

    /** Choices for a select with data-ajax-url. "role" can be "customer" or "supplier". */
    public function search(): void
    {
        $this->requirePermission('erp.contacts.view');
        $search   = $this->query('q');
        $role     = isset(Contacts::ROLES[$this->query('role')]) ? $this->query('role') : '';
        $contacts = Contacts::query($role, $search)->select('id, code, name')->orderBy('name', 'ASC')->limitOffset(20)->get() ?: [];
        $options  = array_map(static fn(array $c): array => ['value' => $c['id'], 'label' => "{$c['name']} ({$c['code']})"], $contacts);
        $this->json($search === '' && $role === '' ? [['value' => '', 'label' => '- None -'], ...$options] : $options);
    }

    public function show(string $id): void
    {
        $this->requirePermission('erp.contacts.view');
        $contact = $this->db('erp_contacts')->where('id', $id)->whereNull('deleted_at')->get(1);
        if (!$contact) {
            $this->flash('error', 'This contact no longer exists.');
            $this->redirect($this->baseUrl . '/admin/erp/contacts');
        }

        $this->adminRender('modules/erp-contacts/admin/show', [
            'contact'    => $contact,
            'addresses'  => $this->db('erp_contact_addresses')->where('contact_id', $id)->orderBy('created_at', 'ASC')->get() ?: [],
            'activities' => $this->db('erp_contact_activities')
                ->select('erp_contact_activities.*, users.name AS assigned_name')
                ->join('users', 'users.id = erp_contact_activities.assigned_to', 'LEFT')
                ->where('erp_contact_activities.contact_id', $id)
                ->orderBy('erp_contact_activities.created_at', 'DESC')->limitOffset(100)->get() ?: [],
        ], $contact['name'], 'erp-contacts.dashboard');
    }

    public function form(string $id = ''): void
    {
        $this->requirePermission('erp.contacts.manage');
        $role = isset(Contacts::ROLES[$this->query('role')]) ? $this->query('role') : 'customer';
        $this->renderPartial('modules/erp-contacts/admin/_form', [
            'contact' => $id !== '' ? $this->find('erp_contacts', $id) : [
                'country' => Company::current()['country'], "is_{$role}" => 1,
            ],
            'editing' => $id !== '',
            'action'  => $this->baseUrl . '/admin/erp/contacts/' . ($id === '' ? 'store' : "{$id}/update"),
        ]);
    }

    public function store(string $id = ''): void
    {
        $isNew = $id === '';
        $this->act('erp.contacts.manage', $isNew ? 'erp.contact.create' : 'erp.contact.update', function (Connection $db) use ($id, $isNew): array {
            $data = ['kind' => $this->text('kind'), 'payment_terms_days' => (int) $this->text('payment_terms_days')];
            foreach (Contacts::TEXTS as $column => $max) {
                $data[$column] = $this->text($column, $max);
            }
            foreach (array_keys(Contacts::ROLES) as $role) {
                $data["is_{$role}"] = $this->text("is_{$role}") === '1' ? 1 : 0;
            }
            $limit                = $this->text('credit_limit');
            $data['credit_limit'] = $limit === '' ? null : Money::parse($limit);

            $id   = Contacts::save($db, $isNew ? null : $id, $data);
            $twin = $isNew ? Contacts::twin($db, $id) : null;

            return [
                'message'  => "\"{$data['name']}\" saved." . ($twin ? " {$twin['code']} \"{$twin['name']}\" has the same email or tax number." : ''),
                'id' => $id, 'details' => ['name' => $data['name']], 'after' => static fn() => $isNew ? Contacts::announce($id) : null,
            ];
        });
    }

    /** Make a lead a customer or supplier. */
    public function convert(string $id): void
    {
        $this->act('erp.contacts.manage', 'erp.contact.convert', function (Connection $db) use ($id): array {
            $role = $this->text('role');
            if (!in_array($role, ['customer', 'supplier'], true)) {
                throw new \DomainException('Choose customer or supplier.');
            }
            if (!Contacts::lock($db, $id)['is_lead']) {
                throw new \DomainException('This contact is no longer a lead.');
            }
            Contacts::save($db, $id, ["is_{$role}" => 1]);

            return ['message' => "Now a {$role}.", 'id' => $id, 'details' => ['role' => $role]];
        });
    }

    public function delete(string $id): void
    {
        $this->act('erp.contacts.delete', 'erp.contact.delete', static function (Connection $db) use ($id): array {
            $contact = Contacts::lock($db, $id);
            Model::on($db, 'erp_contacts')->where('id', $id)->update(['deleted_at' => date('Y-m-d H:i:s'), 'deleted_by' => Auth::id()]);

            return ['message' => "\"{$contact['name']}\" moved to the trash.", 'id' => $id, 'details' => ['name' => $contact['name']]];
        });
    }

    public function importForm(): void
    {
        $this->requirePermission('erp.contacts.manage');
        $this->renderPartial('modules/erp-contacts/admin/_import_form', ['columns' => Import::COLUMNS, 'maxRows' => Import::MAX_ROWS]);
    }

    public function import(): void
    {
        $this->act('erp.contacts.manage', 'erp.contact.import', function (Connection $db): array {
            $file = $_FILES['csv'] ?? null;
            if (!is_array($file) || $file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
                throw new \DomainException('Choose a CSV file.');
            }
            if ($file['size'] > self::MAX_CSV) {
                throw new \DomainException('The file can have at most 5 MB.');
            }
            $result = Import::run($db, (string) file_get_contents($file['tmp_name']), $this->text('role'));

            return ['message' => "{$result['added']} imported, {$result['skipped']} already there.", 'details' => $result];
        });
    }

    public function export(): void
    {
        $this->requirePermission('erp.contacts.export');
        Auth::audit('erp.contact.export', $this->module);

        $this->csv('contacts-' . date('Ymd'), ['code', ...Import::COLUMNS], $this->exportRows());
    }

    private function exportRows(): \Generator
    {
        for ($offset = 0; ; $offset += self::EXPORT_STEP) {
            $contacts = $this->db('erp_contacts')
                ->select('erp_contacts.*, a.address, a.city, a.postal_code')
                ->join('erp_contact_addresses a', 'a.contact_id = erp_contacts.id AND a.is_billing', 'LEFT')
                ->whereNull('erp_contacts.deleted_at')->orderBy('erp_contacts.code', 'ASC')->limitOffset(self::EXPORT_STEP, $offset)->get() ?: [];
            foreach ($contacts as $contact) {
                $contact['roles']        = implode(' ', array_filter(array_keys(Contacts::ROLES), static fn(string $role): bool => (bool) $contact["is_{$role}"]));
                $contact['credit_limit'] = $contact['credit_limit'] === null ? '' : Money::plain($contact['credit_limit']);
                yield array_map(static fn(string $column): string => (string) $contact[$column], ['code', ...Import::COLUMNS]);
            }
            if (count($contacts) < self::EXPORT_STEP) {
                return;
            }
        }
    }

    public function sourcesForm(): void
    {
        $this->requirePermission('erp.settings');
        $this->renderPartial('modules/erp-contacts/admin/_sources_form', [
            'sources'    => Leads::sources(),
            'hasContact' => ModuleLoader::isEnabled('contact'),
            'forms'      => $this->forms(),
        ]);
    }

    public function saveSources(): void
    {
        $this->act('erp.settings', 'erp.contact.lead_sources', function (): array {
            $sources = [
                'contact' => $this->text('contact') === '1',
                'forms'   => array_values(array_intersect(array_column($this->forms(), 'id'), (array) $this->input->post('forms', false))),
            ];
            (new SettingModel())->setValue(Leads::SETTING, $sources);

            return ['message' => 'Lead sources saved.', 'details' => $sources];
        });
    }

    /** The site's forms, if it has the Forms module. @return list<array{id: string, name: string}> */
    private function forms(): array
    {
        return ModuleLoader::isEnabled('forms')
            ? ($this->db('form_definitions')->select('id, name')->whereNull('deleted_at')->orderBy('name', 'ASC')->get() ?: [])
            : [];
    }
}
