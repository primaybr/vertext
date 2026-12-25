<?php

declare(strict_types=1);

namespace App\Modules\ErpContacts\Controllers\Admin;

use App\Modules\ErpContacts\Addresses;
use App\Modules\ErpCore\Controllers\Admin\ErpController;
use Core\Database\Connection;

class AddressesController extends ErpController
{
    protected string $module = 'erp-contacts';

    public function form(string $contactId, string $id = ''): void
    {
        $this->requirePermission('erp.contacts.manage');
        $contact = $this->find('erp_contacts', $contactId);
        $this->renderPartial('modules/erp-contacts/admin/_address_form', [
            'address' => $id === '' ? ['country' => $contact['country']] : $this->find('erp_contact_addresses', $id),
            'action'  => $this->baseUrl . "/admin/erp/contacts/{$contactId}/addresses/" . ($id === '' ? 'store' : "{$id}/update"),
        ]);
    }

    public function store(string $contactId, string $id = ''): void
    {
        $this->act('erp.contacts.manage', 'erp.contact.address', function (Connection $db) use ($contactId, $id): array {
            $data = [];
            foreach (Addresses::TEXTS as $column => $max) {
                $data[$column] = $this->text($column, $max);
            }
            foreach (array_keys(Addresses::DEFAULTS) as $flag) {
                $data[$flag] = $this->text($flag) === '1' ? 1 : 0;
            }
            Addresses::save($db, $contactId, $id === '' ? null : $id, $data);

            return ['message' => 'Address saved.', 'id' => $contactId];
        });
    }

    public function delete(string $contactId, string $id): void
    {
        $this->act('erp.contacts.manage', 'erp.contact.address_delete', static function (Connection $db) use ($contactId, $id): array {
            Addresses::delete($db, $contactId, $id);

            return ['message' => 'Address deleted.', 'id' => $contactId];
        });
    }
}
