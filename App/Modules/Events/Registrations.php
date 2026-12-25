<?php

declare(strict_types=1);

namespace App\Modules\Events;

use App\CMS\Jobs;
use App\Mail\Mailer;
use App\Mail\MailMessage;
use Core\Database\Connection;
use Core\Model;

/**
 * Everything that changes who attends an event.
 *
 * Each change holds a lock on the event row, so two people cannot take the last
 * spot at the same time. The email about it is queued in the same transaction.
 */
final class Registrations
{
    /**
     * Register somebody, on the waiting list if the event is full.
     *
     * @param  array{name: string, email: string, ticket: ?string, site_user_id: ?string} $person
     * @return array{status: string, already: bool}|null null when the event no longer exists
     */
    public static function register(string $eventId, array $person, string $siteUrl): ?array
    {
        return self::locked($eventId, static function (Connection $db, array $event) use ($person, $siteUrl): array {
            $existing = Model::on($db, 'event_rsvps')
                ->where('event_id', $event['id'])->where('email', $person['email'])->get(1);
            if ($existing && $existing['deleted_at'] === null && $existing['status'] !== 'cancelled') {
                return ['status' => (string) $existing['status'], 'already' => true];
            }

            $status = self::hasRoom($db, $event) ? 'confirmed' : 'waitlist';
            $data   = $person + ['status' => $status, 'registered_at' => date('Y-m-d H:i:s')];
            if ($existing) {
                // One row per address: registering again after a cancellation reuses it
                $id = (string) $existing['id'];
                Model::on($db, 'event_rsvps')->where('id', $id)->update($data + ['deleted_at' => null, 'deleted_by' => null]);
            } else {
                $id = (string) Model::on($db, 'event_rsvps')->save($data + ['event_id' => $event['id']]);
            }

            self::notify($db, $id, $status, $siteUrl);
            self::syncCount($db, (string) $event['id']);

            return ['status' => $status, 'already' => false];
        });
    }

    /**
     * Change an attendee's status. Cancelling a confirmed one gives the spot to
     * the first on the waiting list.
     *
     * @return array{changed: bool, promoted: list<string>}|null null when the event or attendee does not exist
     * @throws \DomainException When the event is full; the message is meant for the user
     */
    public static function setStatus(string $eventId, string $rsvpId, string $to, string $siteUrl): ?array
    {
        return self::locked($eventId, static function (Connection $db, array $event) use ($rsvpId, $to, $siteUrl): ?array {
            $rsvp = Model::on($db, 'event_rsvps')
                ->where('id', $rsvpId)->where('event_id', $event['id'])->whereNull('deleted_at')->get(1);
            if (!$rsvp) {
                return null;
            }
            if ($rsvp['status'] === $to) {
                return ['changed' => false, 'promoted' => []];
            }
            if ($to === 'confirmed' && !self::hasRoom($db, $event)) {
                throw new \DomainException('Event is at capacity. Raise the limit first or cancel another attendee.');
            }

            Model::on($db, 'event_rsvps')->where('id', $rsvpId)->update(['status' => $to]);
            if ($to === 'confirmed') {
                self::notify($db, $rsvpId, $rsvp['status'] === 'waitlist' ? 'promoted' : 'confirmed', $siteUrl);
            }
            $promoted = $to === 'cancelled' && $rsvp['status'] === 'confirmed' ? self::fill($db, $event, $siteUrl) : [];
            self::syncCount($db, (string) $event['id']);

            return ['changed' => true, 'promoted' => $promoted];
        });
    }

    /**
     * Give free spots to the waiting list, for example after the limit was raised.
     *
     * @return list<string> Names of the people who got a spot
     */
    public static function promoteWaiting(string $eventId, string $siteUrl): array
    {
        return self::locked($eventId, static function (Connection $db, array $event) use ($siteUrl): array {
            $promoted = self::fill($db, $event, $siteUrl);
            self::syncCount($db, (string) $event['id']);

            return $promoted;
        }) ?? [];
    }

    /**
     * Job "events.notify": email an attendee about their registration.
     *
     * @param array{rsvp_id: string, about: string, site_url: string} $payload "about": confirmed, waitlist or promoted
     */
    public static function sendEmail(array $payload): void
    {
        $rsvp  = (new Model('event_rsvps'))->where('id', $payload['rsvp_id'])->whereNull('deleted_at')->get(1);
        $event = $rsvp ? (new Model('events'))->where('id', $rsvp['event_id'])->whereNull('deleted_at')->get(1) : null;
        if (!$event || $rsvp['status'] === 'cancelled') {
            return; // Nothing left to tell
        }

        $mailer = Mailer::make();
        if (!$mailer->send(self::message($event, $rsvp, $payload['about'], $payload['site_url']))) {
            throw new \RuntimeException($mailer->getLastError());
        }
    }

