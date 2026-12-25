<?php

declare(strict_types=1);

namespace App\Modules\ErpCore;

use App\CMS\ModuleInterface;
use Core\Database\Connection;
use Core\Model;

class Module implements ModuleInterface
{
    private const AUDIT = 'created_at TIMESTAMP DEFAULT NOW(), updated_at TIMESTAMP DEFAULT NOW(), deleted_at TIMESTAMP,
        created_by UUID, updated_by UUID, deleted_by UUID';

    public function install(Connection $db): void
    {
        $audit = self::AUDIT;
        foreach ([
            // One row: "singleton" is unique and can only be true
            "CREATE TABLE IF NOT EXISTS erp_company (
                id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
                singleton BOOLEAN NOT NULL DEFAULT TRUE UNIQUE CHECK (singleton),
                legal_name VARCHAR(200) NOT NULL DEFAULT '', tax_number VARCHAR(40) NOT NULL DEFAULT '',
                address TEXT NOT NULL DEFAULT '', city VARCHAR(100) NOT NULL DEFAULT '', postal_code VARCHAR(20) NOT NULL DEFAULT '',
                country VARCHAR(2) NOT NULL DEFAULT '', phone VARCHAR(50) NOT NULL DEFAULT '', email VARCHAR(180) NOT NULL DEFAULT '', payment_details VARCHAR(500) NOT NULL DEFAULT '',
                currency_code VARCHAR(3) NOT NULL DEFAULT 'USD', currency_symbol VARCHAR(8) NOT NULL DEFAULT '$',
                currency_decimals SMALLINT NOT NULL DEFAULT 2 CHECK (currency_decimals BETWEEN 0 AND 4),
                decimal_separator VARCHAR(1) NOT NULL DEFAULT '.', thousands_separator VARCHAR(1) NOT NULL DEFAULT ',',
                fiscal_start_month SMALLINT NOT NULL DEFAULT 1 CHECK (fiscal_start_month BETWEEN 1 AND 12),
                currency_locked_at TIMESTAMP, setup_at TIMESTAMP, {$audit})",
            'INSERT INTO erp_company (singleton) VALUES (TRUE) ON CONFLICT DO NOTHING',

            "CREATE TABLE IF NOT EXISTS erp_taxes (
                id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
                code VARCHAR(20) NOT NULL, name VARCHAR(100) NOT NULL, description VARCHAR(255) NOT NULL DEFAULT '', {$audit})",
            'CREATE UNIQUE INDEX IF NOT EXISTS erp_taxes_code_uidx ON erp_taxes (code) WHERE deleted_at IS NULL',
            "CREATE TABLE IF NOT EXISTS erp_tax_rates (
                id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
                tax_id UUID NOT NULL REFERENCES erp_taxes(id) ON DELETE CASCADE,
                rate NUMERIC(7,4) NOT NULL CHECK (rate BETWEEN 0 AND 100),
                base_numerator INT NOT NULL DEFAULT 1 CHECK (base_numerator > 0), base_denominator INT NOT NULL DEFAULT 1 CHECK (base_denominator > 0),
                valid_from DATE NOT NULL, source VARCHAR(255) NOT NULL DEFAULT '', {$audit}, UNIQUE (tax_id, valid_from))",

