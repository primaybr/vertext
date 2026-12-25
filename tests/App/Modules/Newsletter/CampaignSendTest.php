<?php

declare(strict_types=1);

namespace Tests\App\Modules\Newsletter;

use App\Mail\MailMessage;
use App\Modules\Newsletter\CampaignSender;
use App\Modules\Newsletter\NewsletterHelper;
use Core\Model;
use Tests\App\Support\DatabaseTestCase;

final class CampaignSendTest extends DatabaseTestCase
{
    /** @var list<string> */
    private array $delivered = [];
    private string $timezone;

    protected function setUp(): void
    {
        parent::setUp();
        $this->timezone = date_default_timezone_get();
        date_default_timezone_set('Asia/Jakarta');
        (new \App\Modules\Newsletter\Module())->install((new Model('settings'))->db);
        $this->truncate(['newsletter_campaigns', 'newsletter_subscribers', 'newsletter_segments', 'newsletter_deliveries', 'jobs']);

        foreach (['a@example.test' => 'web', 'b@example.test' => 'import'] as $email => $source) {
            (new Model('newsletter_subscribers'))->save(['email' => $email, 'status' => 'active', 'source' => $source]);
        }
    }

    protected function tearDown(): void
    {
        date_default_timezone_set($this->timezone);
        parent::tearDown();
    }

    public function testEveryRecipientGetsOneMessageAndTheCampaignIsMarkedSent(): void
    {
        $id = $this->campaign();
        $this->assertSame(2, CampaignSender::start($id, 'https://site.test'));
        $this->assertSame('sending', $this->reload($id)['status']);
        $this->assertSame(1, (new Model('jobs'))->where('type', 'newsletter.send')->totalRows());

        $this->batch($id);

        sort($this->delivered);
        $this->assertSame(['a@example.test', 'b@example.test'], $this->delivered);
        $this->assertSame('sent', $this->reload($id)['status']);
        $this->assertSame(2, (int) $this->reload($id)['sent_count']);

        // A repeated run of the same job changes nothing
        $this->batch($id);
        $this->assertCount(2, $this->delivered);
    }

    public function testASecondClickDoesNotStartItAgain(): void
    {
        $id = $this->campaign();
        $this->assertSame(2, CampaignSender::start($id, 'https://site.test'));
        $this->assertNull(CampaignSender::start($id, 'https://site.test'));
        $this->assertSame(1, (new Model('jobs'))->where('type', 'newsletter.send')->totalRows());
    }

    public function testAFailedRecipientIsTriedAgainAndThenGivenUp(): void
    {
        $id = $this->campaign();
        CampaignSender::start($id, 'https://site.test');

        for ($attempt = 1; $attempt <= 3; $attempt++) {
            $this->assertSame('sending', $this->reload($id)['status'], "before attempt {$attempt}");
            $this->batch($id, ['b@example.test']);
            $this->batch($id, ['b@example.test']); // Not due yet: must not use up an attempt
            (new Model('newsletter_deliveries'))->where('status', 'pending')->update(['next_attempt_at' => '2000-01-01 00:00:00']);
        }

        $this->assertSame(['a@example.test'], $this->delivered);
        $this->assertSame('sent', $this->reload($id)['status']);
        $this->assertSame(1, (int) $this->reload($id)['sent_count']);
        $failures = CampaignSender::failures($id);
        $this->assertSame('b@example.test', $failures[0]['email']);
        $this->assertNotEmpty($failures[0]['last_error']);
        $this->assertSame(3, (int) (new Model('newsletter_deliveries'))->where('status', 'failed')->get(1)['attempts']);
    }

    public function testACampaignNobodyReceivedGoesBackToDraftAndCanBeSentAgain(): void
    {
        $id = $this->campaign();
        CampaignSender::start($id, 'https://site.test');
        $this->batch($id, ['a@example.test', 'b@example.test']);

        $this->assertSame('draft', $this->reload($id)['status']);
        $this->assertStringContainsString('mail', (string) $this->reload($id)['last_error']);

        $this->assertSame(2, CampaignSender::start($id, 'https://site.test'));
        $this->batch($id);
        $this->assertCount(2, $this->delivered);
        $this->assertNull($this->reload($id)['last_error']);
    }

