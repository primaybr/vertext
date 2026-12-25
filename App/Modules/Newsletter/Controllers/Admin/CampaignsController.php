<?php

declare(strict_types=1);

namespace App\Modules\Newsletter\Controllers\Admin;

use App\Controllers\Admin\BaseController;
use App\CMS\Auth;
use App\CMS\Scheduler;
use App\CMS\Site;
use App\Mail\Mailer;
use App\Mail\MailMessage;
use App\Modules\Newsletter\CampaignSender;
use App\Modules\Newsletter\NewsletterHelper;

/**
 * Newsletter campaign management and sending.
 *
 * GET  /admin/newsletter/campaigns                → index()
 * GET  /admin/newsletter/campaigns/create         → createForm()
 * POST /admin/newsletter/campaigns/store          → store()
 * GET  /admin/newsletter/campaigns/{id}/edit      → editForm($id)
 * POST /admin/newsletter/campaigns/{id}/update    → update($id)
 * POST /admin/newsletter/campaigns/{id}/delete    → delete($id)
 * POST /admin/newsletter/campaigns/{id}/send      → send($id)
 * GET  /admin/newsletter/campaigns/{id}/progress  -> progress($id)
 * POST /admin/newsletter/campaigns/{id}/test-send → testSend($id)
 */
class CampaignsController extends BaseController
{
    protected string $module = 'newsletter';

    public function __construct()
    {
        parent::__construct();
    }

    public function index(): void
    {
        $this->requirePermission('newsletter.view');

        NewsletterHelper::ensureSchema();

        $page    = max(1, (int) ($this->input->get('page') ?? 1));
        $perPage = 20;
        $offset  = ($page - 1) * $perPage;

        $campaigns = $this->db('newsletter_campaigns')
            ->select('id, subject, status, sent_count, open_count, scheduled_at, sent_at, created_at, last_error')
            ->whereNull('deleted_at')
            ->orderBy('created_at', 'DESC')
            ->limitOffset($perPage, $offset)
            ->get() ?: [];

        $progress = CampaignSender::progress(array_column($campaigns, 'id'));

        // Click totals per campaign for the list
        foreach ($campaigns as &$c) {
            $c['progress'] = $progress[$c['id']];
            $c['click_count'] = 0;
            try {
                $row = $this->db('campaign_links')->withoutTimestamps()
                    ->select('COALESCE(SUM(click_count),0) AS n')
                    ->where('campaign_id', $c['id'])
                    ->get(1);
                $c['click_count'] = (int) ($row['n'] ?? 0);
            } catch (\Throwable) {
            }
        }
        unset($c);

        $total = (int) ($this->db('newsletter_campaigns')->whereNull('deleted_at')->totalRows() ?: 0);

        $this->adminRender('modules/newsletter/admin/campaigns', [
            'campaigns' => $campaigns,
            'total'     => $total,
            'page'      => $page,
            'pages'     => max(1, (int) ceil($total / $perPage)),
        ], 'Campaigns', 'newsletter');
    }

    public function createForm(): void
    {
        $this->requirePermission('newsletter.manage');
        $vars = [
            'campaign' => null,
            'action'   => $this->baseUrl . '/admin/newsletter/campaigns/store',
            'isModal'  => $this->input->isAjax(),
        ];
        if ($this->input->isAjax()) {
            $this->renderPartial('modules/newsletter/admin/campaign_form', $vars);
            return;
        }
        $this->adminRender('modules/newsletter/admin/campaign_form', $vars, 'New Campaign', 'newsletter');
    }

    public function store(): void
    {
        $this->requirePermission('newsletter.manage');
        $this->validateCsrf();

        $subject = trim($this->input->post('subject', false) ?? '');
        if (!$subject) {
            if ($this->input->isAjax()) {
                $this->json(['success' => false, 'message' => 'Subject is required.']);
            }
            $this->flash('error', 'Subject is required.');
            $this->redirect($this->baseUrl . '/admin/newsletter/campaigns/create');
        }

        $id = (string) $this->db('newsletter_campaigns')->save([
            'subject'      => $subject,
            'preview_text' => substr(trim($this->input->post('preview_text', false) ?? ''), 0, 255),
            'body_html'    => $this->input->post('body_html', false) ?? '',
            'body_text'    => $this->input->post('body_text', false) ?? '',
            'status'       => 'draft',
            'created_by'   => $this->currentUser['id'] ?? null,
        ]);

        Auth::audit('newsletter.campaign_created', 'newsletter_campaigns', $id, ['subject' => $subject]);

        if ($this->input->isAjax()) {
            $this->json([
                'success'  => true,
                'message'  => 'Campaign created.',
                'redirect' => $this->baseUrl . "/admin/newsletter/campaigns/{$id}/edit",
            ]);
        }
        $this->flash('success', 'Campaign saved as draft.');
        $this->redirect($this->baseUrl . "/admin/newsletter/campaigns/{$id}/edit");
    }

