<?php

declare(strict_types=1);

namespace App\Modules\Newsletter;

use App\CMS\Hooks;
use App\CMS\Jobs;
use App\CMS\Site;
use App\Mail\Mailer;
use App\Mail\MailMessage;
use Core\Database\Connection;
use Core\Model;

/**
 * Sends campaigns in the background.
 *
 * start() fixes the list of recipients, one newsletter_deliveries row each, and
 * queues the "newsletter.send" job. Every run of that job delivers for a few
 * seconds and queues the next one, so a long list never blocks other jobs and an
 * interrupted send continues where it stopped. Delivery timestamps are UTC.
 */
final class CampaignSender
{
    private const BATCH_SECONDS = 5;

    /** Attempts per recipient, and the seconds to wait after the 1st and 2nd failure. */
    private const MAX_ATTEMPTS = 3;
    private const RETRY_AFTER  = [300, 1800];

    /** A recipient being served by a process that died is served again after this long. */
    private const LEASE_SECONDS = 900;

    /** So many failures in a row mean the mail server is down, not that the addresses are bad. */
    private const OUTAGE_FAILURES = 5;
    private const OUTAGE_PAUSE    = 300;

    /**
     * Start sending a draft or scheduled campaign.
     *
     * @return int|null Number of recipients, or null when it was already started
     * @throws \DomainException When it cannot be sent; the message is meant for the user
     */
    public static function start(string $campaignId, string $siteUrl): ?int
    {
        NewsletterHelper::ensureSchema();

        return (new Model('newsletter_campaigns'))->transaction(static function (Model $orm) use ($campaignId, $siteUrl): ?int {
            $claimed = Model::on($orm->db, 'newsletter_campaigns')
                ->where('id', $campaignId)
                ->whereNull('deleted_at')
                ->whereRaw("status IN ('draft', 'scheduled')", [])
                ->update(['status' => 'sending', 'site_url' => $siteUrl, 'last_error' => null]);
            if (!$claimed) {
                return null;
            }

            $campaign   = Model::on($orm->db, 'newsletter_campaigns')->where('id', $campaignId)->get(1);
            $recipients = array_column(NewsletterHelper::resolveRecipients($campaign['segment_id'] ?? null), 'id');
            if ($recipients === []) {
                throw new \DomainException('There are no active subscribers to send to.');
            }

            // Left over from an earlier start in which nobody could be reached
            Model::on($orm->db, 'newsletter_deliveries')->where('campaign_id', $campaignId)->delete();
            foreach (array_chunk($recipients, 500) as $chunk) {
                self::insertDeliveries($orm->db, $campaignId, $chunk);
            }
            Jobs::push('newsletter.send', ['campaign_id' => $campaignId], on: $orm->db);

            return count($recipients);
        });
    }

    /** Scheduled task: start the campaigns whose time has come and pick up interrupted ones. */
    public static function startDue(): void
    {
        NewsletterHelper::ensureSchema();

        $due = (new Model('newsletter_campaigns'))
            ->select('id, site_url')
            ->where('status', 'scheduled')
            ->whereRaw('scheduled_at <= :now', [':now' => date('Y-m-d H:i:s')])
            ->whereNull('deleted_at')
            ->get() ?: [];

        foreach ($due as $campaign) {
            try {
                $siteUrl = Site::url((string) $campaign['site_url']);
                if ($siteUrl === '') {
                    throw new \DomainException('Set the Site URL under Settings first: the links in the email need it.');
                }
                self::start((string) $campaign['id'], $siteUrl);
            } catch (\DomainException $e) {
                self::backToDraft((string) $campaign['id'], 'scheduled', $e->getMessage());
            }
        }

        foreach (self::interrupted() as $id) {
            Jobs::push('newsletter.send', ['campaign_id' => $id]);
        }
    }

