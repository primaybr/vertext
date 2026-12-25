<?php

declare(strict_types=1);

namespace App\Modules\ErpContacts\Controllers\Api;

use App\Modules\ErpContacts\Addresses;
use App\Modules\ErpContacts\Contacts;
use App\Modules\ErpCore\Controllers\Api\ErpApiController;
use App\Modules\ErpCore\Money;
use Core\Database\Connection;
use Core\Model;

/** /api/v1/erp/contacts */
final class ContactsController extends ErpApiController
{
    public const READ  = 'erp.contacts.read';
    public const WRITE = 'erp.contacts.write';

    private const COLUMNS = 'id, code, name, kind, reference, contact_person, email, phone, website, tax_number, country, payment_terms_days, credit_limit, source, created_at, updated_at';

    /** Filters: role, search, changed_since */
    public function index(): void
    {
        $this->requireScope(self::READ);
        [$page, $perPage] = $this->pageParams();
        $role   = $this->choice('role', array_keys(Contacts::ROLES));
        $since  = $this->checked('changed_since', 'date');
        $search = $this->filter('search');
        $query  = static function () use ($role, $search, $since): Model {
            $query = Contacts::query($role, $search);

            return $since === '' ? $query : $query->whereRaw('updated_at >= :since', [':since' => $since]);
        };

        $rows = $query()->orderBy('code', 'ASC')->limitOffset($perPage, ($page - 1) * $perPage)->get() ?: [];
        $this->paginated(array_map(self::present(...), $rows), $page, $perPage, (int) $query()->totalRows());
    }

    public function show(string $id): void
    {
        $this->requireScope(self::READ);
        $this->respond($this->contact($id));
    }

    public function store(): void
    {
        $id = $this->write(self::WRITE, 'erp.contact.create', 'erp-contacts', [...$this->fields(), 'addresses'], function (Connection $db, array $body): string {
            $id        = Contacts::save($db, null, self::data($body) + ['source' => 'api']);
            $addresses = $body['addresses'] ?? [];
            if (!is_array($addresses) || !array_is_list($addresses) || count($addresses) > 20) {
                throw new \DomainException('"addresses" has to be a list of at most 20 addresses.');
            }
            foreach ($addresses as $address) {
                self::onlyKnown(is_array($address) ? $address : [], [...array_keys(Addresses::TEXTS), ...array_keys(Addresses::DEFAULTS)]);
                $data = [];
                foreach (Addresses::TEXTS as $column => $max) {
                    $data[$column] = self::text((array) $address, $column, $max);
                }
                foreach (array_keys(Addresses::DEFAULTS) as $flag) {
                    $data[$flag] = self::flag((array) $address, $flag) ? 1 : 0;
                }
                Addresses::save($db, $id, null, $data);
            }

            return $id;
        });
        Contacts::announce($id);
        $twin = Contacts::twin((new Model('erp_contacts'))->db, $id);
        $this->respond($this->contact($id), ['similar' => $twin], 201);
    }

    /** Changes the fields that are sent; the others stay as they are. */
    public function update(string $id): void
    {
        $this->requireScope(self::WRITE);
        $this->contact($id);
        $this->write(self::WRITE, 'erp.contact.update', 'erp-contacts', $this->fields(), static fn(Connection $db, array $body): string => Contacts::save($db, $id, self::data($body)));
        $this->respond($this->contact($id));
    }

    /** @return list<string> */
    private function fields(): array
    {
        return ['kind', 'roles', ...array_keys(Contacts::TEXTS), 'payment_terms_days', 'credit_limit'];
    }

    /** The columns for the fields that were sent. */
    private static function data(array $body): array
    {
        $data = [];
        foreach (array_intersect_key(Contacts::TEXTS + ['kind' => 10], $body) as $column => $max) {
            $data[$column] = self::text($body, $column, $max);
        }
        if (array_key_exists('roles', $body)) {
            $roles = is_array($body['roles']) ? $body['roles'] : [];
            if ($roles === [] || array_filter($roles, static fn(mixed $role): bool => !is_string($role) || !isset(Contacts::ROLES[$role])) !== []) {
                throw new \DomainException('"roles" is a list with at least one of: ' . implode(', ', array_keys(Contacts::ROLES)) . '.');
            }
            foreach (array_keys(Contacts::ROLES) as $role) {
                $data["is_{$role}"] = in_array($role, $roles, true) ? 1 : 0;
            }
        }
        if (array_key_exists('payment_terms_days', $body)) {
            $data['payment_terms_days'] = is_int($body['payment_terms_days']) ? $body['payment_terms_days'] : throw new \DomainException('"payment_terms_days" has to be a whole number.');
        }
        if (array_key_exists('credit_limit', $body)) {
            $limit                = self::number($body, 'credit_limit');
            $data['credit_limit'] = $limit === '' ? null : Money::parse($limit);
        }

        return $data;
    }

    private function contact(string $id): array
    {
        $contact = (new Model('erp_contacts'))->where('id', $id)->whereNull('deleted_at')->get(1) ?: $this->fail(404, 'Contact not found.');
        $rows    = (new Model('erp_contact_addresses'))->where('contact_id', $id)->orderBy('created_at', 'ASC')->get() ?: [];

        return self::present($contact) + [
            'notes'     => $contact['notes'],
            'addresses' => array_map(static fn(array $a): array => self::pick($a, 'label, address, city, postal_code, country, is_billing, is_shipping'), $rows),
        ];
    }

    private static function present(array $contact): array
    {
        $roles = array_values(array_filter(array_keys(Contacts::ROLES), static fn(string $role): bool => (bool) $contact["is_{$role}"]));

        return self::pick(['roles' => $roles] + $contact, str_replace('kind,', 'kind, roles,', self::COLUMNS));
    }
}