            "CREATE TABLE IF NOT EXISTS erp_units (
                id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
                code VARCHAR(20) NOT NULL, name VARCHAR(100) NOT NULL,
                decimals SMALLINT NOT NULL DEFAULT 0 CHECK (decimals BETWEEN 0 AND 4), {$audit})",
            'CREATE UNIQUE INDEX IF NOT EXISTS erp_units_code_uidx ON erp_units (code) WHERE deleted_at IS NULL',

            "CREATE TABLE IF NOT EXISTS erp_sequences (
                id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
                code VARCHAR(40) NOT NULL UNIQUE, name VARCHAR(100) NOT NULL, pattern VARCHAR(60) NOT NULL,
                reset_every VARCHAR(10) NOT NULL DEFAULT 'year' CHECK (reset_every IN ('never', 'year', 'month')), {$audit})",
            'CREATE TABLE IF NOT EXISTS erp_sequence_counters (
                sequence_id UUID NOT NULL REFERENCES erp_sequences(id) ON DELETE RESTRICT,
                period_key VARCHAR(7) NOT NULL, last_number BIGINT NOT NULL, PRIMARY KEY (sequence_id, period_key))',

            "CREATE TABLE IF NOT EXISTS erp_periods (
                id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
                fiscal_year SMALLINT NOT NULL, name VARCHAR(40) NOT NULL, starts_on DATE NOT NULL, ends_on DATE NOT NULL,
                status VARCHAR(10) NOT NULL DEFAULT 'open' CHECK (status IN ('open', 'closed')),
                closed_at TIMESTAMP, closed_by UUID, {$audit}, CHECK (ends_on >= starts_on),
                EXCLUDE USING gist (daterange(starts_on, ends_on, '[]') WITH &&))",

            "CREATE TABLE IF NOT EXISTS erp_approvals (
                id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
                type VARCHAR(40) NOT NULL, document_id UUID NOT NULL, title VARCHAR(255) NOT NULL, url VARCHAR(255) NOT NULL,
                amount NUMERIC(19,4), status VARCHAR(10) NOT NULL DEFAULT 'pending' CHECK (status IN ('pending', 'approved', 'rejected', 'withdrawn')),
                requested_by UUID, decided_by UUID, decided_at TIMESTAMP, note TEXT NOT NULL DEFAULT '', {$audit})",
            "CREATE UNIQUE INDEX IF NOT EXISTS erp_approvals_pending_uidx ON erp_approvals (type, document_id) WHERE status = 'pending'",
            "CREATE TABLE IF NOT EXISTS erp_approval_rules (
                id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
                type VARCHAR(40) NOT NULL UNIQUE, min_amount NUMERIC(19,4), allow_self BOOLEAN NOT NULL DEFAULT FALSE, {$audit})",

            "INSERT INTO permissions (name, slug, description, module) VALUES
                ('ERP - View', 'erp.view', 'See the ERP overview and the approvals waiting for you', 'erp-core'),
                ('ERP - Settings', 'erp.settings', 'Change the company profile, taxes, units, document numbers, and approval rules', 'erp-core'),
                ('ERP - Accounting periods', 'erp.periods', 'Add fiscal years, close and reopen periods', 'erp-core')
                ON CONFLICT (slug) DO NOTHING",
            "INSERT INTO role_permissions (role_id, permission_id)
                SELECT r.id, p.id FROM roles r, permissions p WHERE r.slug = 'administrator' AND p.module = 'erp-core' ON CONFLICT DO NOTHING",
        ] as $sql) {
            $db->query($sql);
            $db->execute();
        }
        Roles::grant($db, 'erp-core');
        Company::forget();
    }

    public function upgrade(Connection $db, string $fromVersion): void
    {
        $db->query("ALTER TABLE erp_company ADD COLUMN IF NOT EXISTS payment_details VARCHAR(500) NOT NULL DEFAULT ''");
        $db->execute();
        if (version_compare($fromVersion, '0.0.9', '<')) {
            $db->query("SELECT slug FROM modules WHERE slug LIKE 'erp-%' ORDER BY slug");
            foreach ($db->resultSet() ?: [] as $module) {
                Roles::grant($db, $module['slug']);
            }
        }
    }

    /** Books have to be kept, so the module stays once documents were numbered, amounts posted, or a period closed. */
    public function canUninstall(Connection $db): ?string
    {
        $db->query("SELECT EXISTS (SELECT 1 FROM erp_sequence_counters) OR EXISTS (SELECT 1 FROM erp_company WHERE currency_locked_at IS NOT NULL)
                        OR EXISTS (SELECT 1 FROM erp_periods WHERE status = 'closed') AS in_use");

        return $db->single()['in_use'] ? 'ERP Core cannot be uninstalled: it holds accounting records that have to be kept. Disable it instead.' : null;
    }

    public function uninstall(Connection $db): void
    {
        foreach (['erp_approval_rules', 'erp_approvals', 'erp_periods', 'erp_sequence_counters', 'erp_sequences', 'erp_units', 'erp_tax_rates', 'erp_taxes', 'erp_company'] as $table) {
            $db->query("DROP TABLE IF EXISTS {$table}");
            $db->execute();
        }
        $db->query("DELETE FROM role_permissions WHERE permission_id IN (SELECT id FROM permissions WHERE module = 'erp-core')");
        $db->execute();
        $db->query("DELETE FROM permissions WHERE module = 'erp-core'");
        $db->execute();
        Roles::remove($db);
        Company::forget();
    }

    public function registerRoutes(\Core\Router $router): void
    {
        $c  = 'App\\Modules\\ErpCore\\Controllers\\Admin\\';
        $id = '([a-f0-9\-]{36})';

        $router->get( '/admin/erp',                          $c . 'OverviewController', 'index');
        $router->get( '/admin/erp/setup',                    $c . 'OverviewController', 'setupForm');
        $router->post('/admin/erp/setup',                    $c . 'OverviewController', 'setup');
        $router->get( '/admin/erp/company',                  $c . 'CompanyController', 'index');
        $router->post('/admin/erp/company',                  $c . 'CompanyController', 'update');

        $router->get( '/admin/erp/taxes',                    $c . 'TaxesController', 'index');
        $router->get( '/admin/erp/taxes/form',               $c . 'TaxesController', 'form');
        $router->post('/admin/erp/taxes/store',              $c . 'TaxesController', 'store');
        $router->get( "/admin/erp/taxes/{$id}/form",         $c . 'TaxesController', 'form');
        $router->post("/admin/erp/taxes/{$id}/update",       $c . 'TaxesController', 'store');
        $router->post("/admin/erp/taxes/{$id}/delete",       $c . 'TaxesController', 'delete');
        $router->get( "/admin/erp/taxes/{$id}/rate",         $c . 'TaxesController', 'rateForm');
        $router->post("/admin/erp/taxes/{$id}/rate",         $c . 'TaxesController', 'storeRate');
        $router->post("/admin/erp/taxes/rates/{$id}/delete", $c . 'TaxesController', 'deleteRate');

        $router->get( '/admin/erp/units',                    $c . 'UnitsController', 'index');
        $router->get( '/admin/erp/units/form',               $c . 'UnitsController', 'form');
        $router->post('/admin/erp/units/store',              $c . 'UnitsController', 'store');
        $router->get( "/admin/erp/units/{$id}/form",         $c . 'UnitsController', 'form');
        $router->post("/admin/erp/units/{$id}/update",       $c . 'UnitsController', 'store');
        $router->post("/admin/erp/units/{$id}/delete",       $c . 'UnitsController', 'delete');

        $router->get( '/admin/erp/sequences',                $c . 'SequencesController', 'index');
        $router->get( "/admin/erp/sequences/{$id}/form",     $c . 'SequencesController', 'form');
        $router->post("/admin/erp/sequences/{$id}/update",   $c . 'SequencesController', 'update');

        $router->get( '/admin/erp/periods',                  $c . 'PeriodsController', 'index');
        $router->post('/admin/erp/periods/add-year',         $c . 'PeriodsController', 'addYear');
        $router->post("/admin/erp/periods/{$id}/close",      $c . 'PeriodsController', 'close');
        $router->post("/admin/erp/periods/{$id}/reopen",     $c . 'PeriodsController', 'reopen');

        $router->get( '/admin/erp/approvals',                $c . 'ApprovalsController', 'index');
        $router->get( "/admin/erp/approvals/{$id}/form",     $c . 'ApprovalsController', 'form');
        $router->post("/admin/erp/approvals/{$id}/decide",   $c . 'ApprovalsController', 'decide');
        $router->get( '/admin/erp/approvals/rules/([a-z0-9\-]+)', $c . 'ApprovalsController', 'ruleForm');
        $router->post('/admin/erp/approvals/rules/([a-z0-9\-]+)', $c . 'ApprovalsController', 'saveRule');
    }
}