    /**
     * Job "newsletter.send": deliver to the next recipients of one campaign.
     *
     * @param array{campaign_id: string} $payload
     * @param (callable(MailMessage): bool)|null $send Delivers one message; the site mailer by default
     */
    public static function sendBatch(array $payload, ?callable $send = null): void
    {
        $id       = (string) $payload['campaign_id'];
        $campaign = (new Model('newsletter_campaigns'))->where('id', $id)->where('status', 'sending')->whereNull('deleted_at')->get(1);
        if (!$campaign) {
            return; // Finished, or deleted to stop it
        }

        $send   ??= self::siteMailer();
        $compose  = self::composer($campaign);
        $until    = microtime(true) + self::BATCH_SECONDS;
        $failures = 0;

        while ($failures < self::OUTAGE_FAILURES && microtime(true) < $until && ($delivery = self::claim($id)) !== null) {
            $subscriber = (new Model('newsletter_subscribers'))
                ->where('id', $delivery['subscriber_id'])->where('status', 'active')->whereNull('deleted_at')->get(1);
            if (!$subscriber) {
                self::record($delivery, 'skipped'); // Unsubscribed since the campaign started
                continue;
            }

            try {
                $error = $send($compose($subscriber)) ? null : 'The mail server did not accept the message.';
            } catch (\Throwable $e) {
                $error = $e->getMessage();
            }

            if ($error === null) {
                self::record($delivery, 'sent');
                $failures = 0;
            } else {
                self::record($delivery, (int) $delivery['attempts'] >= self::MAX_ATTEMPTS ? 'failed' : 'pending', $error);
                $failures++;
            }
        }

        $state   = self::state($id);
        $outage  = $failures >= self::OUTAGE_FAILURES;
        // Not one message got out: the mail settings are wrong, so tell the author now
        $hopeless = $state['sent'] === 0 && ($outage || $state['untried'] === 0);

        if ($state['pending'] === 0 || $hopeless) {
            self::finish($campaign, $state['sent']);
            return;
        }
        Jobs::push('newsletter.send', ['campaign_id' => $id], $outage ? self::OUTAGE_PAUSE : $state['wait']);
    }

    /**
     * Deliveries per campaign, by result.
     *
     * @param  list<string> $campaignIds
     * @return array<string, array{sent: int, failed: int, skipped: int, pending: int}>
     */
    public static function progress(array $campaignIds): array
    {
        $progress = array_fill_keys($campaignIds, ['sent' => 0, 'failed' => 0, 'skipped' => 0, 'pending' => 0]);
        if ($campaignIds === []) {
            return [];
        }

        $rows = (new Model('newsletter_deliveries'))
            ->select('campaign_id, status, COUNT(*) AS n')
            ->whereIn(['campaign_id' => $campaignIds])
            ->groupBy('campaign_id, status')
            ->get() ?: [];
        foreach ($rows as $row) {
            $progress[$row['campaign_id']][$row['status']] = (int) $row['n'];
        }

        return $progress;
    }

    /** @return list<array{email: string, last_error: ?string}> Recipients that could not be reached */
    public static function failures(string $campaignId, int $limit = 20): array
    {
        return (new Model('newsletter_deliveries'))
            ->select('newsletter_subscribers.email, newsletter_deliveries.last_error')
            ->join('newsletter_subscribers', 'newsletter_subscribers.id = newsletter_deliveries.subscriber_id', 'INNER')
            ->where('newsletter_deliveries.campaign_id', $campaignId)
            ->where('newsletter_deliveries.status', 'failed')
            ->orderBy('newsletter_subscribers.email', 'ASC')
            ->limitOffset($limit, 0)
            ->get() ?: [];
    }

    // -- Internal ---------------------------------------------------------------

