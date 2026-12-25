<?php

declare(strict_types=1);

namespace App\Modules\ErpPayroll;

use App\CMS\ModuleInterface;
use App\Modules\ErpCore\Roles;
use App\Modules\ErpCore\Sequence;
use Core\Database\Connection;

class Module implements ModuleInterface
{
    private const AUDIT = 'created_at TIMESTAMP DEFAULT NOW(), updated_at TIMESTAMP DEFAULT NOW(), deleted_at TIMESTAMP,
        created_by UUID, updated_by UUID, deleted_by UUID';

    /** In the order they can be dropped */
    private const TABLES = ['payments', 'slip_lines', 'slips', 'extras', 'runs', 'tax_profiles', 'tax_tables', 'exclusions', 'scheme_rates', 'schemes', 'assignments', 'components'];

    public function install(Connection $db): void
    {
        $audit    = self::AUDIT;
        $employee = 'employee_id UUID NOT NULL REFERENCES erp_employees(id) ON DELETE RESTRICT';
        foreach ([
            // "affects_tax": an earning is taxed, a deduction lowers the taxable income of the year
            "CREATE TABLE IF NOT EXISTS erp_pay_components (
                id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
                code VARCHAR(20) NOT NULL, name VARCHAR(100) NOT NULL, kind VARCHAR(10) NOT NULL CHECK (kind IN ('earning', 'deduction')),
                basis VARCHAR(10) NOT NULL CHECK (basis IN ('month', 'prorated', 'present', 'once')), affects_tax BOOLEAN NOT NULL DEFAULT TRUE, in_wage BOOLEAN NOT NULL DEFAULT FALSE,
                account_id UUID REFERENCES erp_accounts(id) ON DELETE RESTRICT, {$audit}, CHECK (kind = 'earning' OR account_id IS NOT NULL))",
            'CREATE UNIQUE INDEX IF NOT EXISTS erp_pay_components_code_uidx ON erp_pay_components (code) WHERE deleted_at IS NULL',
            "CREATE TABLE IF NOT EXISTS erp_pay_assignments (
                id UUID PRIMARY KEY DEFAULT gen_random_uuid(), {$employee}, component_id UUID NOT NULL REFERENCES erp_pay_components(id) ON DELETE RESTRICT,
                amount NUMERIC(19,4) NOT NULL CHECK (amount > 0), starts_on DATE NOT NULL, ends_on DATE CHECK (ends_on >= starts_on), {$audit})",
            'CREATE INDEX IF NOT EXISTS erp_pay_assignments_employee_idx ON erp_pay_assignments (employee_id, starts_on)',

            // "is_taxable": what the company pays is income of the employee; "is_deductible": what the employee pays lowers the taxable income
            "CREATE TABLE IF NOT EXISTS erp_pay_schemes (
                id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
                code VARCHAR(20) NOT NULL, name VARCHAR(100) NOT NULL, is_taxable BOOLEAN NOT NULL DEFAULT FALSE, is_deductible BOOLEAN NOT NULL DEFAULT FALSE, {$audit})",
            'CREATE UNIQUE INDEX IF NOT EXISTS erp_pay_schemes_code_uidx ON erp_pay_schemes (code) WHERE deleted_at IS NULL',
            "CREATE TABLE IF NOT EXISTS erp_pay_scheme_rates (
                id UUID PRIMARY KEY DEFAULT gen_random_uuid(), scheme_id UUID NOT NULL REFERENCES erp_pay_schemes(id) ON DELETE CASCADE, valid_from DATE NOT NULL,
                employer_rate NUMERIC(7,4) NOT NULL CHECK (employer_rate BETWEEN 0 AND 100), employee_rate NUMERIC(7,4) NOT NULL CHECK (employee_rate BETWEEN 0 AND 100),
                wage_min NUMERIC(19,4) CHECK (wage_min >= 0), wage_max NUMERIC(19,4) CHECK (wage_max >= COALESCE(wage_min, 0)), source VARCHAR(255) NOT NULL DEFAULT '', {$audit}, UNIQUE (scheme_id, valid_from))",
            "CREATE TABLE IF NOT EXISTS erp_pay_exclusions (
                id UUID PRIMARY KEY DEFAULT gen_random_uuid(), {$employee}, scheme_id UUID NOT NULL REFERENCES erp_pay_schemes(id) ON DELETE CASCADE, {$audit}, UNIQUE (employee_id, scheme_id))",

            "CREATE TABLE IF NOT EXISTS erp_pay_tax_tables (
                id UUID PRIMARY KEY DEFAULT gen_random_uuid(), valid_from DATE NOT NULL UNIQUE, source VARCHAR(255) NOT NULL DEFAULT '', data JSONB NOT NULL, {$audit})",
            // Applies from its year on; "annualise" and what was earned before only within it
            "CREATE TABLE IF NOT EXISTS erp_pay_tax_profiles (
                id UUID PRIMARY KEY DEFAULT gen_random_uuid(), {$employee}, year SMALLINT NOT NULL, status VARCHAR(20) NOT NULL DEFAULT '', treatment VARCHAR(12) NOT NULL DEFAULT '',
                annualise BOOLEAN NOT NULL DEFAULT FALSE, prior_net NUMERIC(19,4) NOT NULL DEFAULT 0 CHECK (prior_net >= 0), prior_tax NUMERIC(19,4) NOT NULL DEFAULT 0 CHECK (prior_tax >= 0), {$audit}, UNIQUE (employee_id, year))",

            "CREATE TABLE IF NOT EXISTS erp_pay_runs (
                id UUID PRIMARY KEY DEFAULT gen_random_uuid(), number VARCHAR(60) UNIQUE, kind VARCHAR(10) NOT NULL CHECK (kind IN ('regular', 'extra')),
                period DATE NOT NULL CHECK (EXTRACT(DAY FROM period) = 1), booked_on DATE NOT NULL, days_from DATE, days_to DATE CHECK (days_to >= days_from), note VARCHAR(255) NOT NULL DEFAULT '',
                status VARCHAR(10) NOT NULL DEFAULT 'draft' CHECK (status IN ('draft', 'pending', 'posted', 'reversed')), issues JSONB NOT NULL DEFAULT '[]', checksum VARCHAR(40) NOT NULL DEFAULT '',
                gross NUMERIC(19,4) NOT NULL DEFAULT 0, tax NUMERIC(19,4) NOT NULL DEFAULT 0, social_employee NUMERIC(19,4) NOT NULL DEFAULT 0, social_employer NUMERIC(19,4) NOT NULL DEFAULT 0,
                deductions NUMERIC(19,4) NOT NULL DEFAULT 0, net NUMERIC(19,4) NOT NULL DEFAULT 0, posted_at TIMESTAMP, journal_id UUID REFERENCES erp_journals(id) ON DELETE RESTRICT,
                reversed_on DATE, reversal_reason VARCHAR(150) NOT NULL DEFAULT '', {$audit}, CHECK ((status IN ('draft', 'pending')) = (number IS NULL)), CHECK ((kind = 'regular') = (days_from IS NOT NULL AND days_to IS NOT NULL)))",
            // One payroll at a time, so each builds on what is final before it
            "CREATE UNIQUE INDEX IF NOT EXISTS erp_pay_runs_open_uidx ON erp_pay_runs ((TRUE)) WHERE status IN ('draft', 'pending')",
            "CREATE UNIQUE INDEX IF NOT EXISTS erp_pay_runs_period_uidx ON erp_pay_runs (period) WHERE kind = 'regular' AND status <> 'reversed'",
            "CREATE TABLE IF NOT EXISTS erp_pay_extras (
                id UUID PRIMARY KEY DEFAULT gen_random_uuid(), run_id UUID NOT NULL REFERENCES erp_pay_runs(id) ON DELETE CASCADE, {$employee},
                component_id UUID NOT NULL REFERENCES erp_pay_components(id) ON DELETE RESTRICT, amount NUMERIC(19,4) NOT NULL CHECK (amount <> 0), note VARCHAR(150) NOT NULL DEFAULT '', {$audit})",
            'CREATE INDEX IF NOT EXISTS erp_pay_extras_run_idx ON erp_pay_extras (run_id)',
            "CREATE TABLE IF NOT EXISTS erp_pay_slips (
                id UUID PRIMARY KEY DEFAULT gen_random_uuid(), run_id UUID NOT NULL REFERENCES erp_pay_runs(id) ON DELETE CASCADE, {$employee},
                employee_number VARCHAR(40) NOT NULL, employee_name VARCHAR(200) NOT NULL, job_title VARCHAR(120) NOT NULL DEFAULT '', department VARCHAR(100) NOT NULL DEFAULT '',
                treatment VARCHAR(12) NOT NULL, tax_status VARCHAR(20) NOT NULL DEFAULT '', days JSONB NOT NULL DEFAULT '{}', tax_steps JSONB NOT NULL DEFAULT '{}',
                gross NUMERIC(19,4) NOT NULL, taxable NUMERIC(19,4) NOT NULL, contributions NUMERIC(19,4) NOT NULL, tax NUMERIC(19,4) NOT NULL, social_employee NUMERIC(19,4) NOT NULL, social_employer NUMERIC(19,4) NOT NULL,
                deductions NUMERIC(19,4) NOT NULL, net NUMERIC(19,4) NOT NULL, {$audit}, UNIQUE (run_id, employee_id), CHECK (net = gross - tax - social_employee - deductions))",
            'CREATE INDEX IF NOT EXISTS erp_pay_slips_employee_idx ON erp_pay_slips (employee_id)',
            "CREATE TABLE IF NOT EXISTS erp_pay_slip_lines (
                id UUID PRIMARY KEY DEFAULT gen_random_uuid(), slip_id UUID NOT NULL REFERENCES erp_pay_slips(id) ON DELETE CASCADE, position SMALLINT NOT NULL,
                kind VARCHAR(10) NOT NULL CHECK (kind IN ('earning', 'social', 'deduction', 'tax')), label VARCHAR(100) NOT NULL, note VARCHAR(200) NOT NULL DEFAULT '',
                amount NUMERIC(19,4) NOT NULL, employer_amount NUMERIC(19,4) NOT NULL DEFAULT 0, account_id UUID REFERENCES erp_accounts(id) ON DELETE RESTRICT, {$audit}, UNIQUE (slip_id, position))",
            "CREATE TABLE IF NOT EXISTS erp_pay_payments (
                id UUID PRIMARY KEY DEFAULT gen_random_uuid(), run_id UUID NOT NULL REFERENCES erp_pay_runs(id) ON DELETE RESTRICT, paid_on DATE NOT NULL,
                account_id UUID NOT NULL REFERENCES erp_accounts(id) ON DELETE RESTRICT, amount NUMERIC(19,4) NOT NULL CHECK (amount > 0),
                status VARCHAR(10) NOT NULL DEFAULT 'posted' CHECK (status IN ('posted', 'reversed')), journal_id UUID REFERENCES erp_journals(id) ON DELETE RESTRICT,
                reversed_on DATE, reversal_reason VARCHAR(150) NOT NULL DEFAULT '', {$audit})",
            "CREATE UNIQUE INDEX IF NOT EXISTS erp_pay_payments_run_uidx ON erp_pay_payments (run_id) WHERE status = 'posted'",

            // A start that can be changed under Payroll Setup
            "INSERT INTO erp_pay_components (code, name, kind, basis, affects_tax, in_wage)
                SELECT * FROM (VALUES ('OVERTIME', 'Overtime', 'earning', 'once', TRUE, FALSE), ('BONUS', 'Bonus', 'earning', 'once', TRUE, FALSE),
                    ('HOLIDAY', 'Holiday allowance', 'earning', 'once', TRUE, FALSE), ('CORRECTION', 'Correction', 'earning', 'once', TRUE, FALSE)) AS v
                WHERE NOT EXISTS (SELECT 1 FROM erp_pay_components)",
            "INSERT INTO permissions (name, slug, description, module) VALUES
                ('ERP Payroll - View', 'erp.payroll.view', 'See everybody''s salary, pay data and payslips', 'erp-payroll'),
                ('ERP Payroll - Prepare', 'erp.payroll.manage', 'Change pay data and prepare payrolls', 'erp-payroll'),
                ('ERP Payroll - Approve', 'erp.payroll.approve', 'Approve payrolls, which books them, and reverse them', 'erp-payroll'),
                ('ERP Payroll - Pay', 'erp.payroll.pay', 'Download the bank transfers, and enter and reverse salary payments', 'erp-payroll'),
                ('ERP Payroll - My payslips', 'erp.payroll.self', 'See one''s own payslips', 'erp-payroll'),
                ('ERP Payroll - Setup', 'erp.payroll.settings', 'Change pay components, social security and tax tables', 'erp-payroll')
                ON CONFLICT (slug) DO NOTHING",
            "INSERT INTO role_permissions (role_id, permission_id)
                SELECT r.id, p.id FROM roles r, permissions p WHERE r.slug = 'administrator' AND p.module = 'erp-payroll' ON CONFLICT DO NOTHING",
        ] as $sql) {
            $db->query($sql);
            $db->execute();
        }
        Sequence::register($db, Runs::SEQUENCE, 'Payrolls', 'PAY/{YYYY}/{SEQ:4}', 'year');
        Roles::grant($db, 'erp-payroll');
    }

    public function canUninstall(Connection $db): ?string
    {
        $db->query('SELECT EXISTS (SELECT 1 FROM erp_pay_runs WHERE number IS NOT NULL) AS in_use');

        return $db->single()['in_use'] ? 'ERP Payroll cannot be uninstalled: it holds payslips that have to be kept. Disable it instead.' : null;
    }

    public function uninstall(Connection $db): void
    {
        foreach (self::TABLES as $table) {
            $db->query("DROP TABLE IF EXISTS erp_pay_{$table}");
            $db->execute();
        }
        foreach (["DELETE FROM role_permissions WHERE permission_id IN (SELECT id FROM permissions WHERE module = 'erp-payroll')", "DELETE FROM permissions WHERE module = 'erp-payroll'"] as $sql) {
            $db->query($sql);
            $db->execute();
        }
        Sequence::remove($db, Runs::SEQUENCE);
    }

    public function registerRoutes(\Core\Router $router): void
    {
        $at   = static fn(string $name): string => "App\\Modules\\ErpPayroll\\Controllers\\Admin\\{$name}Controller";
        $id   = '([a-f0-9\-]{36})';
        $base = '/admin/erp/payroll';

        $router->get( $base,                                 $at('Runs'), 'index');
        $router->get( "{$base}/form",                        $at('Runs'), 'form');
        $router->post("{$base}/store",                       $at('Runs'), 'store');
        $router->get( "{$base}/runs/{$id}",                  $at('Runs'), 'show');
        $router->post("{$base}/runs/{$id}/(refresh|submit|withdraw|delete)", $at('Runs'), 'change');
        $router->get( "{$base}/runs/{$id}/extra",            $at('Runs'), 'extraForm');
        $router->post("{$base}/runs/{$id}/extra",            $at('Runs'), 'saveExtra');
        $router->post("{$base}/runs/{$id}/extra/{$id}/delete", $at('Runs'), 'deleteExtra');
        $router->get( "{$base}/runs/{$id}/export",           $at('Runs'), 'export');
        $router->get( "{$base}/runs/{$id}/transfers",        $at('Runs'), 'transfers');
        $router->get( "{$base}/runs/{$id}/reverse",          $at('Runs'), 'reversal');
        $router->post("{$base}/runs/{$id}/reverse",          $at('Runs'), 'reverse');
        $router->get( "{$base}/runs/{$id}/pay",              $at('Runs'), 'payForm');
        $router->post("{$base}/runs/{$id}/pay",              $at('Runs'), 'pay');
        $router->get( "{$base}/payments/{$id}/reverse",      $at('Runs'), 'paymentReversal');
        $router->post("{$base}/payments/{$id}/reverse",      $at('Runs'), 'reversePayment');

        $router->get( "{$base}/slips/{$id}",                 $at('Slips'), 'show');
        $router->get( "{$base}/slips/{$id}/print",           $at('Slips'), 'print');
        $router->get( "{$base}/me",                          $at('Slips'), 'mine');
        $router->get( "{$base}/me/{$id}",                    $at('Slips'), 'printMine');

        $router->get( "{$base}/employees",                   $at('PayData'), 'index');
        $router->get( "{$base}/employees/{$id}",             $at('PayData'), 'show');
        $router->get( "{$base}/employees/{$id}/tax",         $at('PayData'), 'taxForm');
        $router->post("{$base}/employees/{$id}/tax",         $at('PayData'), 'saveTax');
        $router->get( "{$base}/employees/{$id}/schemes",     $at('PayData'), 'schemesForm');
        $router->post("{$base}/employees/{$id}/schemes",     $at('PayData'), 'saveSchemes');
        $router->get( "{$base}/employees/{$id}/components/form",         $at('PayData'), 'componentForm');
        $router->post("{$base}/employees/{$id}/components/store",        $at('PayData'), 'saveComponent');
        $router->get( "{$base}/employees/{$id}/components/{$id}/form",   $at('PayData'), 'componentForm');
        $router->post("{$base}/employees/{$id}/components/{$id}/update", $at('PayData'), 'saveComponent');
        $router->post("{$base}/employees/{$id}/components/{$id}/delete", $at('PayData'), 'deleteComponent');

        $router->get( "{$base}/setup",                       $at('Setup'), 'index');
        $router->get( "{$base}/setup/preset",                $at('Setup'), 'presetForm');
        $router->post("{$base}/setup/preset",                $at('Setup'), 'loadPreset');
        foreach (['components' => 'component', 'schemes' => 'scheme', 'taxes' => 'tax'] as $path => $name) {
            $router->get( "{$base}/setup/{$path}/form",         $at('Setup'), "{$name}Form");
            $router->post("{$base}/setup/{$path}/store",        $at('Setup'), 'save' . ucfirst($name));
            $router->get( "{$base}/setup/{$path}/{$id}/form",   $at('Setup'), "{$name}Form");
            $router->post("{$base}/setup/{$path}/{$id}/update", $at('Setup'), 'save' . ucfirst($name));
            $router->post("{$base}/setup/{$path}/{$id}/delete", $at('Setup'), 'delete' . ucfirst($name));
        }
        $router->get( "{$base}/setup/schemes/{$id}/rate",         $at('Setup'), 'rateForm');
        $router->post("{$base}/setup/schemes/{$id}/rate",         $at('Setup'), 'saveRate');
        $router->post("{$base}/setup/rates/{$id}/delete",         $at('Setup'), 'deleteRate');
    }
}