    public function editForm(string $id): void
    {
        $this->requirePermission('newsletter.manage');
        $campaign = $this->db('newsletter_campaigns')->where('id', $id)->whereNull('deleted_at')->get(1);
        if (!$campaign) {
            $this->flash('error', 'Campaign not found.');
            $this->redirect($this->baseUrl . '/admin/newsletter/campaigns');
        }

        NewsletterHelper::ensureSchema();

        $activeCount = (int) ($this->db('newsletter_subscribers')
            ->where('status', 'active')->whereNull('deleted_at')->totalRows() ?: 0);

        $segments = [];
        try {
            $segments = $this->db('newsletter_segments')->whereNull('deleted_at')->orderBy('name', 'ASC')->get() ?: [];
        } catch (\Throwable) {
        }

        $this->adminRender('modules/newsletter/admin/campaign_form', [
            'campaign'    => $campaign,
            'action'      => $this->baseUrl . "/admin/newsletter/campaigns/{$id}/update",
            'activeCount' => $activeCount,
            'segments'    => $segments,
            'progress'    => CampaignSender::progress([$id])[$id],
            'failures'    => CampaignSender::failures($id),
        ], 'Edit Campaign', 'newsletter');
    }

    public function update(string $id): void
    {
        $this->requirePermission('newsletter.manage');
        $this->validateCsrf();

        $campaign = $this->db('newsletter_campaigns')->where('id', $id)->whereNull('deleted_at')->get(1);
        if (!$campaign) {
            $this->json(['success' => false, 'message' => 'Campaign not found.'], 404);
        }

        $subject = trim($this->input->post('subject', false) ?? '');
        if (!$subject) {
            $this->json(['success' => false, 'message' => 'Subject is required.']);
        }

        $segmentId = trim($this->input->post('segment_id', false) ?? '');

        $updated = $this->db('newsletter_campaigns')->where('id', $id)->whereRaw("status IN ('draft', 'scheduled')", [])->update([
            'subject'      => $subject,
            'preview_text' => substr(trim($this->input->post('preview_text', false) ?? ''), 0, 255),
            'body_html'    => $this->input->post('body_html', false) ?? '',
            'body_text'    => $this->input->post('body_text', false) ?? '',
            'segment_id'   => $segmentId !== '' ? $segmentId : null,
            'updated_at'   => date('Y-m-d H:i:s'),
            'updated_by'   => $this->currentUser['id'] ?? null,
        ]);
        if (!$updated) {
            $this->json(['success' => false, 'message' => 'A campaign that is being sent or was sent cannot be edited.']);
        }

        Auth::audit('newsletter.campaign_updated', 'newsletter_campaigns', $id, ['subject' => $subject]);
        $this->json(['success' => true, 'message' => 'Campaign saved.']);
    }

    public function delete(string $id): void
    {
        $this->requirePermission('newsletter.manage');
        $this->validateCsrf();

        $campaign = $this->db('newsletter_campaigns')->where('id', $id)->whereNull('deleted_at')->get(1);
        if (!$campaign) {
            $this->json(['success' => false, 'message' => 'Campaign not found.'], 404);
        }

        $this->db('newsletter_campaigns')->where('id', $id)->update([
            'deleted_at' => date('Y-m-d H:i:s'),
            'deleted_by' => $this->currentUser['id'] ?? null,
        ]);

        Auth::audit('newsletter.campaign_deleted', 'newsletter_campaigns', $id, ['subject' => $campaign['subject']]);
        $this->json(['success' => true, 'message' => 'Campaign deleted.']);
    }

    public function send(string $id): void
    {
        $this->requirePermission('newsletter.manage');
        $this->validateCsrf();

        $campaign = $this->db('newsletter_campaigns')->where('id', $id)->whereNull('deleted_at')->get(1);
        if (!$campaign) {
            $this->json(['success' => false, 'message' => 'Campaign not found.'], 404);
        }
        if (empty(trim($campaign['body_html'] . $campaign['body_text']))) {
            $this->json(['success' => false, 'message' => 'Campaign has no content.']);
        }

        try {
            $recipients = CampaignSender::start($id, Site::url($this->baseUrl));
        } catch (\DomainException $e) {
            $this->json(['success' => false, 'message' => $e->getMessage()]);
        }
        if ($recipients === null) {
            $this->json(['success' => false, 'message' => 'This campaign was already sent or is being sent.'], 409);
        }

        Auth::audit('newsletter.campaign_sent', 'newsletter_campaigns', $id, ['recipients' => $recipients]);
        $this->json(['success' => true, 'message' => "Sending to {$recipients} subscriber(s) in the background."]);
    }

    /** GET /admin/newsletter/campaigns/{id}/progress - polled by the editor while a campaign is being sent */
    public function progress(string $id): void
    {
        $this->requirePermission('newsletter.view');

        $campaign = $this->db('newsletter_campaigns')->select('status')->where('id', $id)->whereNull('deleted_at')->get(1);
        if (!$campaign) {
            $this->json(['success' => false, 'message' => 'Campaign not found.'], 404);
        }

        // Without cron, every poll also delivers the next few messages
        Scheduler::runAfterResponse(true);
        $this->json(['success' => true, 'status' => $campaign['status']] + CampaignSender::progress([$id])[$id]);
    }

