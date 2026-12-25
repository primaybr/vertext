<?php

declare(strict_types=1);

namespace App\Modules\ErpAccounting;

use App\CMS\ModuleInterface;
use App\Modules\ErpCore\Roles;
use App\Modules\ErpCore\Sequence;
use Core\Database\Connection;

class Module implements ModuleInterface
{
    private const AUDIT = 'created_at TIMESTAMP DEFAULT NOW(), updated_at TIMESTAMP DEFAULT NOW(), deleted_at TIMESTAMP,
        created_by UUID, updated_by UUID, deleted_by UUID';

    public function install(Connection $db): void
    {
        $audit      = self::AUDIT;
        $categories = "'" . implode("', '", array_keys(Accounts::CATEGORIES)) . "'";
        foreach ([
            "CREATE TABLE IF NOT EXISTS erp_accounts (
                id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
                code VARCHAR(20) NOT NULL UNIQUE, name VARCHAR(120) NOT NULL, category VARCHAR(20) NOT NULL CHECK (category IN ({$categories})),
                description VARCHAR(255) NOT NULL DEFAULT '', is_active BOOLEAN NOT NULL DEFAULT TRUE, {$audit})",
            'CREATE TABLE IF NOT EXISTS erp_account_roles (
                role VARCHAR(40) PRIMARY KEY, account_id UUID NOT NULL REFERENCES erp_accounts(id) ON DELETE RESTRICT)',

            "CREATE TABLE IF NOT EXISTS erp_journals (
                id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
                number VARCHAR(60) UNIQUE, entry_date DATE NOT NULL, description VARCHAR(255) NOT NULL, reference VARCHAR(100) NOT NULL DEFAULT '',
                status VARCHAR(10) NOT NULL DEFAULT 'draft' CHECK (status IN ('draft', 'posted')), total NUMERIC(19,4) NOT NULL DEFAULT 0,
                source_type VARCHAR(40) NOT NULL DEFAULT 'manual', source_id UUID, kind VARCHAR(40) NOT NULL DEFAULT 'entry', source_url VARCHAR(255) NOT NULL DEFAULT '',
                reversal_of UUID UNIQUE REFERENCES erp_journals(id) ON DELETE RESTRICT, posted_at TIMESTAMP, posted_by UUID, {$audit},
                UNIQUE (source_type, source_id, kind), CHECK ((status = 'posted') = (number IS NOT NULL)))",
            'CREATE INDEX IF NOT EXISTS erp_journals_date_idx ON erp_journals (entry_date)',

