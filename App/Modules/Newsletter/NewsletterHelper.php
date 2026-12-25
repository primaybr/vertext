<?php

declare(strict_types=1);

namespace App\Modules\Newsletter;

use Core\Model;
use App\Mail\Mailer;
use App\Mail\MailMessage;

/**
 * What the newsletter controllers and CampaignSender share: schema, audiences,
 * tracked links, the welcome email and settings.
 */
class NewsletterHelper
{
    /** Bring the tables of an older install up to date, once per request. */
    public static function ensureSchema(): void
    {
        static $checked = false;
        if ($checked) return;
        $checked = true;

        try {
            self::upgradeSchema((new Model('newsletter_campaigns'))->db);
        } catch (\Throwable $e) {
            error_log('Newsletter schema: ' . $e->getMessage());
        }
    }

    /** Everything added since the first release; safe to run again. */
    public static function upgradeSchema(\Core\Database\Connection $db): void
    {
        foreach ([
            "ALTER TABLE newsletter_campaigns ADD COLUMN IF NOT EXISTS segment_id UUID",
            "ALTER TABLE newsletter_campaigns ADD COLUMN IF NOT EXISTS open_count INT NOT NULL DEFAULT 0",
            "CREATE TABLE IF NOT EXISTS newsletter_segments (
                id         UUID         PRIMARY KEY DEFAULT gen_random_uuid(),
                name       VARCHAR(150) NOT NULL,
                rules      TEXT         NOT NULL DEFAULT '{}',
                created_at TIMESTAMP    DEFAULT NOW(),
                updated_at TIMESTAMP    DEFAULT NOW(),
                deleted_at TIMESTAMP,
                created_by UUID,
                updated_by UUID,
                deleted_by UUID
            )",
            "CREATE TABLE IF NOT EXISTS newsletter_opens (
                id            UUID      PRIMARY KEY DEFAULT gen_random_uuid(),
                campaign_id   UUID      NOT NULL,
                subscriber_id UUID      NOT NULL,
                opened_at     TIMESTAMP NOT NULL DEFAULT NOW(),
                UNIQUE (campaign_id, subscriber_id)
            )",
            "CREATE TABLE IF NOT EXISTS campaign_links (
                id          UUID          PRIMARY KEY DEFAULT gen_random_uuid(),
                campaign_id UUID          NOT NULL,
                url         VARCHAR(2000) NOT NULL,
                click_count INT           NOT NULL DEFAULT 0,
                created_at  TIMESTAMP     NOT NULL DEFAULT NOW()
            )",
            'ALTER TABLE newsletter_campaigns ADD COLUMN IF NOT EXISTS site_url VARCHAR(500)',
            'ALTER TABLE newsletter_campaigns ADD COLUMN IF NOT EXISTS last_error TEXT',
            // One row per recipient of a campaign, written by CampaignSender
            "CREATE TABLE IF NOT EXISTS newsletter_deliveries (
                id              UUID         PRIMARY KEY DEFAULT gen_random_uuid(),
                campaign_id     UUID         NOT NULL REFERENCES newsletter_campaigns(id) ON DELETE CASCADE,
                subscriber_id   UUID         NOT NULL REFERENCES newsletter_subscribers(id) ON DELETE CASCADE,
                status          VARCHAR(10)  NOT NULL DEFAULT 'pending'
                                CHECK (status IN ('pending', 'sent', 'failed', 'skipped')),
                attempts        INT          NOT NULL DEFAULT 0,
                next_attempt_at TIMESTAMP    NOT NULL,
                last_error      TEXT,
                created_at      TIMESTAMP    NOT NULL,
                updated_at      TIMESTAMP    NOT NULL,
                UNIQUE (campaign_id, subscriber_id)
            )",
            'CREATE INDEX IF NOT EXISTS newsletter_deliveries_due_idx ON newsletter_deliveries (campaign_id, status, next_attempt_at)',
        ] as $ddl) {
            $db->query($ddl);
            $db->execute();
        }
    }

    /**
     * Resolve a segment's rules to the matching active subscribers.
     * Null = all active subscribers. A segment that no longer exists throws, so
     * a campaign can never reach more people than it was addressed to.
     * Rules JSON: {source?: string, subscribed_after?: Y-m-d, subscribed_before?: Y-m-d}
     */
    public static function resolveRecipients(?string $segmentId): array
    {
        $q = (new Model('newsletter_subscribers'))
            ->select('id, email, name, token')
            ->where('status', 'active')
            ->whereNull('deleted_at');

        if ($segmentId) {
            $segment = (new Model('newsletter_segments'))
                ->where('id', $segmentId)
                ->whereNull('deleted_at')
                ->get(1);
            if (!$segment) {
                throw new \DomainException('The segment of this campaign no longer exists. Choose another audience.');
            }
            $rules = json_decode($segment['rules'] ?: '{}', true) ?: [];

            if (!empty($rules['source'])) {
                $q->where('source', (string) $rules['source']);
            }
            if (!empty($rules['subscribed_after'])) {
                $q->whereRaw('created_at >= :after', [':after' => $rules['subscribed_after'] . ' 00:00:00']);
            }
            if (!empty($rules['subscribed_before'])) {
                $q->whereRaw('created_at <= :before', [':before' => $rules['subscribed_before'] . ' 23:59:59']);
            }
        }

        return $q->get() ?: [];
    }

    /**
     * Replace every http(s) link in the campaign body with a tracked redirect.
     * Each unique URL gets a campaign_links row; the redirect endpoint only
     * honors URLs present in that table (open-redirect protection).
     */
    public static function rewriteLinks(string $html, string $campaignId, string $siteUrl): string
    {
        if ($html === '') return $html;

        return (string) preg_replace_callback(
            '/href="(https?:\/\/[^"]+)"/i',
            static function (array $m) use ($campaignId, $siteUrl): string {
                $url = html_entity_decode($m[1]);

                try {
                    $existing = (new Model('campaign_links'))->withoutTimestamps()
                        ->where('campaign_id', $campaignId)
                        ->where('url', $url)
                        ->get(1);
                    if (!$existing) {
                        (new Model('campaign_links'))->withoutTimestamps()->save([
                            'campaign_id' => $campaignId,
                            'url'         => substr($url, 0, 2000),
                        ]);
                    }
                } catch (\Throwable $e) {
                    return $m[0]; // tracking failed - leave the original link
                }

                $tracked = $siteUrl . '/newsletter/track/click/' . $campaignId . '?url=' . rawurlencode($url);
                return 'href="' . htmlspecialchars($tracked) . '"';
            },
            $html
        );
    }

    /** Send the optional welcome email when a subscriber becomes active. */
    public static function sendWelcome(string $email, string $token, string $siteUrl): void
    {
        try {
            $settings = self::settings();
            if (empty($settings['newsletter_welcome_enabled']) || $settings['newsletter_welcome_enabled'] !== '1') {
                return;
            }

            $siteName = self::siteName();
            $subject  = $settings['newsletter_welcome_subject'] ?: ('Welcome to the ' . $siteName . ' newsletter');
            $body     = $settings['newsletter_welcome_body'] ?: ('Thanks for subscribing to ' . $siteName . '! You will hear from us soon.');

            $unsub = $siteUrl . '/newsletter/unsubscribe?token=' . $token;
            $html  = '<p>' . nl2br(htmlspecialchars($body)) . '</p>'
                . '<div style="margin-top:32px;padding-top:16px;border-top:1px solid #e5e7eb;font-size:12px;color:#9ca3af;">'
                . '<a href="' . htmlspecialchars($unsub) . '">Unsubscribe</a></div>';

            Mailer::make()->send(
                (new MailMessage())->to($email)->subject($subject)->htmlBody($html)->textBody($body . "\n\nUnsubscribe: " . $unsub)
            );
        } catch (\Throwable $e) {
            // Welcome email is best-effort
        }
    }

    /** @return array<string, ?string> The module's settings by key */
    public static function settings(): array
    {
        return array_column((new Model('settings'))->where('grp', 'newsletter')->get() ?: [], 'value', 'key');
    }

    public static function siteName(): string
    {
        try {
            $row = (new Model('settings'))->select('value')->where('key', 'site_name')->get(1);
            return $row['value'] ?? 'Vertext';
        } catch (\Throwable $e) {
            return 'Vertext';
        }
    }
}
