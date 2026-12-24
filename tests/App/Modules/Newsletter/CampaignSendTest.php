<?php

declare(strict_types=1);

namespace Tests\App\Modules\Newsletter;

use App\Mail\MailMessage;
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
        NewsletterHelper::ensureSchema();
        $this->truncate(['newsletter_campaigns', 'newsletter_subscribers', 'newsletter_segments']);

        foreach (['a@example.test' => 'web', 'b@example.test' => 'import'] as $email => $source) {
            (new Model('newsletter_subscribers'))->save(['email' => $email, 'status' => 'active', 'source' => $source]);
        }
    }

    protected function tearDown(): void
    {
        date_default_timezone_set($this->timezone);
        parent::tearDown();
    }

    public function testOnlyDeliveredMessagesAreCounted(): void
    {
        $campaign = $this->campaign();
        $result   = NewsletterHelper::send($campaign, 'https://site.test', $this->mailer(['b@example.test']));

        $this->assertSame(['sent' => 1, 'failed' => 1, 'error' => null], $result);
        $row = $this->reload($campaign);
        $this->assertSame('sent', $row['status']);
        $this->assertSame(1, (int) $row['sent_count']);
    }

    public function testACampaignIsSentOnlyOnce(): void
    {
        $campaign = $this->campaign();
        $this->assertNotNull(NewsletterHelper::send($campaign, 'https://site.test', $this->mailer()));
        // A second click still holds the campaign as it was before the first
        $this->assertNull(NewsletterHelper::send($campaign, 'https://site.test', $this->mailer()));
        $this->assertCount(2, $this->delivered);
    }

    public function testACampaignNobodyReceivedCanBeSentAgain(): void
    {
        $campaign = $this->campaign();
        $result   = NewsletterHelper::send($campaign, 'https://site.test', $this->mailer(['a@example.test', 'b@example.test']));

        $this->assertSame(0, $result['sent']);
        $this->assertNotNull($result['error']);
        $this->assertSame('draft', $this->reload($campaign)['status']);
    }

    public function testADeletedSegmentReachesNobody(): void
    {
        (new Model('newsletter_segments'))->save(['name' => 'Web', 'rules' => '{"source":"web"}']);
        $segment = (string) (new Model('newsletter_segments'))->where('name', 'Web')->get(1)['id'];
        $this->assertCount(1, NewsletterHelper::resolveRecipients($segment));

        $campaign = $this->campaign(['segment_id' => $segment]);
        (new Model('newsletter_segments'))->where('id', $segment)->update(['deleted_at' => date('Y-m-d H:i:s')]);
        $result = NewsletterHelper::send($campaign, 'https://site.test', $this->mailer());

        $this->assertSame([], $this->delivered);
        $this->assertStringContainsString('segment', (string) $result['error']);
    }

    public function testSchedulesFollowTheSiteTimezone(): void
    {
        $due   = $this->campaign(['status' => 'scheduled', 'scheduled_at' => date('Y-m-d H:i:s', time() - 60), 'subject' => 'Due']);
        $later = $this->campaign(['status' => 'scheduled', 'scheduled_at' => date('Y-m-d H:i:s', time() + 3600), 'subject' => 'Later']);

        $this->assertSame(1, NewsletterHelper::processScheduled('https://site.test', $this->mailer()));
        $this->assertSame('sent', $this->reload($due)['status']);
        $this->assertSame('scheduled', $this->reload($later)['status']);
    }

    private function mailer(array $failing = []): callable
    {
        return function (MailMessage $message) use ($failing): bool {
            if (in_array($message->getTo(), $failing, true)) {
                return false;
            }
            $this->delivered[] = $message->getTo();
            return true;
        };
    }

    private function campaign(array $fields = []): array
    {
        $fields += ['subject' => 'News', 'body_html' => '<p>Hi</p>', 'body_text' => 'Hi', 'status' => 'draft'];
        (new Model('newsletter_campaigns'))->save($fields);

        return (new Model('newsletter_campaigns'))->where('subject', $fields['subject'])->get(1);
    }

    private function reload(array $campaign): array
    {
        return (new Model('newsletter_campaigns'))->where('id', $campaign['id'])->get(1);
    }
}
