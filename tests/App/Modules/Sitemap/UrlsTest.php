<?php

declare(strict_types=1);

namespace Tests\App\Modules\Sitemap;

use App\Modules\Sitemap\Urls;
use Core\Model;
use Tests\App\Support\DatabaseTestCase;
use Tests\App\Support\FixtureModule;

final class UrlsTest extends DatabaseTestCase
{
    private const SITE = 'https://example.com';

    protected function setUp(): void
    {
        parent::setUp();
        $db = (new Model('settings'))->db;
        foreach (['Media', 'Pages', 'Events', 'Gallery', 'Videos', 'Sitemap'] as $module) {
            (new ("App\\Modules\\{$module}\\Module")())->install($db);
        }
        $this->truncate(['posts', 'pages', 'events', 'galleries', 'videos']);
        foreach (['posts', 'pages', 'galleries', 'videos'] as $table) {
            foreach (['live' => 'published', 'draft' => 'draft'] as $slug => $status) {
                (new Model($table))->save(['title' => $slug, 'slug' => $slug, 'status' => $status]
                    + ($table === 'posts' ? ['body' => 'x'] : []) + ($table === 'videos' ? ['embed_url' => 'https://example.com/v'] : []));
            }
        }
        (new Model('events'))->save(['title' => 'live', 'slug' => 'live', 'status' => 'published', 'start_at' => date('Y-m-d H:i:s')]);
        (new Model('pages'))->save(['title' => 'live', 'slug' => 'live', 'status' => 'published', 'lang' => 'id']);
    }

    protected function tearDown(): void
    {
        \App\CMS\ModuleLoader::refresh();
        (new Model('settings'))->where('grp', 'sitemap')->delete();
        parent::tearDown();
    }

    public function testEveryEnabledModuleAddsItsAddresses(): void
    {
        FixtureModule::load('Blog', 'Pages', 'Events', 'Gallery', 'Videos', 'Sitemap');
        $this->assertSame(['blog' => 'Blog posts', 'pages' => 'Pages', 'events' => 'Events', 'gallery' => 'Gallery', 'videos' => 'Videos'], Urls::sources());
        $this->assertSame(['/', '/blog', '/blog/live', '/events', '/events/live', '/gallery', '/gallery/live', '/id/live', '/live', '/videos', '/videos/live'], $this->paths());
    }

    public function testDisabledAndExcludedModulesAreLeftOut(): void
    {
        FixtureModule::load('Pages', 'Videos', 'Sitemap');
        (new Model('settings'))->where('key', 'sitemap_include_videos')->delete();
        (new Model('settings'))->save(['key' => 'sitemap_include_videos', 'value' => '0', 'grp' => 'sitemap']);
        $this->assertSame(['/', '/id/live', '/live'], $this->paths());
    }

    public function testOneBrokenModuleDoesNotEmptyTheSitemap(): void
    {
        $pages = json_decode((string) file_get_contents(ROOT . 'App/Modules/Pages/module.json'), true);
        FixtureModule::enable(['name' => 'Fixture', 'sitemap' => ['label' => 'Fixture', 'handler' => 'Missing::urls']], ['pages' => $pages]);
        $log = ini_set('error_log', $file = (string) tempnam(sys_get_temp_dir(), 'log'));
        try {
            $this->assertSame(['/', '/id/live', '/live'], $this->paths());
            $this->assertStringContainsString('fixture', (string) file_get_contents($file));
        } finally {
            ini_set('error_log', (string) $log);
            unlink($file);
        }
    }

    /** @return list<string> */
    private function paths(): array
    {
        $paths = array_map(static fn(array $url): string => str_replace(self::SITE, '', $url['loc']), Urls::all(self::SITE));
        sort($paths);

        return $paths;
    }
}