    // -- Internal ---------------------------------------------------------------

    /** Run $work(connection, event row) in a transaction that holds the event's row lock. */
    private static function locked(string $eventId, callable $work): mixed
    {
        return (new Model('events'))->transaction(static function (Model $orm) use ($eventId, $work): mixed {
            $orm->db->query('SELECT * FROM events WHERE id = :id AND deleted_at IS NULL FOR UPDATE');
            $orm->db->arrayBind([':id' => $eventId]);
            $event = $orm->db->single();

            return $event ? $work($orm->db, $event) : null;
        });
    }

    private static function confirmed(Connection $db, string $eventId): int
    {
        return (int) Model::on($db, 'event_rsvps')
            ->where('event_id', $eventId)->where('status', 'confirmed')->whereNull('deleted_at')->totalRows();
    }

    private static function hasRoom(Connection $db, array $event): bool
    {
        $max = (int) ($event['max_attendees'] ?? 0);

        return $max <= 0 || self::confirmed($db, (string) $event['id']) < $max;
    }

    /** @return list<string> */
    private static function fill(Connection $db, array $event, string $siteUrl): array
    {
        $promoted = [];
        while (self::hasRoom($db, $event)) {
            $next = Model::on($db, 'event_rsvps')
                ->where('event_id', $event['id'])->where('status', 'waitlist')->whereNull('deleted_at')
                ->orderBy('registered_at', 'ASC')->get(1);
            if (!$next) {
                break;
            }
            Model::on($db, 'event_rsvps')->where('id', $next['id'])->update(['status' => 'confirmed']);
            self::notify($db, (string) $next['id'], 'promoted', $siteUrl);
            $promoted[] = (string) $next['name'];
        }

        return $promoted;
    }

    /** events.rsvp_count holds the number of confirmed attendees for the listings. */
    private static function syncCount(Connection $db, string $eventId): void
    {
        Model::on($db, 'events')->where('id', $eventId)->update(['rsvp_count' => self::confirmed($db, $eventId)]);
    }

    private static function notify(Connection $db, string $rsvpId, string $about, string $siteUrl): void
    {
        Jobs::push('events.notify', ['rsvp_id' => $rsvpId, 'about' => $about, 'site_url' => $siteUrl], on: $db);
    }

    /** Confirmation, waiting list or promotion email with calendar and cancel links */
    private static function message(array $event, array $rsvp, string $about, string $siteUrl): MailMessage
    {
        $icalUrl   = $siteUrl . '/events/' . $event['slug'] . '/ical';
        $cancelUrl = $siteUrl . '/events/rsvp/cancel?token=' . urlencode((string) $rsvp['token']);
        $when      = date('l, F j, Y g:i A', strtotime((string) $event['start_at']));

        [$subject, $intro] = match ($about) {
            'promoted' => ['You are off the waiting list: ', 'Good news - a spot opened up and your registration is now <strong>confirmed</strong>.'],
            'waitlist' => ['Waiting list: ', 'The event is currently at capacity, so you are on the <strong>waiting list</strong>. We will email you if a spot opens.'],
            default    => ['Registration confirmed: ', 'Your registration is <strong>confirmed</strong>. We look forward to seeing you!'],
        };

        $html = '<h2>' . htmlspecialchars((string) $event['title']) . '</h2>'
            . '<p>Hi ' . htmlspecialchars((string) $rsvp['name']) . ',</p>'
            . '<p>' . $intro . '</p>'
            . '<table style="width:100%;border-collapse:collapse;margin:16px 0;font-size:13px;">'
            . '<tr><td style="padding:6px 0;color:#64748b;width:90px;">When</td><td>' . htmlspecialchars($when) . '</td></tr>'
            . (!empty($event['location']) ? '<tr><td style="padding:6px 0;color:#64748b;">Where</td><td>' . htmlspecialchars((string) $event['location']) . '</td></tr>' : '')
            . (!empty($rsvp['ticket']) ? '<tr><td style="padding:6px 0;color:#64748b;">Ticket</td><td>' . htmlspecialchars((string) $rsvp['ticket']) . '</td></tr>' : '')
            . '</table>'
            . '<p><a href="' . htmlspecialchars($icalUrl) . '" style="display:inline-block;padding:10px 20px;background:#4f46e5;color:#fff;border-radius:5px;text-decoration:none;font-weight:600;">Add to calendar (.ics)</a></p>'
            . '<p style="font-size:13px;color:#94a3b8;">Can no longer attend? <a href="' . htmlspecialchars($cancelUrl) . '">Cancel your registration</a>.</p>';

        return (new MailMessage())
            ->to((string) $rsvp['email'], (string) $rsvp['name'])
            ->subject($subject . $event['title'])
            ->htmlBody($html);
    }
}
