<?php

declare(strict_types=1);

namespace App\Modules\Members;

use App\CMS\Jobs;
use App\CMS\PasswordResetHelper;
use App\CMS\Site;
use App\Mail\Mailer;
use App\Mail\MailMessage;
use App\Mail\MailTemplate;
use Core\Model;
use Core\Security\Password;

/**
 * "Forgot password" for site members.
 *
 * Tokens share a table with those of admin users, who are identified there by
 * email. Members are stored as "member:{id}", so a member's link can never
 * change the password of an admin with the same address, or the other way round.
 */
final class PasswordReset
{
    private const PREFIX = 'member:';

    /**
     * Queue the email if the address belongs to an active member. The caller
     * gives the same answer either way; because the email goes out later, the
     * response time does not tell the difference either.
     */
    public static function request(string $email): void
    {
        $member = (new Model('site_users'))->select('id')
            ->where('email', strtolower(trim($email)))->where('status', 'active')->whereNull('deleted_at')->get(1);
        if ($member) {
            Jobs::push('members.password-reset', ['member_id' => (string) $member['id']], maxAttempts: 3);
        }
    }

    /**
     * Job "members.password-reset". The token is created here, so it is never
     * written to the jobs table.
     *
     * @param array{member_id: string} $payload
     */
    public static function sendEmail(array $payload): void
    {
        $member = self::activeMember($payload['member_id']);
        if ($member === null) {
            return;
        }

        $siteUrl = Site::url();
        if ($siteUrl === '') {
            throw new \RuntimeException('Set the Site URL under Settings first: the link in the email needs it.');
        }

        $token = PasswordResetHelper::createToken(self::PREFIX . $member['id']);
        if ($token === null) {
            throw new \RuntimeException('Could not create a password reset token.');
        }

        $siteName = (new Model('settings'))->select('value')->where('key', 'site_name')->get(1)['value'] ?? 'Our site';
        $message  = (new MailMessage())
            ->to((string) $member['email'], (string) $member['name'])
            ->subject('Reset your password - ' . $siteName)
            ->htmlBody(MailTemplate::render('member_password_reset', [
                'userName'    => (string) $member['name'],
                'resetUrl'    => $siteUrl . '/account/reset?token=' . $token,
                'siteName'    => $siteName,
                'expiryHours' => (int) (PasswordResetHelper::TTL_SECONDS / 3600),
            ]));

        $mailer = Mailer::make();
        if (!$mailer->send($message)) {
            throw new \RuntimeException($mailer->getLastError());
        }
    }

    /** The active member a link belongs to, or null when the link is invalid, used or expired. */
    public static function memberFor(string $token): ?array
    {
        $owner = PasswordResetHelper::validateToken($token);

        return $owner !== null && str_starts_with($owner, self::PREFIX)
            ? self::activeMember(substr($owner, strlen(self::PREFIX)))
            : null;
    }

    /** Set the new password, use up the link and thereby end every session of the member (see SiteAuth). */
    public static function complete(string $token, string $password): bool
    {
        $member = self::memberFor($token);
        if ($member === null) {
            return false;
        }

        (new Model('site_users'))->where('id', $member['id'])->update(['password' => Password::hash($password)]);
        PasswordResetHelper::consumeToken($token);

        return true;
    }

    private static function activeMember(string $id): ?array
    {
        return (new Model('site_users'))->select('id, name, email')
            ->where('id', $id)->where('status', 'active')->whereNull('deleted_at')->get(1) ?: null;
    }
}