    private static function insertDeliveries(Connection $db, string $campaignId, array $subscriberIds): void
    {
        $values = [];
        $binds  = [':campaign' => $campaignId, ':due' => Jobs::utc(), ':created' => Jobs::utc(), ':updated' => Jobs::utc()];
        foreach ($subscriberIds as $i => $subscriberId) {
            $values[]        = "(CAST(:s{$i} AS UUID))";
            $binds[":s{$i}"] = $subscriberId;
        }

        $db->query(
            'INSERT INTO newsletter_deliveries (campaign_id, subscriber_id, next_attempt_at, created_at, updated_at)
             SELECT CAST(:campaign AS UUID), v.id, CAST(:due AS TIMESTAMP), CAST(:created AS TIMESTAMP), CAST(:updated AS TIMESTAMP)
             FROM (VALUES ' . implode(', ', $values) . ') AS v (id)'
        );
        $db->arrayBind($binds);
        $db->execute();
    }

    /** Take the next recipient; SKIP LOCKED keeps two workers off the same one. */
    private static function claim(string $campaignId): ?array
    {
        $orm = new Model('newsletter_deliveries');
        $orm->db->query(
            "UPDATE newsletter_deliveries SET attempts = attempts + 1, next_attempt_at = :lease, updated_at = :updated
             WHERE id = (
                 SELECT d.id FROM newsletter_deliveries d
                 JOIN newsletter_campaigns c ON c.id = d.campaign_id AND c.status = 'sending' AND c.deleted_at IS NULL
                 WHERE d.campaign_id = :campaign AND d.status = 'pending' AND d.next_attempt_at <= :now
                 ORDER BY d.next_attempt_at, d.id
                 LIMIT 1
                 FOR UPDATE OF d SKIP LOCKED
             )
             RETURNING *"
        );
        $orm->db->arrayBind([
            ':lease'    => Jobs::utc(self::LEASE_SECONDS),
            ':updated'  => Jobs::utc(),
            ':campaign' => $campaignId,
            ':now'      => Jobs::utc(),
        ]);

        return $orm->db->single() ?: null;
    }

    private static function record(array $delivery, string $status, ?string $error = null): void
    {
        $wait = self::RETRY_AFTER[min((int) $delivery['attempts'], count(self::RETRY_AFTER)) - 1];

        (new Model('newsletter_deliveries'))->withoutTimestamps()->where('id', $delivery['id'])->update([
            'status'          => $status,
            'last_error'      => $error === null ? null : mb_substr($error, 0, 500),
            'next_attempt_at' => Jobs::utc($status === 'pending' ? $wait : 0),
            'updated_at'      => Jobs::utc(),
        ]);
    }

