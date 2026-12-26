<?php

declare(strict_types=1);

namespace App\Modules\Sitemap\Controllers;

use Core\Model;
use App\CMS\Site;
use App\Modules\Sitemap\Urls;

class SitemapController extends \Core\Controller
{
    public function index(): void
    {
        $urls = Urls::all(Site::url($this->baseUrl));

        header('Content-Type: application/xml; charset=utf-8');
        header('Cache-Control: public, max-age=3600');

        echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

        foreach ($urls as $entry) {
            echo "  <url>\n";
            echo '    <loc>' . htmlspecialchars($entry['loc'], ENT_XML1 | ENT_QUOTES, 'UTF-8') . "</loc>\n";
            if (!empty($entry['lastmod'])) {
                echo '    <lastmod>' . htmlspecialchars($entry['lastmod'], ENT_XML1, 'UTF-8') . "</lastmod>\n";
            }
            if (!empty($entry['changefreq'])) {
                echo '    <changefreq>' . $entry['changefreq'] . "</changefreq>\n";
            }
            if (!empty($entry['priority'])) {
                echo '    <priority>' . $entry['priority'] . "</priority>\n";
            }
            echo "  </url>\n";
        }

        echo '</urlset>';
        exit;
    }

    public function robots(): void
    {
        header('Content-Type: text/plain; charset=utf-8');

        $siteUrl = Site::url($this->baseUrl);
        $extra   = [];

        try {
            $row   = (new Model('settings'))->select('value')->where('key', 'robots_extra_disallow')->where('grp', 'sitemap')->get(1);
            $lines = explode("\n", $row['value'] ?? '');
            foreach ($lines as $line) {
                $line = trim($line);
                if ($line !== '') {
                    $extra[] = $line;
                }
            }
        } catch (\Throwable) {}

        echo "User-agent: *\n";
        echo "Disallow: /admin/\n";
        foreach ($extra as $path) {
            echo 'Disallow: ' . $path . "\n";
        }
        echo "\n";
        echo 'Sitemap: ' . $siteUrl . "/sitemap.xml\n";
        exit;
    }
}
