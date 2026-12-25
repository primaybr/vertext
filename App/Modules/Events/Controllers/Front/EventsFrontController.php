<?php

declare(strict_types=1);

namespace App\Modules\Events\Controllers\Front;

use Core\Controller;
use Core\Model;
use App\CMS\Site;
use App\Modules\Events\EventHelper;
use App\Modules\Events\Registrations;
use App\Theme\ThemeEngine;

/**
 * Public events frontend.
 *
 * GET  /events               → index()
 * GET  /events/{slug}        → detail($slug)
 * POST /events/{slug}/rsvp   → rsvp($slug)      (v2: name+email, capacity, waitlist)
 * GET  /events/{slug}/ical   → ical($slug)      (.ics download)
 * GET  /events/rsvp/cancel   → cancelRsvp()     (?token=)
 */
class EventsFrontController extends Controller
{
    public function __construct()
    {
        parent::__construct();
        EventHelper::ensureSchema();
    }

    public function index(): void
    {
        \App\CMS\PageCache::serve();

        $now = date('Y-m-d H:i:s');

        // Upcoming = future one-off events PLUS recurring events expanded into
        // their next occurrences (a recurring event whose first date passed
        // still surfaces its future repeats).
        $candidates = (new Model('events'))
            ->select('id, title, slug, description, location, start_at, end_at, rsvp_count, featured_image, recurrence_rule, max_attendees')
            ->where('status', 'published')
            ->whereNull('deleted_at')
            ->whereRaw('(start_at >= :now OR (recurrence_rule IS NOT NULL AND recurrence_rule <> :empty))', [':now' => $now, ':empty' => ''])
            ->orderBy('start_at', 'ASC')
            ->get() ?: [];

        $upcoming = EventHelper::expandRecurrences($candidates);

        $past = (new Model('events'))
            ->select('id, title, slug, description, location, start_at, end_at, rsvp_count, featured_image')
            ->where('status', 'published')
            ->whereNull('deleted_at')
            ->whereRaw('start_at < :now', [':now' => $now])
            ->orderBy('start_at', 'DESC')
            ->limitOffset(20, 0)
            ->get() ?: [];

        $vars = [
            'upcoming'   => $upcoming,
            'past'       => $past,
            'baseUrl'    => $this->baseUrl,
            'page_title' => 'Events',
        ];
        \App\CMS\PageCache::capture(static function () use ($vars) {
            ThemeEngine::render('modules/events/front/index', $vars);
        });
    }

    public function detail(string $slug): void
    {
        \App\CMS\PageCache::serve();

        $event = $this->loadEvent($slug);

        $rawFlash = $this->session->flash('event_rsvp_flash');
        $flash    = $rawFlash ?: [];

        // Pre-fill for logged-in members
        $member = null;
        if (\App\CMS\ModuleLoader::isEnabled('members') && \App\CMS\SiteAuth::check()) {
            $member = \App\CMS\SiteAuth::user();
        }

        $vars = [
            'event'      => $event,
            'flash'      => is_array($flash) ? $flash : [],
            'baseUrl'    => $this->baseUrl,
            'csrf_token' => $this->csrf->getToken(),
            'page_title' => $event['title'],
            'member'     => $member,
            'spots_left' => EventHelper::spotsLeft($event),
            'tickets'    => EventHelper::tickets($event),
        ];

        // A just-consumed flash message is one-time, personalized output. The RSVP
        // form (with its CSRF token) is hidden for past events, so capture()'s own
        // CSRF-based guard can't be relied on here - skip caching this render outright.
        if ($rawFlash) {
            ThemeEngine::render('modules/events/front/detail', $vars);
            return;
        }

        \App\CMS\PageCache::capture(static function () use ($vars) {
            ThemeEngine::render('modules/events/front/detail', $vars);
        });
    }

