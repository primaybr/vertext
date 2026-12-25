<?php

declare(strict_types=1);

namespace App\Modules\ErpHr;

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
        $audit = self::AUDIT;
        foreach ([
            "CREATE TABLE IF NOT EXISTS erp_departments (
                id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
                code VARCHAR(20) NOT NULL, name VARCHAR(100) NOT NULL, {$audit})",
            'CREATE UNIQUE INDEX IF NOT EXISTS erp_departments_code_uidx ON erp_departments (code) WHERE deleted_at IS NULL',

            // national_id, tax_number and bank_account are sealed by App\CMS\Vault
            "CREATE TABLE IF NOT EXISTS erp_employees (
                id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
                number VARCHAR(40) NOT NULL UNIQUE, name VARCHAR(200) NOT NULL,
                user_id UUID REFERENCES users(id) ON DELETE SET NULL,
                department_id UUID REFERENCES erp_departments(id) ON DELETE RESTRICT,
                manager_id UUID REFERENCES erp_employees(id) ON DELETE SET NULL,
                job_title VARCHAR(120) NOT NULL DEFAULT '', email VARCHAR(180) NOT NULL DEFAULT '', phone VARCHAR(50) NOT NULL DEFAULT '',
                work_days VARCHAR(7) NOT NULL DEFAULT '', joined_on DATE NOT NULL, left_on DATE, leaving_reason VARCHAR(255) NOT NULL DEFAULT '',
                birth_date DATE, address TEXT NOT NULL DEFAULT '', emergency_contact VARCHAR(255) NOT NULL DEFAULT '',
                national_id TEXT NOT NULL DEFAULT '', tax_number TEXT NOT NULL DEFAULT '',
                bank_name VARCHAR(100) NOT NULL DEFAULT '', bank_holder VARCHAR(200) NOT NULL DEFAULT '', bank_account TEXT NOT NULL DEFAULT '',
                notes TEXT NOT NULL DEFAULT '', paid_until DATE, closed_until DATE, {$audit}, CHECK (left_on >= joined_on))",
            'CREATE UNIQUE INDEX IF NOT EXISTS erp_employees_user_uidx ON erp_employees (user_id) WHERE deleted_at IS NULL AND user_id IS NOT NULL',
            'CREATE INDEX IF NOT EXISTS erp_employees_name_idx ON erp_employees (name) WHERE deleted_at IS NULL',

            "CREATE TABLE IF NOT EXISTS erp_contracts (
                id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
                employee_id UUID NOT NULL REFERENCES erp_employees(id) ON DELETE RESTRICT,
                type VARCHAR(12) NOT NULL CHECK (type IN ('permanent', 'fixed', 'probation', 'intern', 'casual')),
                starts_on DATE NOT NULL, ends_on DATE CHECK (ends_on >= starts_on),
                salary NUMERIC(19,4) CHECK (salary >= 0), salary_per VARCHAR(5) NOT NULL DEFAULT 'month' CHECK (salary_per IN ('month', 'day', 'hour')),
                note VARCHAR(500) NOT NULL DEFAULT '', {$audit}, UNIQUE (employee_id, starts_on))",

            "CREATE TABLE IF NOT EXISTS erp_holidays (
                id UUID PRIMARY KEY DEFAULT gen_random_uuid(), holiday_on DATE NOT NULL UNIQUE, name VARCHAR(100) NOT NULL, {$audit})",

            "CREATE TABLE IF NOT EXISTS erp_attendance (
                id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
                employee_id UUID NOT NULL REFERENCES erp_employees(id) ON DELETE RESTRICT, work_date DATE NOT NULL,
                status VARCHAR(10) NOT NULL CHECK (status IN ('present', 'absent')),
                clock_in TIMESTAMP, clock_out TIMESTAMP CHECK (clock_out > clock_in), break_minutes SMALLINT NOT NULL DEFAULT 0 CHECK (break_minutes >= 0),
                minutes INT CHECK (minutes >= 0), source VARCHAR(10) NOT NULL DEFAULT 'manual', note VARCHAR(255) NOT NULL DEFAULT '', {$audit},
                UNIQUE (employee_id, work_date))",
            'CREATE INDEX IF NOT EXISTS erp_attendance_date_idx ON erp_attendance (work_date)',

            "CREATE TABLE IF NOT EXISTS erp_leave_types (
                id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
                code VARCHAR(20) NOT NULL, name VARCHAR(100) NOT NULL, is_paid BOOLEAN NOT NULL DEFAULT TRUE, needs_approval BOOLEAN NOT NULL DEFAULT TRUE,
                days_per_year NUMERIC(5,1) CHECK (days_per_year >= 0), {$audit})",
            'CREATE UNIQUE INDEX IF NOT EXISTS erp_leave_types_code_uidx ON erp_leave_types (code) WHERE deleted_at IS NULL',

            "CREATE TABLE IF NOT EXISTS erp_leave_adjustments (
                id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
                employee_id UUID NOT NULL REFERENCES erp_employees(id) ON DELETE RESTRICT, type_id UUID NOT NULL REFERENCES erp_leave_types(id) ON DELETE RESTRICT,
                year SMALLINT NOT NULL, days NUMERIC(5,1) NOT NULL CHECK (days <> 0), reason VARCHAR(255) NOT NULL, {$audit})",
            'CREATE INDEX IF NOT EXISTS erp_leave_adjustments_idx ON erp_leave_adjustments (employee_id, year)',

            "CREATE TABLE IF NOT EXISTS erp_leaves (
                id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
                employee_id UUID NOT NULL REFERENCES erp_employees(id) ON DELETE RESTRICT, type_id UUID NOT NULL REFERENCES erp_leave_types(id) ON DELETE RESTRICT,
                starts_on DATE NOT NULL, ends_on DATE NOT NULL CHECK (ends_on >= starts_on), is_half BOOLEAN NOT NULL DEFAULT FALSE CHECK (NOT is_half OR starts_on = ends_on),
                days NUMERIC(5,1) NOT NULL CHECK (days > 0), reason VARCHAR(500) NOT NULL DEFAULT '',
                status VARCHAR(10) NOT NULL DEFAULT 'pending' CHECK (status IN ('pending', 'approved', 'rejected', 'cancelled')), {$audit})",
            'CREATE INDEX IF NOT EXISTS erp_leaves_employee_idx ON erp_leaves (employee_id, starts_on)',
            'CREATE INDEX IF NOT EXISTS erp_leaves_dates_idx ON erp_leaves (starts_on, ends_on)',

            // A start that can be changed under HR Setup
            "INSERT INTO erp_leave_types (code, name, is_paid, needs_approval, days_per_year)
                SELECT * FROM (VALUES ('ANNUAL', 'Annual leave', TRUE, TRUE, 12), ('SICK', 'Sick leave', TRUE, TRUE, NULL), ('UNPAID', 'Unpaid leave', FALSE, TRUE, NULL)) AS v
                WHERE NOT EXISTS (SELECT 1 FROM erp_leave_types)",
            "INSERT INTO settings (key, value, type, grp, label) VALUES ('" . WorkDays::SETTING . "', '12345', 'text', 'erp-hr', 'Working days') ON CONFLICT (key) DO NOTHING",
            "INSERT INTO permissions (name, slug, description, module) VALUES
                ('ERP HR - View', 'erp.hr.view', 'See employees, attendance and leave', 'erp-hr'),
                ('ERP HR - Manage', 'erp.hr.manage', 'Add, change and delete employees and contracts', 'erp-hr'),
                ('ERP HR - Private data', 'erp.hr.private', 'See and change national ID, tax number, bank account, address and birth date', 'erp-hr'),
                ('ERP HR - Salary', 'erp.hr.salary', 'See and change salaries', 'erp-hr'),
                ('ERP HR - Attendance', 'erp.hr.attendance', 'Enter and correct attendance', 'erp-hr'),
                ('ERP HR - Leave', 'erp.hr.leave', 'Enter and cancel leave for everyone, and adjust quotas', 'erp-hr'),
                ('ERP HR - Approve leave', 'erp.hr.leave_approve', 'Approve or reject leave', 'erp-hr'),
                ('ERP HR - My time', 'erp.hr.self', 'Clock in and out and ask for leave for oneself', 'erp-hr'),
                ('ERP HR - Setup', 'erp.hr.settings', 'Change departments, working days, holidays and leave types', 'erp-hr')
                ON CONFLICT (slug) DO NOTHING",
            "INSERT INTO role_permissions (role_id, permission_id)
                SELECT r.id, p.id FROM roles r, permissions p WHERE r.slug = 'administrator' AND p.module = 'erp-hr' ON CONFLICT DO NOTHING",
        ] as $sql) {
            $db->query($sql);
            $db->execute();
        }
        Sequence::register($db, Employees::SEQUENCE, 'Employees', 'E{SEQ:4}', 'never');
        Roles::grant($db, 'erp-hr');
    }

    public function upgrade(Connection $db, string $fromVersion): void
    {
        $db->query('ALTER TABLE erp_employees ADD COLUMN IF NOT EXISTS paid_until DATE, ADD COLUMN IF NOT EXISTS closed_until DATE');
        $db->execute();
    }

    public function canUninstall(Connection $db): ?string
    {
        $db->query('SELECT EXISTS (SELECT 1 FROM erp_contracts) OR EXISTS (SELECT 1 FROM erp_attendance) OR EXISTS (SELECT 1 FROM erp_leaves) AS in_use');

        return $db->single()['in_use'] ? 'ERP HR cannot be uninstalled: it holds contracts, attendance or leave that have to be kept. Disable it instead.' : null;
    }

    public function uninstall(Connection $db): void
    {
        foreach (['erp_leaves', 'erp_leave_adjustments', 'erp_leave_types', 'erp_attendance', 'erp_holidays', 'erp_contracts', 'erp_employees', 'erp_departments'] as $table) {
            $db->query("DROP TABLE IF EXISTS {$table}");
            $db->execute();
        }
        foreach ([
            "DELETE FROM settings WHERE grp = 'erp-hr'",
            "DELETE FROM role_permissions WHERE permission_id IN (SELECT id FROM permissions WHERE module = 'erp-hr')",
            "DELETE FROM permissions WHERE module = 'erp-hr'",
        ] as $sql) {
            $db->query($sql);
            $db->execute();
        }
        Sequence::remove($db, Employees::SEQUENCE);
    }

    public function registerRoutes(\Core\Router $router): void
    {
        $at   = static fn(string $name): string => "App\\Modules\\ErpHr\\Controllers\\Admin\\{$name}Controller";
        $id   = '([a-f0-9\-]{36})';
        $base = '/admin/erp/hr';

        $router->get( $base,                          $at('Employees'), 'index');
        $router->get( "{$base}/search",               $at('Employees'), 'search');
        $router->get( "{$base}/form",                 $at('Employees'), 'form');
        $router->post("{$base}/store",                $at('Employees'), 'store');
        $router->get( "{$base}/employees/{$id}",         $at('Employees'), 'show');
        $router->get( "{$base}/employees/{$id}/form",    $at('Employees'), 'form');
        $router->post("{$base}/employees/{$id}/update",  $at('Employees'), 'store');
        $router->post("{$base}/employees/{$id}/delete",  $at('Employees'), 'delete');
        $router->get( "{$base}/employees/{$id}/private", $at('Employees'), 'privateForm');
        $router->post("{$base}/employees/{$id}/private", $at('Employees'), 'savePrivate');
        $router->get( "{$base}/employees/{$id}/leaving", $at('Employees'), 'leavingForm');
        $router->post("{$base}/employees/{$id}/leaving", $at('Employees'), 'saveLeaving');
        $router->post("{$base}/employees/{$id}/stay",    $at('Employees'), 'stay');

        $router->get( "{$base}/employees/{$id}/contracts/form",         $at('Contracts'), 'form');
        $router->post("{$base}/employees/{$id}/contracts/store",        $at('Contracts'), 'store');
        $router->get( "{$base}/employees/{$id}/contracts/{$id}/form",   $at('Contracts'), 'form');
        $router->post("{$base}/employees/{$id}/contracts/{$id}/update", $at('Contracts'), 'store');
        $router->post("{$base}/employees/{$id}/contracts/{$id}/delete", $at('Contracts'), 'delete');

        $router->get( "{$base}/attendance",              $at('Attendance'), 'index');
        $router->get( "{$base}/attendance/month",        $at('Attendance'), 'month');
        $router->get( "{$base}/attendance/month/export", $at('Attendance'), 'export');
        $router->get( "{$base}/attendance/fill",         $at('Attendance'), 'fillForm');
        $router->post("{$base}/attendance/fill",         $at('Attendance'), 'fill');
        $router->get( "{$base}/attendance/{$id}/form",   $at('Attendance'), 'form');
        $router->post("{$base}/attendance/{$id}/save",   $at('Attendance'), 'save');
        $router->post("{$base}/attendance/{$id}/clear",  $at('Attendance'), 'clear');

        $router->get( "{$base}/leave",               $at('Leave'), 'index');
        $router->get( "{$base}/leave/form",          $at('Leave'), 'form');
        $router->post("{$base}/leave/store",         $at('Leave'), 'store');
        $router->post("{$base}/leave/{$id}/cancel",  $at('Leave'), 'cancel');
        $router->get( "{$base}/employees/{$id}/quota", $at('Leave'), 'quotaForm');
        $router->post("{$base}/employees/{$id}/quota", $at('Leave'), 'saveQuota');

        $router->get( "{$base}/me",                    $at('Self'), 'index');
        $router->post("{$base}/me/clock",              $at('Self'), 'clock');
        $router->get( "{$base}/me/leave",              $at('Self'), 'leaveForm');
        $router->post("{$base}/me/leave",              $at('Self'), 'requestLeave');
        $router->post("{$base}/me/leave/{$id}/cancel", $at('Self'), 'cancelLeave');

        $router->get( "{$base}/setup",           $at('Setup'), 'index');
        $router->get( "{$base}/setup/work-days", $at('Setup'), 'workDaysForm');
        $router->post("{$base}/setup/work-days", $at('Setup'), 'saveWorkDays');
        foreach (['departments' => 'department', 'holidays' => 'holiday', 'leave-types' => 'type'] as $path => $name) {
            $router->get( "{$base}/setup/{$path}/form",         $at('Setup'), "{$name}Form");
            $router->post("{$base}/setup/{$path}/store",        $at('Setup'), 'save' . ucfirst($name));
            $router->get( "{$base}/setup/{$path}/{$id}/form",   $at('Setup'), "{$name}Form");
            $router->post("{$base}/setup/{$path}/{$id}/update", $at('Setup'), 'save' . ucfirst($name));
            $router->post("{$base}/setup/{$path}/{$id}/delete", $at('Setup'), 'delete' . ucfirst($name));
        }
    }
}