            "CREATE TABLE IF NOT EXISTS erp_journal_lines (
                id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
                journal_id UUID NOT NULL REFERENCES erp_journals(id) ON DELETE CASCADE, position SMALLINT NOT NULL,
                account_id UUID NOT NULL REFERENCES erp_accounts(id) ON DELETE RESTRICT,
                debit NUMERIC(19,4) NOT NULL DEFAULT 0 CHECK (debit >= 0), credit NUMERIC(19,4) NOT NULL DEFAULT 0 CHECK (credit >= 0),
                description VARCHAR(255) NOT NULL DEFAULT '', contact_id UUID REFERENCES erp_contacts(id) ON DELETE RESTRICT, due_on DATE, {$audit},
                UNIQUE (journal_id, position), CHECK ((debit = 0) <> (credit = 0)))",
            'CREATE INDEX IF NOT EXISTS erp_journal_lines_account_idx ON erp_journal_lines (account_id)',
            'CREATE INDEX IF NOT EXISTS erp_journal_lines_contact_idx ON erp_journal_lines (contact_id) WHERE contact_id IS NOT NULL',

            // A match counts from settled_on until the day before ended_on
            "CREATE TABLE IF NOT EXISTS erp_settlements (
                id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
                debit_line_id UUID NOT NULL REFERENCES erp_journal_lines(id) ON DELETE RESTRICT, credit_line_id UUID NOT NULL REFERENCES erp_journal_lines(id) ON DELETE RESTRICT,
                amount NUMERIC(19,4) NOT NULL CHECK (amount > 0), settled_on DATE NOT NULL, ended_on DATE, {$audit})",
            'CREATE INDEX IF NOT EXISTS erp_settlements_debit_idx ON erp_settlements (debit_line_id)',
            'CREATE INDEX IF NOT EXISTS erp_settlements_credit_idx ON erp_settlements (credit_line_id)',

            // The database itself refuses to change posted journals or to post one that does not balance
            "CREATE OR REPLACE FUNCTION erp_guard_journal() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE balanced BOOLEAN;
            BEGIN
                IF current_setting('vertext.restoring', true) = 'on' THEN
                    IF TG_OP = 'DELETE' THEN RETURN OLD; END IF;
                    RETURN NEW;
                END IF;
                IF TG_OP = 'INSERT' THEN
                    IF NEW.status <> 'draft' THEN RAISE EXCEPTION 'A journal starts as a draft'; END IF;
                    RETURN NEW;
                END IF;
                IF OLD.status = 'posted' THEN RAISE EXCEPTION 'Posted journal % cannot be changed', OLD.number; END IF;
                IF TG_OP = 'DELETE' THEN RETURN OLD; END IF;
                IF NEW.status = 'posted' THEN
                    SELECT SUM(debit) = SUM(credit) INTO balanced FROM erp_journal_lines WHERE journal_id = NEW.id;
                    IF balanced IS NOT TRUE THEN RAISE EXCEPTION 'Journal % does not balance', NEW.number; END IF;
                END IF;
                RETURN NEW;
            END $$",
            'DROP TRIGGER IF EXISTS erp_journals_guard ON erp_journals',
            'CREATE TRIGGER erp_journals_guard BEFORE INSERT OR UPDATE OR DELETE ON erp_journals FOR EACH ROW EXECUTE FUNCTION erp_guard_journal()',
            "CREATE OR REPLACE FUNCTION erp_guard_journal_line() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE posted BOOLEAN;
            BEGIN
                IF current_setting('vertext.restoring', true) IS DISTINCT FROM 'on' THEN
                    IF TG_OP <> 'INSERT' THEN
                        SELECT status = 'posted' INTO posted FROM erp_journals WHERE id = OLD.journal_id FOR SHARE;
                        IF posted THEN RAISE EXCEPTION 'Lines of a posted journal cannot be changed'; END IF;
                    END IF;
                    IF TG_OP <> 'DELETE' THEN
                        SELECT status = 'posted' INTO posted FROM erp_journals WHERE id = NEW.journal_id FOR SHARE;
                        IF posted THEN RAISE EXCEPTION 'Lines of a posted journal cannot be changed'; END IF;
                    END IF;
                END IF;
                IF TG_OP = 'DELETE' THEN RETURN OLD; END IF;
                RETURN NEW;
            END $$",
            'DROP TRIGGER IF EXISTS erp_journal_lines_guard ON erp_journal_lines',
            'CREATE TRIGGER erp_journal_lines_guard BEFORE INSERT OR UPDATE OR DELETE ON erp_journal_lines FOR EACH ROW EXECUTE FUNCTION erp_guard_journal_line()',

            "INSERT INTO permissions (name, slug, description, module) VALUES
                ('ERP Accounting - View', 'erp.accounting.view', 'See journals, open items, accounts and reports', 'erp-accounting'),
                ('ERP Accounting - Draft', 'erp.accounting.draft', 'Prepare journals for someone else to post', 'erp-accounting'),
                ('ERP Accounting - Post', 'erp.accounting.post', 'Post and reverse journals, enter cash and bank payments, match open items', 'erp-accounting'),
                ('ERP Accounting - Accounts', 'erp.accounting.accounts', 'Change the chart of accounts and the default accounts', 'erp-accounting')
                ON CONFLICT (slug) DO NOTHING",
            "INSERT INTO role_permissions (role_id, permission_id)
                SELECT r.id, p.id FROM roles r, permissions p WHERE r.slug = 'administrator' AND p.module = 'erp-accounting' ON CONFLICT DO NOTHING",
        ] as $sql) {
            $db->query($sql);
            $db->execute();
        }
        Sequence::register($db, Ledger::SEQUENCE, 'Journals', 'JV/{YYYY}/{SEQ:5}', 'year');
        Roles::grant($db, 'erp-accounting');
    }

    /** Books have to be kept, so the module stays once something was posted. */
    public function canUninstall(Connection $db): ?string
    {
        $db->query("SELECT EXISTS (SELECT 1 FROM erp_journals WHERE status = 'posted') AS in_use");

        return $db->single()['in_use'] ? 'ERP Accounting cannot be uninstalled: it holds posted journals that have to be kept. Disable it instead.' : null;
    }

    public function uninstall(Connection $db): void
    {
        foreach ([
            'DROP TABLE IF EXISTS erp_settlements', 'DROP TABLE IF EXISTS erp_journal_lines', 'DROP TABLE IF EXISTS erp_journals',
            'DROP TABLE IF EXISTS erp_account_roles', 'DROP TABLE IF EXISTS erp_accounts',
            'DROP FUNCTION IF EXISTS erp_guard_journal_line()', 'DROP FUNCTION IF EXISTS erp_guard_journal()',
            "DELETE FROM role_permissions WHERE permission_id IN (SELECT id FROM permissions WHERE module = 'erp-accounting')",
            "DELETE FROM permissions WHERE module = 'erp-accounting'",
        ] as $sql) {
            $db->query($sql);
            $db->execute();
        }
        Sequence::remove($db, Ledger::SEQUENCE);
    }

    public function registerRoutes(\Core\Router $router): void
    {
        $c        = 'App\\Modules\\ErpAccounting\\Controllers\\Admin\\';
        $journals = $c . 'JournalsController';
        $accounts = $c . 'AccountsController';
        $cash     = $c . 'CashController';
        $items    = $c . 'ItemsController';
        $reports  = $c . 'ReportsController';
        $id       = '([a-f0-9\-]{36})';
        $base     = '/admin/erp/accounting';

        $router->get( $base,                               $journals, 'index');
        $router->get( "{$base}/journals/form",             $journals, 'form');
        $router->post("{$base}/journals/store",            $journals, 'store');
        $router->get( "{$base}/journals/{$id}",            $journals, 'show');
        $router->get( "{$base}/journals/{$id}/form",       $journals, 'form');
        $router->post("{$base}/journals/{$id}/update",     $journals, 'store');
        $router->post("{$base}/journals/{$id}/post",       $journals, 'post');
        $router->post("{$base}/journals/{$id}/delete",     $journals, 'delete');
        $router->get( "{$base}/journals/{$id}/reverse",    $journals, 'reverseForm');
        $router->post("{$base}/journals/{$id}/reverse",    $journals, 'reverse');

        $router->get( "{$base}/accounts",                  $accounts, 'index');
        $router->get( "{$base}/accounts/search",           $accounts, 'search');
        $router->get( "{$base}/accounts/form",             $accounts, 'form');
        $router->post("{$base}/accounts/store",            $accounts, 'store');
        $router->get( "{$base}/accounts/defaults",         $accounts, 'rolesForm');
        $router->post("{$base}/accounts/defaults",         $accounts, 'saveRoles');
        $router->get( "{$base}/accounts/chart",            $accounts, 'chartForm');
        $router->post("{$base}/accounts/chart",            $accounts, 'loadChart');
        $router->get( "{$base}/accounts/{$id}/form",       $accounts, 'form');
        $router->post("{$base}/accounts/{$id}/update",     $accounts, 'store');
        $router->post("{$base}/accounts/{$id}/delete",     $accounts, 'delete');

        $router->get( "{$base}/cash",                      $cash, 'index');
        $router->get( "{$base}/cash/(in|out|transfer)",    $cash, 'form');
        $router->post("{$base}/cash/(in|out|transfer)",    $cash, 'store');

        $router->get( "{$base}/(receivables|payables)",                 $items, 'index');
        $router->get( "{$base}/(receivables|payables)/{$id}",           $items, 'contact');
        $router->post("{$base}/(receivables|payables)/{$id}/match-all", $items, 'matchAll');
        $router->get( "{$base}/(receivables|payables)/{$id}/match",     $items, 'matchForm');
        $router->post("{$base}/(receivables|payables)/{$id}/match",     $items, 'match');
        $router->post("{$base}/matches/{$id}/undo",                     $items, 'undo');

        $router->get( "{$base}/reports",                                                              $reports, 'index');
        $router->get( "{$base}/reports/(trial-balance|ledger|profit-and-loss|balance-sheet)",         $reports, 'show');
    }
}
