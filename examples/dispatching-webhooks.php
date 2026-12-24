<?php
/**
 * Sending events to webhook endpoints from a module
 *
 * Dispatch an event with App\CMS\Hooks after a change is saved. If the Webhooks
 * module is enabled, it queues one background job per subscribed endpoint, signs
 * the payload with HMAC-SHA256, and repeats failed deliveries. Your module does not
 * need to check whether Webhooks is installed.
 */

use App\CMS\Hooks;

// ------------------------------------------------------------------
// 1. Declare the events in App/Modules/Shop/module.json
//    This is what puts them in the endpoint's subscription form.
// ------------------------------------------------------------------
//
//    "events": {
//        "order.placed":    "Order Placed",
//        "order.cancelled": "Order Cancelled"
//    }

// ------------------------------------------------------------------
// 2. Dispatch once the change is saved
// ------------------------------------------------------------------
class OrdersController extends \App\Controllers\Admin\BaseController
{
    protected string $module = 'shop';

    public function cancel(string $id): void
    {
        $this->requirePermission('orders.cancel');
        if (!$this->csrf->validateToken($this->input->post('csrf_token') ?? '')) {
            $this->json(['success' => false, 'message' => 'Security token invalid.'], 403);
        }

        // The status check makes a double click dispatch only once
        $changed = $this->db('orders')->where('id', $id)->where('status', 'open')
            ->update(['status' => 'cancelled']);

        if ($changed > 0) {
            Hooks::dispatch('order.cancelled', ['id' => $id]);
        }

        $this->json(['success' => true, 'message' => 'Order cancelled.']);
    }
}

// ------------------------------------------------------------------
// 3. Reacting to an event in another module
// ------------------------------------------------------------------
//
//    module.json:  "listeners": { "order.cancelled": "Stock::release" }

final class Stock
{
    public static function release(array $payload, string $event): void
    {
        // $payload['id'] is the cancelled order. Queue a job for anything slow:
        // \App\CMS\Jobs::push('my-module.release', $payload);
    }
}

// ------------------------------------------------------------------
// 4. Verifying the signature on your receiver
// ------------------------------------------------------------------
// Every POST includes X-Vertext-Signature: sha256={hmac}
// Verify it before trusting the payload:
//
// $body     = file_get_contents('php://input');
// $expected = 'sha256=' . hash_hmac('sha256', $body, YOUR_ENDPOINT_SECRET);
// $received = $_SERVER['HTTP_X_VERTEXT_SIGNATURE'] ?? '';
//
// if (!hash_equals($expected, $received)) {
//     http_response_code(401);
//     exit;
// }
//
// $payload = json_decode($body, true);
// // $payload['event']       - event slug
// // $payload['delivery_id'] - the same for every attempt; ignore one you already handled
// // $payload['data']        - event-specific data