    /** @return array{sent: int, pending: int, untried: int, wait: int} "wait": seconds until the next one is due */
    private static function state(string $campaignId): array
    {
        $row = (new Model('newsletter_deliveries'))
            ->select("COUNT(*) FILTER (WHERE status = 'sent') AS sent,
                      COUNT(*) FILTER (WHERE status = 'pending') AS pending,
                      COUNT(*) FILTER (WHERE status = 'pending' AND attempts = 0) AS untried,
                      MIN(next_attempt_at) FILTER (WHERE status = 'pending') AS next_at")
            ->where('campaign_id', $campaignId)
            ->get(1) ?: [];

        return [
            'sent'    => (int) ($row['sent'] ?? 0),
            'pending' => (int) ($row['pending'] ?? 0),
            'untried' => (int) ($row['untried'] ?? 0),
            'wait'    => empty($row['next_at']) ? 0 : max(0, strtotime($row['next_at'] . ' UTC') - time()),
        ];
    }

    private static function finish(array $campaign, int $sent): void
    {
        $id = (string) $campaign['id'];
        if ($sent === 0) {
            $last = (new Model('newsletter_deliveries'))->select('last_error')
                ->where('campaign_id', $id)->whereNotNull('last_error')->orderBy('updated_at', 'DESC')->get(1);
            self::backToDraft($id, 'sending', 'No email could be sent. Check the mail settings. '
                . ($last ? 'Last error: ' . $last['last_error'] : 'Nobody on the list is subscribed any more.'));
            return;
        }

        $finished = (new Model('newsletter_campaigns'))->where('id', $id)->where('status', 'sending')->update([
            'status'     => 'sent',
            'sent_count' => $sent,
            'sent_at'    => date('Y-m-d H:i:s'),
        ]);
        if ($finished) {
            Hooks::dispatch('campaign.sent', [
                'campaign_id' => $id,
                'subject'     => (string) $campaign['subject'],
                'sent_count'  => $sent,
                'sent_at'     => date('c'),
                'scheduled'   => !empty($campaign['scheduled_at']),
            ]);
        }
    }

    /** Nobody received it, so its author may correct the problem and send it again. */
    private static function backToDraft(string $campaignId, string $from, string $error): void
    {
        error_log("Newsletter campaign {$campaignId} was not sent: {$error}");
        (new Model('newsletter_campaigns'))->where('id', $campaignId)->where('status', $from)->update([
            'status' => 'draft', 'scheduled_at' => null, 'last_error' => mb_substr($error, 0, 1000),
        ]);
    }

    /** @return list<string> Campaigns being sent whose job is gone, for example because it failed too often */
    private static function interrupted(): array
    {
        $rows = (new Model('newsletter_campaigns'))->select('id')
            ->where('status', 'sending')
            ->whereNull('deleted_at')
            ->whereRaw("EXISTS (SELECT 1 FROM newsletter_deliveries d WHERE d.campaign_id = newsletter_campaigns.id)
                AND NOT EXISTS (SELECT 1 FROM jobs j WHERE j.type = :type AND j.status IN ('pending', 'running')
                                AND j.payload LIKE '%' || newsletter_campaigns.id || '%')", [':type' => 'newsletter.send'])
            ->get() ?: [];

        return array_column($rows, 'id');
    }

    /** @return callable(MailMessage): bool */
    private static function siteMailer(): callable
    {
        $mailer = Mailer::make();

        return static fn(MailMessage $message): bool
            => $mailer->send($message) ?: throw new \RuntimeException($mailer->getLastError());
    }

    /** @return callable(array): MailMessage Builds the message for one subscriber row */
    private static function composer(array $campaign): callable
    {
        $siteUrl   = (string) $campaign['site_url'];
        $settings  = NewsletterHelper::settings();
        $fromName  = ($settings['newsletter_from_name'] ?? '') ?: NewsletterHelper::siteName();
        $fromEmail = $settings['newsletter_from_email'] ?? '';
        $bodyHtml  = NewsletterHelper::rewriteLinks((string) ($campaign['body_html'] ?? ''), (string) $campaign['id'], $siteUrl);
        $bodyText  = (string) ($campaign['body_text'] ?? '');

        return static function (array $subscriber) use ($campaign, $siteUrl, $fromName, $fromEmail, $bodyHtml, $bodyText): MailMessage {
            $unsub  = $siteUrl . '/newsletter/unsubscribe?token=' . $subscriber['token'];
            $pixel  = '<img src="' . htmlspecialchars($siteUrl . '/newsletter/track/open/' . $campaign['id'] . '/' . $subscriber['token']) . '" width="1" height="1" alt="" style="display:block;border:0;">';
            $footer = '<div style="margin-top:32px;padding-top:16px;border-top:1px solid #e5e7eb;font-size:12px;color:#9ca3af;">'
                . 'You received this because you subscribed at <a href="' . htmlspecialchars($siteUrl) . '">' . htmlspecialchars($siteUrl) . '</a>.'
                . ' <a href="' . htmlspecialchars($unsub) . '">Unsubscribe</a></div>';

            $message = (new MailMessage())
                ->to($subscriber['email'], $subscriber['name'] ?? '')
                ->subject((string) $campaign['subject'])
                ->htmlBody($bodyHtml . $footer . $pixel)
                ->textBody($bodyText . "\n\n--\nYou received this because you subscribed at {$siteUrl}.\nUnsubscribe: {$unsub}");

            return $fromEmail ? $message->from($fromEmail, $fromName) : $message;
        };
    }
}
