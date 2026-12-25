<?php

declare(strict_types=1);

namespace Tests\App\CMS;

use App\CMS\NavHelper;
use App\CMS\PageCache;
use Core\Model;
use Tests\App\Support\DatabaseTestCase;
use Tests\App\Support\FixtureModule;

final class NavHelperTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        (new \App\Modules\Navigation\Module())->install((new Model('settings'))->db);
        $this->truncate(['nav_menus', 'nav_items', 'modules']);
        $menu = (string) (new Model('nav_menus'))->save(['name' => 'Primary', 'slug' => 'primary']);
        foreach ([
            ['label' => 'Shop', 'type' => 'custom', 'url' => '/gallery'],
            ['label' => 'Gallery', 'type' => 'module', 'url' => '/gallery'],
            ['label' => 'Videos', 'type' => 'module', 'url' => '/videos'],
            ['label' => 'About', 'type' => 'page', 'page_slug' => 'about'],
        ] as $order => $item) {
            (new Model('nav_items'))->save($item + ['menu_id' => $menu, 'sort_order' => $order]);
        }
    }

    protected function tearDown(): void
    {
        \App\CMS\ModuleLoader::refresh();
        $this->forget();
        parent::tearDown();
    }

    public function testLinksToDisabledModulesAreLeftOut(): void
    {
        $this->assertSame(['Shop', 'Videos'], $this->labels(['navigation', 'videos']));
        $this->assertSame(['Shop', 'Gallery', 'About'], $this->labels(['navigation', 'gallery', 'pages']));
    }

    private function labels(array $enabled): array
    {
        $this->forget();
        FixtureModule::set(array_fill_keys($enabled, []), []);

        return array_column(NavHelper::getMenu('primary'), 'label');
    }

    private function forget(): void
    {
        NavHelper::flush();
        PageCache::forgetFragment(null);
    }
}
