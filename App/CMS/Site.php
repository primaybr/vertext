<?php

declare(strict_types=1);

namespace App\CMS;

/** Facts about this site that code outside a web request needs too. */
final class Site
{
    /**
     * Absolute URL of the site without a trailing slash: the "Site URL" setting,
     * else $fallback. A controller passes its base URL, which is only a path and
     * is completed with the host of the request. Background jobs have no request,
     * so whatever queues them has to store the URL.
     *
     * The visitor chooses the host of a request. For links that carry a password
     * reset token, call this without a fallback and refuse an empty result.
     */
    public static function url(string $fallback = ''): string
    {
        try {
            $row = (new \Core\Model('settings'))->select('value')->where('key', 'site_url')->get(1);
            $url = trim((string) ($row['value'] ?? ''));
        } catch (\Throwable) {
            $url = '';
        }

        if ($url === '' && func_num_args() > 0) {
            $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
            $url  = match (true) {
                (bool) preg_match('#^https?://#i', $fallback) => $fallback,
                $host !== '' => (new \Core\Http\URI())->getProtocol() . $host . $fallback,
                default      => '',
            };
        }

        return rtrim($url, '/');
    }
}
