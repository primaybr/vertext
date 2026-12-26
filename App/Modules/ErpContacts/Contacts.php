<?php

declare(strict_types=1);

namespace App\Modules\ErpContacts;

use App\CMS\Hooks;
use App\Modules\ErpCore\Company;
use App\Modules\ErpCore\Money;
use App\Modules\ErpCore\Sequence;
use App\Modules\ErpCore\Tx;
use Core\Database\Connection;
use Core\Model;

/**
 * Companies and people the business deals with.
 *
 * One contact can be both customer and supplier. A lead is somebody who is
 * neither yet; becoming one of them ends that.
 */
final class Contacts
{
    public const SEQUENCE = 'contact';
    public const ROLES    = ['customer' => 'Customers', 'supplier' => 'Suppliers', 'lead' => 'Leads'];

    /** Text columns with their maximum length */
    public const TEXTS = [
        'name' => 200, 'reference' => 60, 'contact_person' => 120, 'email' => 180, 'phone' => 50,
        'website' => 255, 'tax_number' => 40, 'country' => 2, 'notes' => 5000,
    ];

    private const NEW = [
        'kind' => 'company', 'is_customer' => 0, 'is_supplier' => 0, 'is_lead' => 0,
        'payment_terms_days' => 0, 'credit_limit' => null, 'source' => 'manual',
    ];

    /**
     * Create a contact, or change the given columns of an existing one.
     *
     * @param  array<string, mixed> $data Column => value
     * @return string The contact's id
     * @throws \DomainException The message is meant for the user
     */
    public static function save(Connection $db, ?string $id, array $data): string
    {
        Tx::require($db);
        $before = $id === null ? self::NEW + array_fill_keys(array_keys(self::TEXTS), '') : self::lock($db, $id);
        $data   = self::normalize($data);
        $after  = $data + $before;
        if ($after['is_customer'] || $after['is_supplier']) {
            $data['is_lead'] = $after['is_lead'] = 0;
        }
        self::check($after);

        if ($id === null) {
            // Taken last, so a refused contact does not hold up other people's numbers
            $data['code'] = Sequence::next($db, self::SEQUENCE, date('Y-m-d'));

            return (string) Model::on($db, 'erp_contacts')->save($data + self::NEW);
        }
        Model::on($db, 'erp_contacts')->where('id', $id)->update($data);

        return $id;
    }

    /**
     * The contact, locked until the transaction ends.
     *
     * @param  bool $orTrashed Also from the trash, to finish what was agreed with it before
     * @throws \DomainException When it does not exist
     */
    public static function lock(Connection $db, string $id, bool $orTrashed = false): array
    {
        $db->query('SELECT * FROM erp_contacts WHERE id = :id' . ($orTrashed ? '' : ' AND deleted_at IS NULL') . ' FOR UPDATE');
        $db->arrayBind([':id' => $id]);

        return $db->single() ?: throw new \DomainException('This contact no longer exists.');
    }

    /** Another contact with the same email address or tax number, or null. */
    public static function twin(Connection $db, string $id): ?array
    {
        $db->query("SELECT other.id, other.code, other.name FROM erp_contacts me
                    JOIN erp_contacts other ON other.id <> me.id AND other.deleted_at IS NULL
                     AND ((me.email <> '' AND other.email = me.email) OR (me.tax_number <> '' AND other.tax_number = me.tax_number))
                    WHERE me.id = :id ORDER BY other.created_at LIMIT 1");
        $db->arrayBind([':id' => $id]);

        return $db->single() ?: null;
    }

    /** Tell other modules and webhooks about a new contact, after it was saved. */
    public static function announce(string $id): void
    {
        $contact = (new Model('erp_contacts'))->where('id', $id)->get(1);
        Hooks::dispatch('erp.contact.created', array_intersect_key($contact, array_flip(['id', 'code', 'name', 'kind', 'email', 'phone', 'source'])) + [
            'roles' => array_values(array_filter(array_keys(self::ROLES), static fn(string $role): bool => (bool) $contact["is_{$role}"])),
        ]);
    }

    /** A query for the contacts matching a role and a search text. */
    public static function query(string $role = '', string $search = ''): Model
    {
        $query = (new Model('erp_contacts'))->whereNull('deleted_at');
        if (isset(self::ROLES[$role])) {
            $query->where("is_{$role}", 1);
        }
        if ($search !== '') {
            $query->whereRaw(
                "CONCAT_WS(' ', code, name, reference, contact_person, email, phone, tax_number) ILIKE :search",
                [':search' => '%' . addcslashes($search, '%_\\') . '%']
            );
        }

        return $query;
    }

    private static function normalize(array $data): array
    {
        if (isset($data['email'])) {
            $data['email'] = strtolower($data['email']);
        }
        if (isset($data['country'])) {
            $data['country'] = strtoupper($data['country']);
        }
        if (($data['website'] ?? '') !== '' && !str_contains($data['website'], '://')) {
            $data['website'] = 'https://' . $data['website'];
        }

        return $data;
    }

    private static function check(array $contact): void
    {
        foreach (self::TEXTS as $column => $max) {
            if (mb_strlen((string) $contact[$column]) > $max) {
                throw new \DomainException(ucfirst(str_replace('_', ' ', $column)) . " can have at most {$max} characters.");
            }
        }
        $error = match (true) {
            $contact['name'] === '' => 'The name is required.',
            !in_array($contact['kind'], ['company', 'person'], true) => 'Choose company or person.',
            !$contact['is_customer'] && !$contact['is_supplier'] && !$contact['is_lead'] => 'Choose customer, supplier, or lead.',
            $contact['email'] !== '' && !filter_var($contact['email'], FILTER_VALIDATE_EMAIL) => "\"{$contact['email']}\" is not a valid email address.",
            // Only web addresses: a javascript: link would run when somebody clicks it
            $contact['website'] !== '' && (preg_match('#^https?://[^\s"<>]+$#iD', (string) $contact['website']) !== 1 || parse_url($contact['website']) === false) => 'The website is not a valid web address.',
            $contact['country'] !== '' && preg_match('/^[A-Z]{2}$/D', (string) $contact['country']) !== 1 => 'The country is a two-letter code, such as ID.',
            (int) $contact['payment_terms_days'] < 0 || (int) $contact['payment_terms_days'] > 365 => 'Payment terms are 0 to 365 days.',
            $contact['credit_limit'] !== null && Money::cmp((string) $contact['credit_limit'], '0') < 0 => 'The credit limit cannot be negative.',
            default => null,
        };
        if ($error !== null) {
            throw new \DomainException($error);
        }
        Company::checkTaxNumber((string) $contact['country'], (string) $contact['tax_number']);
    }
}
