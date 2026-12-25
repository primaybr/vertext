<?php

declare(strict_types=1);

namespace Tests\App\Modules\Members;

use App\CMS\PasswordResetHelper;
use App\CMS\Site;
use App\CMS\SiteAuth;
use App\Modules\Members\PasswordReset;
use Core\Model;
use Core\Security\Password;
use Tests\App\Support\DatabaseTestCase;

final class PasswordResetTest extends DatabaseTestCase
{
    private string $member;

    protected function setUp(): void
    {
        parent::setUp();
        (new \App\Modules\Members\Module())->install((new Model('settings'))->db);
        $this->truncate(['site_users', 'jobs']);
        $_SESSION     = [];
        $this->member = $this->member('m@example.test');
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
        parent::tearDown();
    }

    public function testOnlyActiveMembersGetAnEmailAndTheTokenIsNotStored(): void
    {
        $this->member('pending@example.test', 'pending');
        foreach (['M@example.test', 'pending@example.test', 'nobody@example.test'] as $email) {
            PasswordReset::request($email);
        }

        $jobs = (new Model('jobs'))->where('type', 'members.password-reset')->get();
        $this->assertCount(1, $jobs);
        $this->assertSame(['member_id' => $this->member], json_decode($jobs[0]['payload'], true));
    }

    public function testNoLinkIsSentWithoutAConfiguredSiteUrl(): void
    {
        (new Model('settings'))->where('key', 'site_url')->delete();
        $_SERVER['HTTP_HOST'] = 'attacker.test';

        try {
            $this->assertSame('http://attacker.test/sub', Site::url('/sub/'));
            $this->assertSame('https://stored.test', Site::url('https://stored.test/'));
            $this->expectExceptionMessage('Set the Site URL');
            PasswordReset::sendEmail(['member_id' => $this->member]);
        } finally {
            unset($_SERVER['HTTP_HOST']);
        }
    }

    public function testALinkWorksOnceAndEndsOtherSessions(): void
    {
        SiteAuth::login((new Model('site_users'))->where('id', $this->member)->get(1));
        $this->newRequest();
        $this->assertTrue(SiteAuth::check());

        $token = PasswordResetHelper::createToken('member:' . $this->member);
        $this->assertTrue(PasswordReset::complete($token, 'a-new-password'));
        $this->assertFalse(PasswordReset::complete($token, 'another-password'));

        $this->assertNotNull(SiteAuth::attempt('m@example.test', 'a-new-password'));
        $this->newRequest();
        $this->assertFalse(SiteAuth::check(), 'the session from before the reset is over');
    }

    public function testMemberAndAdminLinksAreNotInterchangeable(): void
    {
        $admin = PasswordResetHelper::createToken('m@example.test');
        $this->assertNull(PasswordReset::memberFor($admin));

        $member = PasswordResetHelper::createToken('member:' . $this->member);
        $this->assertNotSame('m@example.test', PasswordResetHelper::validateToken($member));
        $this->assertSame($this->member, PasswordReset::memberFor($member)['id']);
        $this->assertNotNull(PasswordResetHelper::validateToken($admin), 'the admin link still works');
    }

    public function testASuspendedMemberCannotUseALink(): void
    {
        $token = PasswordResetHelper::createToken('member:' . $this->member);
        (new Model('site_users'))->where('id', $this->member)->update(['status' => 'suspended']);

        $this->assertFalse(PasswordReset::complete($token, 'a-new-password'));
    }

    public function testChangingYourOwnPasswordKeepsYouSignedIn(): void
    {
        SiteAuth::login((new Model('site_users'))->where('id', $this->member)->get(1));
        $hash = Password::hash('a-new-password');
        (new Model('site_users'))->where('id', $this->member)->update(['password' => $hash]);
        SiteAuth::passwordChanged($hash);
        $this->newRequest();

        $this->assertTrue(SiteAuth::check());
    }

    private function member(string $email, string $status = 'active'): string
    {
        return (string) (new Model('site_users'))->save(
            ['name' => 'Member', 'email' => $email, 'password' => Password::hash('old-password'), 'status' => $status]
        );
    }

    /** SiteAuth confirms the account once per request */
    private function newRequest(): void
    {
        (new \ReflectionProperty(SiteAuth::class, 'confirmed'))->setValue(null, null);
    }
}