    /** POST /admin/newsletter/campaigns/{id}/schedule */
    public function schedule(string $id): void
    {
        $this->requirePermission('newsletter.manage');
        $this->validateCsrf();

        NewsletterHelper::ensureSchema();

        $campaign = $this->db('newsletter_campaigns')->where('id', $id)->whereNull('deleted_at')->get(1);
        if (!$campaign) {
            $this->json(['success' => false, 'message' => 'Campaign not found.'], 404);
        }
        if (empty(trim(($campaign['body_html'] ?? '') . ($campaign['body_text'] ?? '')))) {
            $this->json(['success' => false, 'message' => 'Campaign has no content.']);
        }

        $when = trim($this->input->post('scheduled_at', false) ?? '');
        $ts   = strtotime($when);
        if (!$when || $ts === false) {
            $this->json(['success' => false, 'message' => 'A valid date and time is required.']);
        }
        if ($ts <= time()) {
            $this->json(['success' => false, 'message' => 'The scheduled time must be in the future.']);
        }

        $scheduled = $this->db('newsletter_campaigns')->where('id', $id)->whereRaw("status IN ('draft', 'scheduled')", [])->update([
            'status'       => 'scheduled',
            'scheduled_at' => date('Y-m-d H:i:s', $ts),
            'site_url'     => Site::url($this->baseUrl),
            'last_error'   => null,
            'updated_at'   => date('Y-m-d H:i:s'),
            'updated_by'   => $this->currentUser['id'] ?? null,
        ]);
        if (!$scheduled) {
            $this->json(['success' => false, 'message' => 'Only draft campaigns can be scheduled.']);
        }

        Auth::audit('newsletter.campaign_scheduled', 'newsletter_campaigns', $id, ['scheduled_at' => date('c', $ts)]);
        $this->json(['success' => true, 'message' => 'Campaign scheduled for ' . date('M j, Y g:i A', $ts) . '.']);
    }

    /** POST /admin/newsletter/campaigns/{id}/unschedule */
    public function unschedule(string $id): void
    {
        $this->requirePermission('newsletter.manage');
        $this->validateCsrf();

        $campaign = $this->db('newsletter_campaigns')->where('id', $id)->whereNull('deleted_at')->get(1);
        if (!$campaign) {
            $this->json(['success' => false, 'message' => 'Campaign not found.'], 404);
        }

        $unscheduled = $this->db('newsletter_campaigns')->where('id', $id)->where('status', 'scheduled')->update([
            'status'       => 'draft',
            'scheduled_at' => null,
            'updated_at'   => date('Y-m-d H:i:s'),
        ]);
        if (!$unscheduled) {
            $this->json(['success' => false, 'message' => 'Campaign is not scheduled, or it is being sent already.']);
        }

        Auth::audit('newsletter.campaign_unscheduled', 'newsletter_campaigns', $id);
        $this->json(['success' => true, 'message' => 'Schedule removed - campaign is a draft again.']);
    }

    public function testSend(string $id): void
    {
        $this->requirePermission('newsletter.manage');
        $this->validateCsrf();

        $campaign = $this->db('newsletter_campaigns')->where('id', $id)->whereNull('deleted_at')->get(1);
        if (!$campaign) {
            $this->json(['success' => false, 'message' => 'Campaign not found.'], 404);
        }

        $to = trim($this->input->post('test_email', false) ?? '');
        if (!$to || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            $this->json(['success' => false, 'message' => 'A valid test email address is required.']);
        }

        try {
            $testLabel = '<div style="background:#fef3c7;border:1px solid #d97706;padding:8px 12px;border-radius:4px;font-size:13px;margin-bottom:16px;"><strong>TEST SEND</strong> - This is a preview, not sent to subscribers.</div>';
            $msg = (new MailMessage())
                ->to($to)
                ->subject('[TEST] ' . $campaign['subject'])
                ->htmlBody($testLabel . ($campaign['body_html'] ?? ''))
                ->textBody("[TEST SEND]\n\n" . ($campaign['body_text'] ?? ''));
            $mailer = Mailer::make();
            $error  = $mailer->send($msg) ? null : $mailer->getLastError();
        } catch (\Throwable $e) {
            $error = $e->getMessage();
        }

        if ($error !== null) {
            $this->json(['success' => false, 'message' => 'Send failed: ' . $error]);
        }
        $this->json(['success' => true, 'message' => "Test email sent to {$to}."]);
    }

    private function loadSettings(): array
    {
        $rows = (new \Core\Model('settings'))->where('grp', 'newsletter')->get() ?: [];
        $out  = [];
        foreach ($rows as $r) {
            $out[$r['key']] = $r['value'];
        }
        return $out;
    }

    private function getSiteName(): string
    {
        $row = (new \Core\Model('settings'))->select('value')->where('key', 'site_name')->where('grp', 'general')->get(1);
        return $row ? ($row['value'] ?? 'Vertext') : 'Vertext';
    }

    private function validateCsrf(): void
    {
        $token = $this->input->post('csrf_token') ?? '';
        if (!$this->csrf->validateToken($token)) {
            $this->json(['success' => false, 'message' => 'Security token invalid.'], 403);
        }
    }
}
