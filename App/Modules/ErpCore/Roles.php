<?php

declare(strict_types=1);

namespace App\Modules\ErpCore;

use Core\Database\Connection;

/**
 * Ready-made roles for the usual jobs in a company.
 *
 * A role appears together with the module it is about, and receives its share of
 * every other ERP module when that is installed. After that it belongs to the
 * administrators: a right they take away, or a role they delete, does not return.
 */
final class Roles
{
    /** Role ids by slug, of the roles created here. Another role that happens to have the same name is left alone. */
    private const SETTING = 'erp_roles';

    /** What everyone in the ERP needs, including the own attendance, leave and payslips. */
    private const EVERYONE = ['dashboard.view', 'erp.view', 'erp.hr.self', 'erp.payroll.self'];

    /** Slug => name, description, the module it comes with, and its permissions, where "*" ends a prefix */
    public const ALL = [
        'erp-manager' => ['ERP Manager', 'Everything in the ERP, including settings, approvals and salaries', 'erp-core', ['erp.*']],
        'erp-sales' => ['ERP Sales', 'Customers, quotes and sales orders', 'erp-sales', [
            'erp.contacts.view', 'erp.contacts.manage', 'erp.inventory.view', 'erp.sales.view', 'erp.sales.orders',
        ]],
        'erp-purchasing' => ['ERP Purchasing', 'Suppliers, products and purchase orders', 'erp-purchasing', [
            'erp.contacts.view', 'erp.contacts.manage', 'erp.inventory.view', 'erp.inventory.products', 'erp.purchasing.view', 'erp.purchasing.orders',
        ]],
        'erp-warehouse' => ['ERP Warehouse', 'Stock, goods receipts and deliveries', 'erp-inventory', [
            'erp.inventory.view', 'erp.inventory.draft', 'erp.inventory.post', 'erp.purchasing.view', 'erp.purchasing.receive', 'erp.sales.view', 'erp.sales.deliver',
        ]],
        'erp-accountant' => ['ERP Accountant', 'Books, periods, invoices, bills and payments', 'erp-accounting', [
            'erp.periods', 'erp.accounting.*', 'erp.contacts.view', 'erp.contacts.manage', 'erp.inventory.view',
            'erp.purchasing.view', 'erp.purchasing.bills', 'erp.purchasing.pay', 'erp.sales.view', 'erp.sales.invoices', 'erp.sales.payments',
        ]],
        'erp-hr' => ['ERP HR', 'Employees, attendance, leave, and preparing payrolls', 'erp-hr', [
            'erp.hr.*', 'erp.payroll.view', 'erp.payroll.manage', 'erp.payroll.settings',
        ]],
    ];

    /** Called by every ERP module at the end of its installation, when its permissions exist. */
    public static function grant(Connection $db, string $module): void
    {
        $known = self::known($db);
        foreach (self::ALL as $slug => [$name, $description, $comesWith, $permissions]) {
            $isNew = false;
            if (!isset($known[$slug])) {
                if ($comesWith !== $module) {
                    continue;
                }
                $created = self::fetch($db, 'INSERT INTO roles (name, slug, description, is_system) VALUES (:name, :slug, :description, FALSE) ON CONFLICT DO NOTHING RETURNING id',
                    [':name' => $name, ':slug' => $slug, ':description' => $description]);
                if (!$created) {
                    continue; // the site has its own role of this name
                }
                $known[$slug] = $created['id'];
                $isNew        = true;
            }
            self::allow($db, $known[$slug], [...self::EVERYONE, ...$permissions], $isNew ? null : $module);
        }
        self::remember($db, $known);
    }

    /** Remove the roles nobody has, together with ERP Core. The others stay, without any ERP right. */
    public static function remove(Connection $db): void
    {
        $known = self::known($db);
        foreach ($known as $slug => $id) {
            if (self::fetch($db, 'DELETE FROM roles WHERE id = :id AND NOT EXISTS (SELECT 1 FROM user_roles WHERE role_id = roles.id) RETURNING id', [':id' => $id])
                || !self::fetch($db, 'SELECT id FROM roles WHERE id = :id', [':id' => $id])) {
                unset($known[$slug]);
            }
        }
        self::remember($db, $known);
    }

    /** @param ?string $module Only permissions of this module; null for all */
    private static function allow(Connection $db, string $roleId, array $permissions, ?string $module): void
    {
        $where = [];
        $binds = [':role' => $roleId];
        foreach ($permissions as $i => $slug) {
            $where[]         = str_ends_with($slug, '*') ? "p.slug LIKE :p{$i}" : "p.slug = :p{$i}";
            $binds[":p{$i}"] = str_ends_with($slug, '*') ? substr($slug, 0, -1) . '%' : $slug;
        }
        $sql = 'INSERT INTO role_permissions (role_id, permission_id) SELECT r.id, p.id FROM roles r, permissions p WHERE r.id = :role AND (' . implode(' OR ', $where) . ')';
        if ($module !== null) {
            $sql               .= ' AND p.module = :module';
            $binds[':module']   = $module;
        }
        $db->query($sql . ' ON CONFLICT DO NOTHING');
        $db->arrayBind($binds);
        $db->execute();
    }

    /** @return array<string, string> Slug => role id */
    private static function known(Connection $db): array
    {
        return (array) json_decode(self::fetch($db, 'SELECT value FROM settings WHERE key = :key', [':key' => self::SETTING])['value'] ?? '[]', true);
    }

    private static function remember(Connection $db, array $known): void
    {
        $db->query($known === []
            ? 'DELETE FROM settings WHERE key = :key'
            : "INSERT INTO settings (key, value, type, grp, label) VALUES (:key, :value, 'json', 'erp-core', 'Ready-made roles') ON CONFLICT (key) DO UPDATE SET value = EXCLUDED.value");
        $db->arrayBind([':key' => self::SETTING] + ($known === [] ? [] : [':value' => json_encode($known)]));
        $db->execute();
    }

    private static function fetch(Connection $db, string $sql, array $binds): ?array
    {
        $db->query($sql);
        $db->arrayBind($binds);

        return $db->single() ?: null;
    }
}
