<?php

declare(strict_types=1);

namespace App\CMS;

use Core\Http\Client;

/**
 * The visitor's IP address, for rate limits and logs.
 *
 * Forwarding headers are written by the client unless a proxy overwrites them,
 * so they count only when the direct connection comes from a trusted proxy.
 * X-Forwarded-For is read from the right: every proxy appends the address it
 * saw, so the right-most address that is not itself a proxy is the real one and
 * anything further left may be forged.
 *
 * Set TRUSTED_PROXIES (comma-separated IPs or CIDR ranges) when the proxy
 * connects from a public address, e.g. a CDN. Without it, loopback and private
 * ranges are trusted, which covers a reverse proxy on the same host or network.
 */
final class ClientIp
{
    private const DEFAULT_PROXIES = [
        '127.0.0.0/8', '10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16', '::1',
    ];

    /** @param array<string, mixed>|null $server Defaults to $_SERVER */
    public static function get(?array $server = null): string
    {
        $server ??= $_SERVER;

        $remote = trim((string) ($server['REMOTE_ADDR'] ?? ''));
        if (filter_var($remote, FILTER_VALIDATE_IP) === false) {
            return '';
        }

        Client::setTrustedProxies(self::trustedProxies());
        if (!Client::isTrustedProxy($remote)) {
            return $remote;
        }

        $hops = array_reverse(explode(',', (string) ($server['HTTP_X_FORWARDED_FOR'] ?? '')));
        $last = $remote;
        foreach ($hops as $hop) {
            $hop = trim($hop);
            if (filter_var($hop, FILTER_VALIDATE_IP) === false) {
                break;
            }
            $last = $hop;
            if (!Client::isTrustedProxy($hop)) {
                break;
            }
        }

        return $last;
    }

    /** @return list<string> */
    private static function trustedProxies(): array
    {
        $configured = getenv('TRUSTED_PROXIES');
        if ($configured === false || trim($configured) === '') {
            return self::DEFAULT_PROXIES;
        }

        return array_values(array_filter(array_map('trim', explode(',', $configured)), static fn ($p) => $p !== ''));
    }
}
