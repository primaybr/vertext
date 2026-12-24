<?php

declare(strict_types=1);

namespace App\CMS;

use Core\Model;

/**
 * Decides whether the signed-in user may change someone's account or a role.
 *
 * Holding users.update or roles.manage must not be a way to gain rights the
 * holder does not already have, and the site must always keep one working
 * administrator. Every method returns an error message, or null when allowed.
 */
final class RoleGuard
{
    public const ADMIN_ROLE = 'administrator';

    /**
     * Check creating ($targetId null) or updating a user.
     *
     * @param list<string> $newRoleIds
     */
    public static function userSaveError(?string $targetId, array $newRoleIds, string $newStatus): ?string
    {
        if (!in_array($newStatus, ['active', 'inactive', 'banned'], true)) {
            return 'Invalid status.';
        }

        $newRoleIds   = array_values(array_unique(array_map('strval', $newRoleIds)));
        $currentRoles = $targetId === null ? [] : self::roleIdsOf($targetId);
        $adminRoleId  = self::adminRoleId();

        if (!Auth::hasRole(self::ADMIN_ROLE)) {
            if (in_array($adminRoleId, $currentRoles, true)) {
                return 'Only an administrator can change an administrator account.';
            }
            foreach (array_diff($newRoleIds, $currentRoles) as $roleId) {
                if ($roleId === $adminRoleId || !self::holdsAll(self::permissionSlugsOf($roleId))) {
                    return 'You cannot assign a role that has more permissions than your own.';
                }
            }
        }

        $staysAdmin = $newStatus === 'active' && in_array($adminRoleId, $newRoleIds, true);
        if ($targetId !== null && !$staysAdmin && self::isLastAdmin($targetId)) {
            return 'This is the last active administrator. Give another active user the Administrator role first.';
        }

        return null;
    }

    /** Check deleting a user, or signing them out everywhere. */
    public static function userRemoveError(string $targetId, bool $deleting = true): ?string
    {
        if (!Auth::hasRole(self::ADMIN_ROLE) && in_array(self::adminRoleId(), self::roleIdsOf($targetId), true)) {
            return 'Only an administrator can change an administrator account.';
        }
        if ($deleting && self::isLastAdmin($targetId)) {
            return 'This is the last active administrator and cannot be deleted.';
        }

        return null;
    }

    /**
     * Check creating ($roleId null) or updating a role's permissions.
     *
     * @param list<string> $newPermissionIds
     */
    public static function roleSaveError(?string $roleId, array $newPermissionIds): ?string
    {
        if (Auth::hasRole(self::ADMIN_ROLE)) {
            return null;
        }
        if ($roleId !== null && $roleId === self::adminRoleId()) {
            return 'Only an administrator can change the Administrator role.';
        }

        $current = $roleId === null ? [] : array_map('strval', array_column(
            (new Model('role_permissions'))->withoutTimestamps()->where('role_id', $roleId)->get() ?: [],
            'permission_id'
        ));
        $added = array_flip(array_diff(array_map('strval', $newPermissionIds), $current));
        if ($added === []) {
            return null;
        }

        foreach ((new Model('permissions'))->select('id, slug')->get() ?: [] as $permission) {
            if (isset($added[(string) $permission['id']]) && !Auth::can((string) $permission['slug'])) {
                return 'You cannot grant a permission that you do not have.';
            }
        }

        return null;
    }

    /** True when $userId is an active administrator and no other one exists. */
    public static function isLastAdmin(string $userId): bool
    {
        $rows = (new Model('users'))
            ->select('users.id')
            ->join('user_roles', 'user_roles.user_id = users.id', 'INNER')
            ->join('roles', 'roles.id = user_roles.role_id', 'INNER')
            ->where('roles.slug', self::ADMIN_ROLE)
            ->where('users.status', 'active')
            ->whereNull('users.deleted_at')
            ->get() ?: [];
        $ids = array_map('strval', array_column($rows, 'id'));

        return in_array($userId, $ids, true) && count($ids) === 1;
    }

    private static function adminRoleId(): string
    {
        $row = (new Model('roles'))->select('id')->where('slug', self::ADMIN_ROLE)->get(1);

        return (string) ($row['id'] ?? '');
    }

    /** @return list<string> */
    private static function roleIdsOf(string $userId): array
    {
        $rows = (new Model('user_roles'))->withoutTimestamps()->where('user_id', $userId)->get() ?: [];

        return array_map('strval', array_column($rows, 'role_id'));
    }

    /** @return list<string> */
    private static function permissionSlugsOf(string $roleId): array
    {
        $rows = (new Model('permissions'))
            ->select('permissions.slug')
            ->join('role_permissions', 'role_permissions.permission_id = permissions.id', 'INNER')
            ->where('role_permissions.role_id', $roleId)
            ->get() ?: [];

        return array_column($rows, 'slug');
    }

    /** @param list<string> $slugs */
    private static function holdsAll(array $slugs): bool
    {
        foreach ($slugs as $slug) {
            if (!Auth::can($slug)) {
                return false;
            }
        }

        return true;
    }
}
