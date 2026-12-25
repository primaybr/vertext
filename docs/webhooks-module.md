# Webhooks Module

The Webhooks module (`slug: webhooks`, version 0.0.5) delivers signed outgoing HTTP POST payloads to external URLs when CMS events occur, with an admin UI for managing endpoints and viewing delivery logs.

## Features

- Outgoing webhooks to any publicly accessible HTTPS endpoint
- HMAC-SHA256 payload signing (`X-Vertext-Signature` header)
- Admin UI to create, edit, and delete endpoints; subscribe each to specific events
- Delivery logs: last 50 deliveries per endpoint with HTTP status, duration, and response preview
- Test ping button to verify an endpoint is reachable before real events fire
- Delivered by a background job after the request, with up to 5 attempts, so a slow or broken endpoint never holds up a visitor

## Installation

Go to **Admin → Modules** and click **Install** next to Webhooks. Creates two tables and seeds 2 permissions.

## Database Tables

**`webhook_endpoints`**:

| Column | Type | Description |
|--------|------|-------------|
| `id` | UUID | Primary key |
| `name` | VARCHAR | Human-readable label (e.g. "Slack Notifications") |
| `url` | VARCHAR | Payload URL (must be https) |
| `secret` | VARCHAR | HMAC secret - store securely on the receiver side |
| `events` | TEXT | JSON array of subscribed event slugs |
| `enabled` | BOOLEAN | Whether to deliver events to this endpoint |
| `created_at` | TIMESTAMP | Creation time |
| `updated_at` | TIMESTAMP | Last modification |

**`webhook_logs`**:

| Column | Type | Description |
|--------|------|-------------|
| `id` | UUID | Primary key |
| `endpoint_id` | UUID | FK → webhook_endpoints (CASCADE DELETE) |
| `event` | VARCHAR | Event slug that triggered delivery |
| `payload` | TEXT | JSON body sent |
| `response_code` | SMALLINT | HTTP status code received (0 on network error) |
| `response_body` | TEXT | First 500 chars of response body |
| `duration_ms` | INTEGER | Round-trip time in milliseconds |
| `success` | BOOLEAN | `true` if HTTP 2xx was received |
| `created_at` | TIMESTAMP | Delivery time |

## Admin Routes

| Method | Path | Description |
|--------|------|-------------|
| GET | `/admin/webhooks` | Endpoint list |
| GET | `/admin/webhooks/create` | Create endpoint form |
| POST | `/admin/webhooks/store` | Save new endpoint |
| GET | `/admin/webhooks/{id}/edit` | Edit endpoint form |
| POST | `/admin/webhooks/{id}/update` | Update endpoint |
| POST | `/admin/webhooks/{id}/delete` | Delete endpoint (logs cascade) |
| GET | `/admin/webhooks/{id}/logs` | Delivery log for an endpoint |
| POST | `/admin/webhooks/{id}/test` | Send a test `ping` event immediately |

## Permissions

| Permission slug | Description |
|----------------|-------------|
| `webhooks.view` | View endpoint list and delivery logs |
| `webhooks.manage` | Create, edit, and delete endpoints |

Both permissions are auto-granted to the Administrator role on install.

## Available Events

The list comes from the enabled modules, each of which declares its events in `module.json`:

| Event slug | Module | When it fires |
|------------|--------|---------------|
| `post.published` | Blog | A post becomes published: directly, by bulk action, or when its scheduled time comes |
| `post.deleted` | Blog | A post is moved to trash |
| `page.published` | Pages | A page becomes published, directly or when its scheduled time comes |
| `page.deleted` | Pages | A page is deleted |
| `media.uploaded` | Media | A file is added to the library, including an edited copy of an image |
| `media.deleted` | Media | A file is deleted from the library |
| `form.submitted` | Forms | A visitor submits a form |
| `contact.submitted` | Contact | A visitor sends a message through the contact form |
| `newsletter.subscribed` | Newsletter | A subscription becomes active |
| `newsletter.unsubscribed` | Newsletter | A subscriber unsubscribes |
| `campaign.sent` | Newsletter | A campaign has been sent |
| `event.rsvp` | Events | Someone registers for an event |
| `user.registered` | Members | A site member registers |
| `ping` | - | Test event sent from the admin UI |

Saving a post or page that is already published fires nothing.

## Delivery and Retries

Each event becomes one background job per subscribed endpoint. With
[cron](going-to-production.md#4-cron) running, jobs start within a minute; without it, right after
the response to the request that caused the event.

A delivery counts as successful when the endpoint answers with a 2xx status within 10 seconds.
Otherwise it is tried again after 1 minute, 5 minutes, 30 minutes and 2 hours, then listed as failed
under **Admin > Background Jobs**, where it can be started again. Every attempt carries the same
`delivery_id`. An endpoint can receive the same delivery twice, for instance when it did the work but
answered too late, so receivers should ignore an ID they have already handled.

## Payload Format

Every delivery sends a JSON body:

```json
{
    "event": "post.published",
    "delivery_id": "a1b2c3d4-...",
    "data": {
        "id": "...",
        "title": "My Post",
        "slug": "my-post",
        "status": "published"
    }
}
```

The `data` object shape depends on the event. The `delivery_id` is the same for every attempt of one delivery.

## Signature Verification

Every request includes the header:

```
X-Vertext-Signature: sha256={HMAC-SHA256 of raw JSON body}
X-Vertext-Event: post.published
X-Vertext-Delivery: a1b2c3d4-...
```

To verify the signature in your receiver:

```php
$body      = file_get_contents('php://input');
$secret    = 'your-endpoint-secret';
$expected  = 'sha256=' . hash_hmac('sha256', $body, $secret);
$signature = $_SERVER['HTTP_X_VERTEXT_SIGNATURE'] ?? '';

if (!hash_equals($expected, $signature)) {
    http_response_code(401);
    exit;
}

$payload = json_decode($body, true);
```

Always use `hash_equals()` to prevent timing attacks.

## Dispatching Events from Your Module

Declare the event in your `module.json`, which also adds it to the subscription form:

```json
"events": { "invoice.paid": "Invoice Paid" }
```

Then dispatch it once the change is saved:

```php
use App\CMS\Hooks;

Hooks::dispatch('invoice.paid', ['id' => $invoice['id'], 'number' => $invoice['number']]);
```

Your module does not need to know whether Webhooks is installed. See
[Events, Jobs and Scheduled Tasks](module-system.md#events-jobs-and-scheduled-tasks) and
[examples/dispatching-webhooks.php](../examples/dispatching-webhooks.php).

## Notes

- The `ping` event is only sent by the admin test button. It is sent at once and not retried.
- Logs are retained indefinitely, one row per attempt. Old entries accumulate until manually cleared.
