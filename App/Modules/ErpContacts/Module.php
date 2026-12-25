<?php

declare(strict_types=1);

namespace App\Modules\ErpContacts;

use App\CMS\ModuleInterface;
use App\Modules\ErpCore\Controllers\Api\ErpApiController;
use App\Modules\ErpCore\Roles;
use App\Modules\ErpCore\Sequence;
use Core\Database\Connection;

class Module implements ModuleInterface
{
    private const AUDIT = 'created_at TIMESTAMP DEFAULT NOW(), updated_at TIMESTAMP DEFAULT NOW(), deleted_at TIMESTAMP,
        created_by UUID, updated_by UUID, deleted_by UUID';

    public function install(Connection $db): void
    {
        $audit = self::AUDIT;
        foreach ([
            "CREATE TABLE IF NOT EXISTS erp_contacts (
                id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
                code VARCHAR(40) NOT NULL UNIQUE, name VARCHAR(200) NOT NULL,
                kind VARCHAR(10) NOT NULL DEFAULT 'company' CHECK (kind IN ('company', 'person')),
                is_customer BOOLEAN NOT NULL DEFAULT FALSE, is_supplier BOOLEAN NOT NULL DEFAULT FALSE, is_lead BOOLEAN NOT NULL DEFAULT FALSE,
                reference VARCHAR(60) NOT NULL DEFAULT '', contact_person VARCHAR(120) NOT NULL DEFAULT '',
                email VARCHAR(180) NOT NULL DEFAULT '', phone VARCHAR(50) NOT NULL DEFAULT '', website VARCHAR(255) NOT NULL DEFAULT '',
                tax_number VARCHAR(40) NOT NULL DEFAULT '', country VARCHAR(2) NOT NULL DEFAULT '',
                payment_terms_days SMALLINT NOT NULL DEFAULT 0 CHECK (payment_terms_days BETWEEN 0 AND 365),
                credit_limit NUMERIC(19,4) CHECK (credit_limit >= 0),
                notes TEXT NOT NULL DEFAULT '', source VARCHAR(20) NOT NULL DEFAULT 'manual', {$audit},
                CHECK (is_customer OR is_supplier OR is_lead), CHECK (NOT (is_lead AND (is_customer OR is_supplier))))",
            'CREATE INDEX IF NOT EXISTS erp_contacts_name_idx ON erp_contacts (name) WHERE deleted_at IS NULL',
            "CREATE INDEX IF NOT EXISTS erp_contacts_email_idx ON erp_contacts (email) WHERE email <> ''",

            "CREATE TABLE IF NOT EXISTS erp_contact_addresses (
                id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
                contact_id UUID NOT NULL REFERENCES erp_contacts(id) ON DELETE CASCADE,
                label VARCHAR(60) NOT NULL DEFAULT '', address TEXT NOT NULL, city VARCHAR(100) NOT NULL DEFAULT '',
                postal_code VARCHAR(20) NOT NULL DEFAULT '', country VARCHAR(2) NOT NULL DEFAULT '',
                is_billing BOOLEAN NOT NULL DEFAULT FALSE, is_shipping BOOLEAN NOT NULL DEFAULT FALSE, {$audit})",
            'CREATE INDEX IF NOT EXISTS erp_contact_addresses_contact_idx ON erp_contact_addresses (contact_id)',
            'CREATE UNIQUE INDEX IF NOT EXISTS erp_contact_addresses_billing_uidx ON erp_contact_addresses (contact_id) WHERE is_billing',
            'CREATE UNIQUE INDEX IF NOT EXISTS erp_contact_addresses_shipping_uidx ON erp_contact_addresses (contact_id) WHERE is_shipping',

            "CREATE TABLE IF NOT EXISTS erp_contact_activities (
                id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
                contact_id UUID NOT NULL REFERENCES erp_contacts(id) ON DELETE CASCADE,
                type VARCHAR(10) NOT NULL DEFAULT 'note' CHECK (type IN ('note', 'call', 'email', 'meeting', 'task')),
                subject VARCHAR(200) NOT NULL, details TEXT NOT NULL DEFAULT '', due_on DATE, done_at TIMESTAMP, assigned_to UUID, {$audit})",
            'CREATE INDEX IF NOT EXISTS erp_contact_activities_contact_idx ON erp_contact_activities (contact_id, created_at)',
            'CREATE INDEX IF NOT EXISTS erp_contact_activities_open_idx ON erp_contact_activities (due_on) WHERE done_at IS NULL AND due_on IS NOT NULL',

