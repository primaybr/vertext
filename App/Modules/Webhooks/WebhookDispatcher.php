<?php

declare(strict_types=1);

namespace App\Modules\Webhooks;

use App\CMS\Hooks;
use App\CMS\Jobs;
use Core\Model;

/**
 * Sends CMS events to the subscribed endpoints.
 *
 * Every event dispatched through App\CMS\Hooks arrives in onEvent(), which queues
 * one background job per endpoint. A delivery that does not get a 2xx answer is
 * tried again with growing pauses, always under the same delivery_id.
 */
class WebhookDispatcher
{
    /** Not dispatched by the CMS; sent by the "Test" button only. */
    private const PING = 'ping';

    /** @return array<string, string> Events an endpoint can subscribe to: name => label */
    public static function events(): array
    {
        return Hooks::events();
    }

    /** Listener for every event ("*" in module.json). */
    public static function onEvent(array $payload, string $event): void
    {
        self::dispatch($event, $payload);
    }

    /**
     * Queue an event for all enabled endpoints subscribed to it. Modules should
     * call App\CMS\Hooks::dispatch() instead, which also reaches other listeners.
     */
    public static function dispatch(string $event, array $payload): void
    {
        $endpoints = (new Model('webhook_endpoints'))->select('id, events')->where('enabled', 1)->get() ?: [];

        foreach ($endpoints as $endpoint) {
            if (!in_array($event, json_decode($endpoint['events'] ?? '[]', true) ?: [], true)) {
                continue;
            }
            Jobs::push('webhooks.deliver', [
                'endpoint_id' => (string) $endpoint['id'],
                'delivery_id' => self::newDeliveryId(),
                'event'       => $event,
                'data'        => $payload,
            ]);
        }
    }

    /** Job handler: one delivery attempt. Throws when it failed, so that it is retried. */
    public static function deliverJob(array $job): void
    {
        $endpoint = (new Model('webhook_endpoints'))->where('id', $job['endpoint_id'])->where('enabled', 1)->get(1);
        if (!$endpoint) {
            return; // deleted or switched off since the event
        }

        $result = self::deliver($endpoint, $job['event'], $job['data'], $job['delivery_id']);
        if (!$result['success']) {
            throw new \RuntimeException(
                "\"{$endpoint['name']}\": " . ($result['response_code'] > 0 ? "HTTP {$result['response_code']}" : 'no response')
            );
        }
    }

    /** Send the test event to one endpoint and wait for the answer. */
    public static function ping(string $endpointId, array $payload): array
    {
        $endpoint = (new Model('webhook_endpoints'))->where('id', $endpointId)->get(1);

        return $endpoint
            ? self::deliver($endpoint, self::PING, $payload, self::newDeliveryId())
            : ['success' => false, 'response_code' => 0, 'duration_ms' => 0];
    }

    private static function newDeliveryId(): string
    {
        return bin2hex(random_bytes(8));
    }

    private static function deliver(array $ep, string $event, array $payload, string $deliveryId): array
    {
        $body = json_encode([
            'event'       => $event,
            'delivery_id' => $deliveryId,
            'data'        => $payload,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);

        $sig = 'sha256=' . hash_hmac('sha256', $body, $ep['secret'] ?? '');

        $code     = 0;
        $respBody = '';
        $success  = false;

        try {
            if (!function_exists('curl_init')) {
                throw new \RuntimeException('cURL not available.');
            }

            $ch = curl_init($ep['url']);
            curl_setopt_array($ch, [
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => $body,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 10,
                CURLOPT_HTTPHEADER     => [
                    'Content-Type: application/json',
                    'X-Vertext-Event: '     . $event,
                    'X-Vertext-Delivery: '  . $deliveryId,
                    'X-Vertext-Signature: ' . $sig,
                    'User-Agent: Vertext-Webhooks/0.0.1',
                ],
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
            ]);

            $start    = microtime(true);
            $respBody = (string) curl_exec($ch);
            $elapsed  = (int) ((microtime(true) - $start) * 1000);
            $code     = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlErr  = curl_error($ch);

            if ($curlErr) {
                $respBody = 'cURL error: ' . $curlErr;
            }

            $success = $code >= 200 && $code < 300;
        } catch (\Throwable $e) {
            $respBody = $e->getMessage();
            $elapsed  = 0;
        }

        // Log the delivery
        try {
            $log = new Model('webhook_logs');
            $log->save([
                'endpoint_id'   => $ep['id'],
                'event'         => $event,
                'payload'       => $body,
                'response_code' => $code,
                'response_body' => mb_substr($respBody, 0, 500),
                'duration_ms'   => $elapsed ?? 0,
                'success'       => $success,
            ]);
        } catch (\Throwable) {}

        return [
            'success'       => $success,
            'response_code' => $code,
            'duration_ms'   => $elapsed ?? 0,
        ];
    }
}