    public function testAnOutagePausesTheSendInsteadOfUsingUpEveryAddress(): void
    {
        for ($i = 0; $i < 10; $i++) {
            (new Model('newsletter_subscribers'))->save(['email' => "bulk{$i}@example.test", 'status' => 'active']);
        }
        $id = $this->campaign();
        CampaignSender::start($id, 'https://site.test');

        $calls = 0;
        CampaignSender::sendBatch(['campaign_id' => $id], static function () use (&$calls): bool {
            return ++$calls === 1; // The server goes down after the first message
        });

        $this->assertSame(6, $calls);
        $this->assertSame('sending', $this->reload($id)['status']);
        $next = (new Model('jobs'))->where('type', 'newsletter.send')->orderBy('run_at', 'DESC')->get(1);
        $this->assertGreaterThan(gmdate('Y-m-d H:i:s', time() + 200), $next['run_at']);
    }

    public function testSomeoneWhoUnsubscribesMeanwhileIsLeftOut(): void
    {
        $id = $this->campaign();
        CampaignSender::start($id, 'https://site.test');
        (new Model('newsletter_subscribers'))->where('email', 'a@example.test')->update(['status' => 'unsubscribed']);
        $this->batch($id);

        $this->assertSame(['b@example.test'], $this->delivered);
        $this->assertSame(1, CampaignSender::progress([$id])[$id]['skipped']);
    }

    public function testDeletingACampaignStopsIt(): void
    {
        $id = $this->campaign();
        CampaignSender::start($id, 'https://site.test');
        (new Model('newsletter_campaigns'))->where('id', $id)->update(['deleted_at' => date('Y-m-d H:i:s')]);
        $this->batch($id);

        $this->assertSame([], $this->delivered);
    }

    public function testADeletedSegmentReachesNobody(): void
    {
        $segment = (string) (new Model('newsletter_segments'))->save(['name' => 'Web', 'rules' => '{"source":"web"}']);
        $this->assertCount(1, NewsletterHelper::resolveRecipients($segment));

        $id = $this->campaign(['segment_id' => $segment]);
        (new Model('newsletter_segments'))->where('id', $segment)->update(['deleted_at' => date('Y-m-d H:i:s')]);

        try {
            CampaignSender::start($id, 'https://site.test');
            $this->fail('A campaign for a deleted segment was started');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('segment', $e->getMessage());
        }
        $this->assertSame('draft', $this->reload($id)['status']);
        $this->assertSame(0, (new Model('newsletter_deliveries'))->totalRows());
    }

    public function testDueCampaignsStartFollowingTheSiteTimezone(): void
    {
        $schedule = static fn(int $offset): array => [
            'status' => 'scheduled', 'scheduled_at' => date('Y-m-d H:i:s', time() + $offset), 'site_url' => 'https://site.test',
        ];
        $due   = $this->campaign($schedule(-60));
        $later = $this->campaign($schedule(3600));

        CampaignSender::startDue();

        $this->assertSame('sending', $this->reload($due)['status']);
        $this->assertSame('scheduled', $this->reload($later)['status']);
    }

    public function testAnInterruptedSendIsPickedUpAgain(): void
    {
        $id = $this->campaign();
        CampaignSender::start($id, 'https://site.test');

        CampaignSender::startDue();
        $this->assertSame(1, (new Model('jobs'))->totalRows(), 'its job is still waiting');

        (new Model('jobs'))->where('type', 'newsletter.send')->update(['status' => 'failed']);
        CampaignSender::startDue();
        $this->assertSame(1, (new Model('jobs'))->where('status', 'pending')->totalRows());
    }

    public function testMessagesCarryTheStoredSiteUrl(): void
    {
        $id = $this->campaign(['body_html' => '<a href="https://shop.test/x">x</a>']);
        CampaignSender::start($id, 'https://site.test');

        $html = '';
        CampaignSender::sendBatch(['campaign_id' => $id], static function (MailMessage $message) use (&$html): bool {
            $html = $message->getHtmlBody();
            return true;
        });

        $this->assertStringContainsString('https://site.test/newsletter/track/click/' . $id, $html);
        $this->assertStringContainsString('https://site.test/newsletter/unsubscribe?token=', $html);
    }

    private function batch(string $id, array $failing = []): void
    {
        CampaignSender::sendBatch(['campaign_id' => $id], function (MailMessage $message) use ($failing): bool {
            if (in_array($message->getTo(), $failing, true)) {
                return false;
            }
            $this->delivered[] = $message->getTo();
            return true;
        });
    }

    private function campaign(array $fields = []): string
    {
        return (string) (new Model('newsletter_campaigns'))->save(
            $fields + ['subject' => 'News', 'body_html' => '<p>Hi</p>', 'body_text' => 'Hi', 'status' => 'draft']
        );
    }

    private function reload(string $id): array
    {
        return (new Model('newsletter_campaigns'))->where('id', $id)->get(1);
    }
}
