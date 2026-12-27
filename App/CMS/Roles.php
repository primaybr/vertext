<?php

declare(strict_types=1);

namespace App\CMS;

use Core\Database\Connection;

/**
 * Ready-made roles for the usual jobs, declared under "roles" in the module.json files.
 *
 * A role appears together with the module that declares it. When it names permissions of
 * other modules, it receives them as those are installed. After that it belongs to the
 * administrators: a right they take away, or a role they delete, does not return.
 */
class Roles
{
    /**
     * Role ids by slug, of the roles created here. Another role that happens to have the same name is left alone.
     * The key is from the time when only the ERP had such roles.
     */
    private const SETTING = 'erp_roles';

    /**
     * Called by a module at the end of its installation, when its permissions exist, and by an update that adds some.
     *
     * @param ?list<string> $new After an update: the permissions it added. Roles that exist receive only these, so that a right someone took away does not return
     */
    public static function grant(Connection $db, string $module, ?array $new = null): void
    {
        $known = self::known($db);
        foreach (ModuleManager::declaredRoles() as $slug => ['label' => $name, 'description' => $description, 'module' => $comesWith, 'permissions' => $permissions]) {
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
            self::allow($db, $known[$slug], $permissions, $isNew ? null : $module, $isNew ? null : $new);
        }
        self::remember($db, $known);
    }

    /**
     * Remove the roles nobody has. The others stay, without the rights of the modules that are gone.
     *
     * @param string $modules Beginning of the slugs of the modules whose roles leave
     */
    public static function remove(Connection $db, string $modules): void
    {
        $known    = self::known($db);
        $declared = ModuleManager::declaredRoles();
        foreach ($known as $slug => $id) {
            if (!str_starts_with($declared[$slug]['module'] ?? $slug, $modules)) {
                continue;
            }
            if (self::fetch($db, 'DELETE FROM roles WHERE id = :id AND NOT EXISTS (SELECT 1 FROM user_roles WHERE role_id = roles.id) RETURNING id', [':id' => $id])
                || !self::fetch($db, 'SELECT id FROM roles WHERE id = :id', [':id' => $id])) {
                unset($known[$slug]);
            }
        }
        self::remember($db, $known);
    }

    /**
     * @param ?string       $module Only permissions of this module; null for all
     * @param ?list<string> $only   Only these permissions; null for all
     */
    private static function allow(Connection $db, string $roleId, array $permissions, ?string $module, ?array $only): void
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
        if ($only !== null) {
            $sql           .= ' AND p.slug = ANY(CAST(:only AS TEXT[]))';
            $binds[':only'] = '{' . implode(',', $only) . '}';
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
            : "INSERT INTO settings (key, value, type, grp, label) VALUES (:key, :value, 'json', 'general', 'Ready-made roles') ON CONFLICT (key) DO UPDATE SET value = EXCLUDED.value");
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
