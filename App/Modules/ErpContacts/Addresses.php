<?php

declare(strict_types=1);

namespace App\Modules\ErpContacts;

use App\Modules\ErpCore\Tx;
use Core\Database\Connection;
use Core\Model;

/** Addresses of a contact. If there are any, one of them is for invoices and one for deliveries. */
final class Addresses
{
    /** Text columns with their maximum length */
    public const TEXTS = ['label' => 60, 'address' => 1000, 'city' => 100, 'postal_code' => 20, 'country' => 2];

    public const DEFAULTS = ['is_billing' => 'Invoices', 'is_shipping' => 'Deliveries'];

    /** @throws \DomainException The message is meant for the user */
    public static function save(Connection $db, string $contactId, ?string $id, array $data): void
    {
        Tx::require($db);
        Contacts::lock($db, $contactId);
        $data['country'] = strtoupper($data['country'] ?? '');
        if (trim($data['address'] ?? '') === '') {
            throw new \DomainException('The address is required.');
        }
        if ($data['country'] !== '' && preg_match('/^[A-Z]{2}$/D', $data['country']) !== 1) {
            throw new \DomainException('The country is a two-letter code, such as ID.');
        }

        foreach (array_keys(self::DEFAULTS) as $flag) {
            if (!empty($data[$flag])) {
                Model::on($db, 'erp_contact_addresses')->where('contact_id', $contactId)->where($flag, 1)->update([$flag => 0]);
            }
        }
        if ($id === null) {
            Model::on($db, 'erp_contact_addresses')->save($data + ['contact_id' => $contactId]);
        } elseif (Model::on($db, 'erp_contact_addresses')->where('id', $id)->where('contact_id', $contactId)->update($data) !== 1) {
            throw new \DomainException('This address no longer exists.');
        }
        self::keepDefaults($db, $contactId);
    }

    public static function delete(Connection $db, string $contactId, string $id): void
    {
        Tx::require($db);
        Contacts::lock($db, $contactId);
        Model::on($db, 'erp_contact_addresses')->where('id', $id)->where('contact_id', $contactId)->delete();
        self::keepDefaults($db, $contactId);
    }

    /** Give a default nobody has to the oldest address. */
    private static function keepDefaults(Connection $db, string $contactId): void
    {
        $addresses = Model::on($db, 'erp_contact_addresses')->where('contact_id', $contactId)->orderBy('created_at', 'ASC')->get() ?: [];
        foreach (array_keys(self::DEFAULTS) as $flag) {
            if ($addresses !== [] && array_filter(array_column($addresses, $flag)) === []) {
                Model::on($db, 'erp_contact_addresses')->where('id', $addresses[0]['id'])->update([$flag => 1]);
            }
        }
    }
}