            "INSERT INTO settings (key, value, type, grp, label) VALUES ('" . Leads::SETTING . "', '{\"contact\":false,\"forms\":[]}', 'json', 'erp-contacts', 'Lead sources')
                ON CONFLICT (key) DO NOTHING",
            "INSERT INTO permissions (name, slug, description, module) VALUES
                ('ERP Contacts - View', 'erp.contacts.view', 'See contacts and their activities', 'erp-contacts'),
                ('ERP Contacts - Manage', 'erp.contacts.manage', 'Create, edit and import contacts, addresses and activities', 'erp-contacts'),
                ('ERP Contacts - Delete', 'erp.contacts.delete', 'Move contacts to the trash, restore them, or delete them for good', 'erp-contacts'),
                ('ERP Contacts - Export', 'erp.contacts.export', 'Download all contacts as a CSV file', 'erp-contacts')
                ON CONFLICT (slug) DO NOTHING",
            "INSERT INTO role_permissions (role_id, permission_id)
                SELECT r.id, p.id FROM roles r, permissions p WHERE r.slug = 'administrator' AND p.module = 'erp-contacts' ON CONFLICT DO NOTHING",
        ] as $sql) {
            $db->query($sql);
            $db->execute();
        }
        Sequence::register($db, Contacts::SEQUENCE, 'Contacts', 'C{SEQ:5}', 'never');
        Roles::grant($db, 'erp-contacts');
    }

    public function uninstall(Connection $db): void
    {
        foreach ([
            'DROP TABLE IF EXISTS erp_contact_activities', 'DROP TABLE IF EXISTS erp_contact_addresses', 'DROP TABLE IF EXISTS erp_contacts',
            "DELETE FROM settings WHERE grp = 'erp-contacts'",
            "DELETE FROM role_permissions WHERE permission_id IN (SELECT id FROM permissions WHERE module = 'erp-contacts')",
            "DELETE FROM permissions WHERE module = 'erp-contacts'",
        ] as $sql) {
            $db->query($sql);
            $db->execute();
        }
        Sequence::remove($db, Contacts::SEQUENCE);
    }

    public function registerRoutes(\Core\Router $router): void
    {
        $contacts   = 'App\\Modules\\ErpContacts\\Controllers\\Admin\\ContactsController';
        $addresses  = 'App\\Modules\\ErpContacts\\Controllers\\Admin\\AddressesController';
        $activities = 'App\\Modules\\ErpContacts\\Controllers\\Admin\\ActivitiesController';
        $id   = '([a-f0-9\-]{36})';
        $base = '/admin/erp/contacts';

        $router->get( $base,                       $contacts, 'index');
        $router->get( "{$base}/form",              $contacts, 'form');
        $router->post("{$base}/store",             $contacts, 'store');
        $router->get( "{$base}/import",            $contacts, 'importForm');
        $router->post("{$base}/import",            $contacts, 'import');
        $router->get( "{$base}/export",            $contacts, 'export');
        $router->get( "{$base}/lead-sources",      $contacts, 'sourcesForm');
        $router->post("{$base}/lead-sources",      $contacts, 'saveSources');
        $router->get( "{$base}/search",            $contacts, 'search');
        $router->get( "{$base}/activities",        $activities, 'index');
        $router->get( "{$base}/{$id}",             $contacts, 'show');
        $router->get( "{$base}/{$id}/form",        $contacts, 'form');
        $router->post("{$base}/{$id}/update",      $contacts, 'store');
        $router->post("{$base}/{$id}/convert",     $contacts, 'convert');
        $router->post("{$base}/{$id}/delete",      $contacts, 'delete');

        $router->get( "{$base}/{$id}/addresses/form",              $addresses, 'form');
        $router->post("{$base}/{$id}/addresses/store",             $addresses, 'store');
        $router->get( "{$base}/{$id}/addresses/{$id}/form",        $addresses, 'form');
        $router->post("{$base}/{$id}/addresses/{$id}/update",      $addresses, 'store');
        $router->post("{$base}/{$id}/addresses/{$id}/delete",      $addresses, 'delete');

        $router->get( "{$base}/{$id}/activities/form",             $activities, 'form');
        $router->post("{$base}/{$id}/activities/store",            $activities, 'store');
        $router->get( "{$base}/{$id}/activities/{$id}/form",       $activities, 'form');
        $router->post("{$base}/{$id}/activities/{$id}/update",     $activities, 'store');
        $router->post("{$base}/{$id}/activities/{$id}/done",       $activities, 'done');
        $router->post("{$base}/{$id}/activities/{$id}/reopen",     $activities, 'reopen');
        $router->post("{$base}/{$id}/activities/{$id}/delete",     $activities, 'delete');

        $api = 'App\\Modules\\ErpContacts\\Controllers\\Api\\';
        $id  = ErpApiController::ID;
        $router->get( '/api/v1/erp/contacts',         $api . 'ContactsController', 'index');
        $router->post('/api/v1/erp/contacts',         $api . 'ContactsController', 'store');
        $router->get( "/api/v1/erp/contacts/{$id}",  $api . 'ContactsController', 'show');
        $router->put( "/api/v1/erp/contacts/{$id}",  $api . 'ContactsController', 'update');
    }
}