    /** POST /events/{slug}/rsvp - per-attendee registration with capacity */
    public function rsvp(string $slug): void
    {
        $token = $this->input->post('csrf_token') ?? '';
        if (!$this->csrf->validateToken($token)) {
            $this->session->set('event_rsvp_flash', ['type' => 'error', 'message' => 'Security token invalid.']);
            $this->redirect($this->baseUrl . '/events/' . $slug);
        }

        $event = $this->loadEvent($slug, false);
        if (!$event) {
            $this->redirect($this->baseUrl . '/events');
        }

        if (strtotime((string) $event['start_at']) < time() && empty($event['recurrence_rule'])) {
            $this->session->set('event_rsvp_flash', ['type' => 'error', 'message' => 'This event has already taken place.']);
            $this->redirect($this->baseUrl . '/events/' . $slug);
        }

        $name  = trim($this->input->post('name', false) ?? '');
        $email = strtolower(trim($this->input->post('email', false) ?? ''));

        if ($name === '' || mb_strlen($name) > 120 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->session->set('event_rsvp_flash', ['type' => 'error', 'message' => 'Please provide your name and a valid email address.']);
            $this->redirect($this->baseUrl . '/events/' . $slug);
        }

        // Optional ticket type (validated against the event's ticket list)
        $ticket  = trim($this->input->post('ticket', false) ?? '');
        $tickets = EventHelper::tickets($event);
        if ($tickets) {
            $names = array_map(static fn(array $t) => (string) ($t['name'] ?? ''), $tickets);
            if (!in_array($ticket, $names, true)) {
                $this->session->set('event_rsvp_flash', ['type' => 'error', 'message' => 'Please choose a ticket type.']);
                $this->redirect($this->baseUrl . '/events/' . $slug);
            }
        } else {
            $ticket = null;
        }

        $memberId = null;
        if (\App\CMS\ModuleLoader::isEnabled('members') && \App\CMS\SiteAuth::check()) {
            $memberId = \App\CMS\SiteAuth::id();
        }

        $result = Registrations::register(
            (string) $event['id'],
            ['name' => $name, 'email' => $email, 'ticket' => $ticket, 'site_user_id' => $memberId],
            Site::url($this->baseUrl)
        );
        if ($result === null) {
            $this->redirect($this->baseUrl . '/events');
        }
        $status = $result['status'];
        if ($result['already']) {
            $label = $status === 'waitlist' ? 'on the waiting list' : 'registered';
            $this->session->set('event_rsvp_flash', ['type' => 'info', 'message' => "You are already {$label} for this event."]);
            $this->redirect($this->baseUrl . '/events/' . $slug);
        }

        // The event page shows the number of free spots
        \App\CMS\PageCache::flushPages();

        \App\CMS\Hooks::dispatch('event.rsvp', [
            'event_id'    => (string) $event['id'],
            'event_slug'  => (string) $event['slug'],
            'event_title' => (string) $event['title'],
            'attendee'    => ['name' => $name, 'email' => $email, 'status' => $status, 'ticket' => $ticket],
            'rsvp_count'  => EventHelper::confirmedCount((string) $event['id']),
        ]);

        $message = $status === 'confirmed'
            ? 'You are registered! A confirmation email is on its way.'
            : 'This event is at capacity - you have been added to the waiting list and will be notified if a spot opens.';
        $this->session->set('event_rsvp_flash', ['type' => $status === 'confirmed' ? 'success' : 'info', 'message' => $message]);
        $this->redirect($this->baseUrl . '/events/' . $slug);
    }

    /** GET /events/{slug}/ical - downloadable .ics */
    public function ical(string $slug): void
    {
        $event = $this->loadEvent($slug);

        $ics = EventHelper::buildIcs($event, Site::url($this->baseUrl));

        header('Content-Type: text/calendar; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $event['slug'] . '.ics"');
        header('Content-Length: ' . strlen($ics));
        echo $ics;
        exit;
    }

    /** GET /events/rsvp/cancel?token= - cancel an RSVP, promote the waitlist */
    public function cancelRsvp(): void
    {
        $token = trim((string) ($this->input->get('token') ?? ''));

        if ($token === '' || !preg_match('/^[a-f0-9\-]{36}$/', $token)) {
            $this->redirect($this->baseUrl . '/events');
        }

        $rsvp = (new Model('event_rsvps'))
            ->where('token', $token)
            ->whereNull('deleted_at')
            ->get(1);

        if (!$rsvp || $rsvp['status'] === 'cancelled') {
            $this->session->set('event_rsvp_flash', ['type' => 'info', 'message' => 'That registration was already cancelled or does not exist.']);
            $this->redirect($this->baseUrl . '/events');
        }

        $event = (new Model('events'))->where('id', (string) $rsvp['event_id'])->whereNull('deleted_at')->get(1);

        if ($event) {
            Registrations::setStatus((string) $event['id'], (string) $rsvp['id'], 'cancelled', Site::url($this->baseUrl));
            \App\CMS\PageCache::flushPages();

            $this->session->set('event_rsvp_flash', ['type' => 'success', 'message' => 'Your registration has been cancelled.']);
            $this->redirect($this->baseUrl . '/events/' . $event['slug']);
        }

        $this->redirect($this->baseUrl . '/events');
    }

    // -- Internal ---------------------------------------------------------------

    private function loadEvent(string $slug, bool $abort = true): ?array
    {
        $event = (new Model('events'))
            ->where('slug', $slug)
            ->where('status', 'published')
            ->whereNull('deleted_at')
            ->get(1);

        if (!$event && $abort) {
            http_response_code(404);
            ThemeEngine::render('errors/404', ['page_title' => 'Not Found']);
            exit;
        }

        return $event ?: null;
    }
}
