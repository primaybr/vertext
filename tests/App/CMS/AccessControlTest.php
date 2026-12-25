<?php

declare(strict_types=1);

namespace Tests\App\CMS;

use App\CMS\Auth;
use App\CMS\ClientIp;
use App\CMS\Publication;
use App\CMS\RoleGuard;
use App\CMS\SiteAuth;
use Core\Model;
use Tests\App\Support\DatabaseTestCase;

/** Account status, role assignment, and client address checks behind every admin request. */
final class AccessControlTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        (new \App\Modules\Members\Module())->install((new Model('settings'))->db);
        $this->ensureRolesSeeded();
        $this->truncate(['site_users']);
        // Not truncate(): its CASCADE would also empty roles and permissions
        (new Model('users'))->whereRaw('id IS NOT NULL', [])->delete();
        (new Model('roles'))->whereIn(['slug' => ['user-admin', 'role-admin', 'stronger']])->delete();
        $_SESSION = [];
        Auth::forgetConfirmation();
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
        Auth::forgetConfirmation();
        putenv('TRUSTED_PROXIES');
        parent::tearDown();
    }

    public function testDeactivatedAdminIsLoggedOutOnTheNextRequest(): void
    {
        $id = $this->seedAdminUser();
        $this->signIn($id);
        $this->assertTrue(Auth::check());

        (new Model('users'))->where('id', $id)->update(['status' => 'inactive']);
        Auth::forgetConfirmation(); // what the start of a new request does
        $this->assertFalse(Auth::check());
    }

    public function testDeletedAdminIsLoggedOutOnTheNextRequest(): void
    {
        $id = $this->seedAdminUser();
        (new Model('users'))->where('id', $id)->update(['deleted_at' => date('Y-m-d H:i:s')]);
        $this->signIn($id);

        $this->assertFalse(Auth::check());
    }

    public function testRoleChangesApplyWithoutANewLogin(): void
    {
        $id = $this->seedAdminUser();
        $this->signIn($id);
        $this->assertTrue(Auth::can('users.update'));

        (new Model('user_roles'))->withoutTimestamps()->where('user_id', $id)->delete();
        Auth::forgetConfirmation();

        $this->assertTrue(Auth::check());
        $this->assertFalse(Auth::hasRole('administrator'));
        $this->assertFalse(Auth::can('users.update'));
    }

    public function testSuspendedMemberIsLoggedOut(): void
    {
        (new Model('site_users'))->save([
            'name' => 'M', 'email' => 'm@example.test', 'password' => 'x', 'status' => 'suspended',
        ]);
        $_SESSION['site_user_id'] = (string) (new Model('site_users'))->where('email', 'm@example.test')->get(1)['id'];

        $this->assertFalse(SiteAuth::check());
    }

    public function testOnlyAnAdministratorCanHandOutTheAdministratorRole(): void
    {
        $adminRole = $this->roleId('administrator');
        $userAdmin = $this->seedRole('user-admin', ['users.create', 'users.update']);
        $editor    = $this->seedUserWithRole('staff@example.test', $userAdmin);
        $adminId   = $this->seedAdminUser();

        $this->signIn($editor);
        $this->assertNotNull(RoleGuard::userSaveError($editor, [$userAdmin, $adminRole], 'active'), 'promoting oneself');
        $this->assertNotNull(RoleGuard::userSaveError(null, [$adminRole], 'active'), 'creating an administrator');
        $this->assertNotNull(RoleGuard::userSaveError($adminId, [$adminRole], 'active'), 'editing an administrator');
        $this->assertNotNull(RoleGuard::userRemoveError($adminId), 'deleting an administrator');
        $this->assertNotNull(RoleGuard::userSaveError(null, [$this->seedRole('stronger', ['settings.manage'])], 'active'));
        $this->assertNull(RoleGuard::userSaveError(null, [$userAdmin], 'active'), 'a role within their own rights');

        $this->signIn($adminId);
        $this->assertNull(RoleGuard::userSaveError($editor, [$adminRole], 'active'));
    }

    public function testTheLastActiveAdministratorCannotBeRemoved(): void
    {
        $adminRole = $this->roleId('administrator');
        $first     = $this->seedAdminUser('one@example.test');
        $this->signIn($first);

        $this->assertNotNull(RoleGuard::userSaveError($first, [], 'active'));
        $this->assertNotNull(RoleGuard::userSaveError($first, [$adminRole], 'inactive'));
        $this->assertNotNull(RoleGuard::userRemoveError($first));
        $this->assertNull(RoleGuard::userSaveError($first, [$adminRole], 'active'));

        $this->seedAdminUser('two@example.test');
        $this->assertNull(RoleGuard::userRemoveError($first));
        $this->assertNull(RoleGuard::userSaveError($first, [], 'active'));
    }

    public function testRolesCannotGrantPermissionsTheEditorLacks(): void
    {
        $roleAdmin = $this->seedRole('role-admin', ['roles.manage']);
        $this->signIn($this->seedUserWithRole('r@example.test', $roleAdmin));

        $this->assertNull(RoleGuard::roleSaveError(null, [$this->permissionId('roles.manage')]));
        $this->assertNotNull(RoleGuard::roleSaveError(null, [$this->permissionId('settings.manage')]));
        $this->assertNotNull(RoleGuard::roleSaveError($this->roleId('administrator'), []));
    }

    public function testPublishingNeedsItsOwnPermission(): void
    {
        $schedule = ['title' => 'T', 'published_at' => '2026-01-01', 'expire_at' => null];

        $this->signIn($this->seedUserWithRole('writer@example.test', $this->seedRole('writer', ['posts.create', 'posts.edit'])));
        $this->assertTrue(Publication::mayChange('posts.publish', null, 'draft'));
        $this->assertTrue(Publication::mayChange('posts.publish', 'published', 'published'), 'correcting a live post');
        $this->assertFalse(Publication::mayChange('posts.publish', null, 'published'));
        $this->assertFalse(Publication::mayChange('posts.publish', 'draft', 'scheduled'));
        $this->assertFalse(Publication::mayChange('posts.publish', 'published', 'draft'), 'taking a live post down');
        $this->assertSame(['title' => 'T'], Publication::keepSchedule('posts.publish', 'published', $schedule));
        $this->assertSame($schedule, Publication::keepSchedule('posts.publish', 'draft', $schedule));

        $this->signIn($this->seedUserWithRole('chief@example.test', $this->seedRole('chief', ['posts.publish'])));
        $this->assertTrue(Publication::mayChange('posts.publish', 'draft', 'published'));
        $this->assertSame($schedule, Publication::keepSchedule('posts.publish', 'published', $schedule));
    }

    public function testForwardedAddressIsUsedOnlyWhenAProxySentIt(): void
    {
        $this->assertSame('203.0.113.9', ClientIp::get([
            'REMOTE_ADDR' => '203.0.113.9', 'HTTP_X_FORWARDED_FOR' => '1.2.3.4', 'HTTP_CF_CONNECTING_IP' => '1.2.3.4',
        ]), 'a direct visitor cannot choose an address');

        $this->assertSame('203.0.113.9', ClientIp::get([
            'REMOTE_ADDR' => '10.0.0.2', 'HTTP_X_FORWARDED_FOR' => '1.2.3.4, 203.0.113.9',
        ]), 'entries left of the real client are forged');

        $this->assertSame('10.0.0.2', ClientIp::get(['REMOTE_ADDR' => '10.0.0.2', 'HTTP_X_FORWARDED_FOR' => 'garbage']));

        putenv('TRUSTED_PROXIES=198.51.100.0/24');
        $this->assertSame('203.0.113.9', ClientIp::get([
            'REMOTE_ADDR' => '198.51.100.7', 'HTTP_X_FORWARDED_FOR' => '203.0.113.9',
        ]));
        $this->assertSame('10.0.0.2', ClientIp::get([
            'REMOTE_ADDR' => '10.0.0.2', 'HTTP_X_FORWARDED_FOR' => '203.0.113.9',
        ]), 'a configured list replaces the default ranges');
    }

    public function testAuditPermissionBelongsToAdministrators(): void
    {
        $count = (new Model('role_permissions'))->withoutTimestamps()
            ->where('role_id', $this->roleId('administrator'))
            ->where('permission_id', $this->permissionId('audit.view'))
            ->totalRows();
        $this->assertSame(1, (int) $count);
    }

    private function signIn(string $userId): void
    {
        Auth::forgetConfirmation();
        $_SESSION = [
            'admin_user_id'     => $userId,
            'admin_user'        => ['id' => $userId],
            'admin_roles'       => [],
            'admin_permissions' => [],
        ];
        Auth::check();
    }

    private function roleId(string $slug): string
    {
        return (string) (new Model('roles'))->where('slug', $slug)->get(1)['id'];
    }

    private function permissionId(string $slug): string
    {
        return (string) (new Model('permissions'))->where('slug', $slug)->get(1)['id'];
    }

    private function seedRole(string $slug, array $permissions): string
    {
        (new Model('roles'))->save(['name' => $slug, 'slug' => $slug]);
        $roleId = $this->roleId($slug);
        foreach ($permissions as $permission) {
            (new Model('role_permissions'))->withoutTimestamps()->ignoreDuplicate()->save([
                'role_id' => $roleId, 'permission_id' => $this->permissionId($permission),
            ]);
        }

        return $roleId;
    }

    private function seedUserWithRole(string $email, string $roleId): string
    {
        (new Model('users'))->save(['name' => 'Staff', 'email' => $email, 'password' => 'x', 'status' => 'active']);
        $id = (string) (new Model('users'))->where('email', $email)->get(1)['id'];
        (new Model('user_roles'))->withoutTimestamps()->ignoreDuplicate()->save(['user_id' => $id, 'role_id' => $roleId]);

        return $id;
    }
}
