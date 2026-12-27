<?php

declare(strict_types=1);

namespace Tests\App\Modules\Shop;

use App\CMS\ModuleLoader;
use App\CMS\ModuleManager;
use App\CMS\Tx;
use App\Modules\Shop\Channels;
use App\Modules\Shop\Collections;
use App\Modules\Shop\Controllers\Front\ShopController;
use App\Modules\Shop\Customizer;
use App\Modules\Shop\Module;
use App\Modules\ThemeCustomizer\Contexts;
use App\Modules\ThemeCustomizer\Module as CustomizerModule;
use App\Modules\ThemeCustomizer\Templates;
use App\Theme\ThemeEngine;
use Core\Database\Connection;
use Tests\App\Support\FixtureModule;

/** The pages of the shop as someone designed them. */
final class ShopCustomizerTest extends ShopTestCase
{
    private array $deployed = [];

    protected function setUp(): void
    {
        parent::setUp();
        (new CustomizerModule())->install($this->db());
        $this->sql('DELETE FROM theme_landing_blocks');
        $this->reset();
        foreach (['Shop' => 'shop', 'ThemeCustomizer' => 'theme-customizer'] as $directory => $slug) {
            if (!is_dir(ROOT . "App/Views/modules/{$slug}")) {
                $this->deployed[] = $slug;
            }
            (new \ReflectionMethod(ModuleManager::class, 'deployViews'))->invoke(null, ROOT . "App/Modules/{$directory}", $slug);
        }
        (new \ReflectionProperty(ThemeEngine::class, 'resolvedTheme'))->setValue(null, 'default');
        FixtureModule::load('Catalog', 'Shop', 'ThemeCustomizer');
    }

    protected function tearDown(): void
    {
        foreach ($this->deployed as $slug) {
            (new \ReflectionMethod(ModuleManager::class, 'removeViews'))->invoke(null, $slug);
        }
        (new \ReflectionProperty(ThemeEngine::class, 'resolvedTheme'))->setValue(null, '');
        $this->reset();
        $_GET = [];
        unset($_SERVER['REQUEST_URI']);
        http_response_code(200);
        parent::tearDown();
    }

    public function testNothingChangesUntilSomethingIsPublished(): void
    {
        $this->sell('Chair', '100', ['category_id' => $this->category('Seats')]);
        $with = [$this->page('index'), $this->page('products'), $this->page('product', 'chair')];
        $this->design('home', [['type' => 'banner', 'headline' => 'Only a draft']], false);
        $this->assertSame($with[0], $this->page('index'));

        FixtureModule::load('Catalog', 'Shop'); // without the customizer
        $css = static fn(string $html): string => (string) preg_replace('/<link[^>]*>|<img[^>]*class="site-logo-img"[^>]*>/', '', $html);
        $this->assertSame(array_map($css, $with), array_map($css, [$this->page('index'), $this->page('products'), $this->page('product', 'chair')]));
    }

    public function testTheHomePageHasTheChosenSectionsInTheirOrder(): void
    {
        $seats = $this->category('Seats');
        $this->sell('Armchair', '100', ['category_id' => $seats]);
        $this->sell('Lamp', '50');
        $id = Tx::run(static fn(Connection $db): string => Collections::save($db, null, ['name' => 'Cheap', 'rules' => ['max' => '60']]));
        $this->design('home', [
            ['type' => 'slider', 'items' => [['image' => '/a.jpg', 'headline' => 'Slide "one"', 'button_text' => 'Go', 'button_link' => '/shop/products'], ['headline' => 'Slide two'], []], 'side' => 'center'],
            ['type' => 'products', 'source' => 'newest', 'category' => $seats, 'headline' => 'Sit down', 'layout' => 'row'],
            ['type' => 'collection', 'collection' => $id],
            ['type' => 'banner', 'headline' => 'Not for you', 'hidden' => true],
            ['type' => 'countdown', 'headline' => 'Soon over', 'until' => date('Y-m-d\TH:i', time() + 86400)],
            ['type' => 'countdown', 'headline' => 'Long over', 'until' => '2020-01-01T00:00'],
            ['type' => 'marketplaces', 'items' => [['name' => 'My <b>store</b> & "co"', 'link' => 'https://shopee.co.id/me'], ['name' => 'Here', 'link' => '/contact']]],
            ['type' => 'marketplaces'],
            ['type' => 'rich-text', 'html' => '<p>Our <strong>story</strong></p>'],
            ['type' => 'categories', 'pictures' => 'large', 'count' => false],
        ]);
        $html = $this->page('index');
        $last = -1;
        foreach (['Slide &quot;one&quot;', 'Slide two', 'Sit down', 'Armchair', 'Cheap', 'Lamp', 'Soon over', 'My store &amp; &quot;co&quot;', 'Tokopedia', 'Our <strong>story</strong>', 'shop-categories-large'] as $text) {
            $at = strpos($html, $text);
            $this->assertNotFalse($at, $text);
            $this->assertGreaterThan($last, $at, "{$text} is in its place");
            $last = $at;
        }
        foreach (['Not for you', 'Long over', 'data-tc-section', 'name="q"', 'csrf_token', ' style="', '1 product'] as $text) {
            $this->assertStringNotContainsString($text, $html);
        }
        $this->assertSame(1, substr_count($html, '<h1'), 'a page needs a title even without the section that has one');
        $this->assertStringContainsString('/shop/category/seats', $html);
        $this->assertSame(1, preg_match('#href="https://shopee.co.id/me" target="_blank" rel="noopener"#', $html));
    }

    public function testWhatIsGoneLeavesNoGap(): void
    {
        $this->sell('Lamp');
        $id = Tx::run(static fn(Connection $db): string => Collections::save($db, null, ['name' => 'Old', 'rules' => ['max' => '9999']]));
        $this->design('home', [['type' => 'collection', 'collection' => $id], ['type' => 'products', 'category' => $this->category('Empty')]]);
        $this->assertStringContainsString('Old', $this->page('index'));
        Tx::run(static fn(Connection $db): array => Collections::trash($db, $id));
        $html = $this->page('index');
        $this->assertStringNotContainsString('shop-section', $html);

        // The editor says why, and does not turn the choice into another one
        Templates::preview([]);
        $this->assertStringContainsString('There is no published collection with products here.', $this->page('index'));
        $this->assertStringContainsString('No product in the shop matches this.', $this->page('index'));
        $this->assertSame('', Templates::editing($this->context(), 'home')['sections'][0]['collection']);
    }

    public function testListsAndProductPagesKeepTheirMainPart(): void
    {
        foreach (range(1, 5) as $i) {
            $this->sell("Lamp {$i}", (string) $i);
        }
        $this->design('category', [['type' => 'banner', 'headline' => 'Welcome to our lamps'], ['type' => 'recent']]);
        $this->assertSame(['banner', 'recent', 'list'], array_column(Templates::sections('shop', 'category'), 'type'));
        $html = $this->page('products');
        $this->assertStringContainsString('Welcome to our lamps', $html);
        $this->assertStringContainsString('Lamp 5', $html);
        $html = $this->page('products', null, ['min' => '3']);
        $this->assertStringNotContainsString('Welcome to our lamps', $html, 'someone who filters is past the introduction');
        $this->assertStringContainsString('Lamp 5', $html);

        $this->design('product', [['type' => 'cta-banner', 'headline' => 'Free advice'], ['type' => 'product-main']]);
        $html = $this->page('product', 'lamp-1');
        $this->assertStringContainsString('<h1>Lamp 1</h1>', $html);
        $this->assertStringContainsString('Free advice', $html);
        $this->assertStringNotContainsString('You may also like', $html);
        $this->assertStringContainsString('data-listing="', $html);
    }

    public function testTheLookAppliesEverywhere(): void
    {
        $this->price($id = $this->sell('Chair', '100'), [$id => [null, '80']]);
        $this->publish($id, ['badge' => 'Top']);
        $html = $this->page('products');
        foreach (['shop-cards-plain', 'shop-columns-auto', 'shop-filters-side', '>Sale</span>', '>Top</span>'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->design('settings', [['type' => 'settings', 'card' => 'framed', 'ratio' => 'portrait', 'columns' => '4', 'sale' => 'percent', 'badges' => false, 'filters' => 'top', 'fit' => 'contain']]);
        foreach ([$this->page('products'), $this->page('index'), $this->page('compare', null, ['items' => 'chair'])] as $html) {
            foreach (['shop-cards-framed', 'shop-ratio-portrait', 'shop-columns-4', 'shop-filters-top', 'shop-whole-pictures', '>-20%</span>'] as $text) {
                $this->assertStringContainsString($text, $html);
            }
            $this->assertStringNotContainsString('>Top</span>', $html);
        }
        $this->assertStringContainsString('>-20%</span>', $this->page('cards', null, ['items' => 'chair']));
        $this->design('settings', [['type' => 'settings', 'sale' => 'none']]);
        $html = $this->page('products');
        $this->assertStringNotContainsString('shop-badge-sale', $html);
        $this->assertStringContainsString('<s>', $html);
    }

    public function testMarketplacesCanBeInTheOrderOfTheirPrice(): void
    {
        $this->publish($id = $this->product('Chair', ['sales_price' => '100']));
        $channels = array_column(Channels::list($this->db()), 'id', 'slug');
        $link     = static fn(string $slug, string $url, ?string $price): array => ['channel_id' => $channels[$slug], 'product_id' => null, 'url' => $url, 'price' => $price];
        Tx::run(static fn(Connection $db) => Channels::saveLinks($db, $id, [$link('shopee', 'https://shopee.co.id/x', null), $link('tokopedia', 'https://tokopedia.com/x', '95'), $link('lazada', 'https://lazada.co.id/x', '90')]));
        $order = function (): array {
            preg_match_all('/shop-channel-([a-z]+)"/', $this->page('product', 'chair'), $match);

            return $match[1];
        };
        $this->assertSame(['shopee', 'tokopedia', 'lazada'], $order());
        $this->design('settings', [['type' => 'settings', 'buttons' => 'price']]);
        $this->assertSame(['lazada', 'tokopedia', 'shopee'], $order());
    }

    public function testTheAnnouncementIsWhereItShouldBe(): void
    {
        $bar = static function (string $address): string {
            $_SERVER['REQUEST_URI'] = $address;

            return ThemeEngine::slot('announcement', 'http://site.test/web');
        };
        $this->assertSame('', $bar('/web/shop'));
        $this->design('announcement', [['type' => 'announcement', 'text' => 'Sale <b>now</b> & here', 'link_text' => 'Look', 'link' => '/shop/products?sale=1']]);
        $this->assertSame('Sale now &amp; here <a href="http://site.test/web/shop/products?sale=1">Look</a>', $bar('/web/shop/products?page=2'));
        $this->assertSame('', $bar('/web/shopping'));
        $this->assertSame('', $bar('/web/blog'));
        $this->design('announcement', [['type' => 'announcement', 'text' => 'Everywhere', 'where' => 'site']]);
        $this->assertSame('Everywhere', $bar('/web/blog'));
        FixtureModule::load('Catalog', 'Shop');
        $this->assertSame('', $bar('/web/blog'));
    }

    public function testThePreviewShowsDraftsOfAllPages(): void
    {
        $show = static function (string $template, string $page = ''): string {
            ob_start();
            Customizer::preview($template, $page, '');

            return (string) ob_get_clean();
        };
        Templates::preview([]);
        $this->assertStringContainsString('Page Not Found', $show('product'), 'there is no product to show');
        http_response_code(200);
        $this->sell('Chair');
        $this->design('settings', [['type' => 'settings', 'card' => 'centered']], false);
        $this->design('home', [['type' => 'shop-header', 'headline' => 'Draft name'], ['type' => 'recent'], ['type' => 'slider']], false);
        Templates::preview(['shop/announcement' => [['type' => 'announcement', 'text' => 'Not saved yet']]]);
        foreach (['Draft name', 'shop-cards-centered', 'Not saved yet', 'Add a slide.', 'data-tc-section="1" data-tc-label="Recently viewed"', 'Chair', 'preview-mode.js'] as $text) {
            $this->assertStringContainsString($text, $show('announcement'));
        }
        $this->assertStringContainsString('<h1>Chair</h1>', $show('product'));
        $this->assertStringContainsString('<h1>Chair</h1>', $show('settings', 'product'));
        $this->assertStringContainsString('data-shop-filter', $show('category'));
    }

    public function testEveryTemplateCanBeSavedAsItStarts(): void
    {
        $this->sell('Chair');
        $this->assertIsString(serialize($this->context())); // the template cache serializes what a view receives
        foreach ($this->context()['templates'] as $template => $settings) {
            $sections = Templates::editing($this->context(), $template)['sections'];
            $this->assertNotSame([], $sections);
            $this->assertSame($sections, Contexts::clean($this->context(), $template, json_decode(json_encode($sections), true)), $template);
            foreach ($settings['sections'] as $type) {
                $this->assertArrayHasKey($type, $this->context()['types'], $template);
                $this->assertTrue(($view = $this->context()['types'][$type]['view']) === '' || is_file(ROOT . "App/Views/{$view}.php"), $view);
            }
        }
        $before = [$this->page('index'), $this->page('products'), $this->page('product', 'chair')];
        foreach (['home', 'category', 'product', 'settings', 'announcement'] as $template) {
            $this->design($template, Templates::editing($this->context(), $template)['sections']);
        }
        $this->assertSame($before, [$this->page('index'), $this->page('products'), $this->page('product', 'chair')]);
    }

    public function testAnUpdateAddsTheNewRightWithoutReturningOthers(): void
    {
        $this->sql("DELETE FROM permissions WHERE slug = 'shop.customize'", "DELETE FROM roles WHERE slug = 'shop-designer'", "UPDATE settings SET value = CAST(value AS JSONB) - 'shop-designer' WHERE key = 'erp_roles'",
            "DELETE FROM role_permissions WHERE role_id = (SELECT id FROM roles WHERE slug = 'shop-manager') AND permission_id = (SELECT id FROM permissions WHERE slug = 'shop.prices')");
        $rights = fn(string $role): array => array_column($this->rows("SELECT p.slug FROM role_permissions rp JOIN roles r ON r.id = rp.role_id JOIN permissions p ON p.id = rp.permission_id WHERE r.slug = '{$role}' AND p.module = 'shop' ORDER BY p.slug"), 'slug');
        foreach ([1, 2] as $_) {
            (new Module())->upgrade($this->db(), '0.0.1');
            $this->assertSame(['shop.channels', 'shop.customize', 'shop.listings', 'shop.settings', 'shop.view'], $rights('shop-manager'));
            $this->assertSame(['shop.customize', 'shop.view'], $rights('shop-designer'));
            $this->assertSame(['shop.channels', 'shop.listings', 'shop.view'], $rights('shop-editor'));
        }
    }

    public function testTheMenuLeadsToTheCustomizerOnlyWhileThereIsOne(): void
    {
        $this->install(new Module());
        $paths = static fn(): array => array_merge(...array_map(static fn(array $item): array => array_column($item['subnav'], 'path'), ModuleLoader::navItems()));
        $this->sql("DELETE FROM modules WHERE slug IN ('shop', 'theme-customizer')", "INSERT INTO modules (name, slug, directory, version, status) VALUES ('Shop', 'shop', 'Shop', '1', 'enabled')");
        (new \Core\Model('modules'))->clearAllCache();
        ModuleLoader::refresh();
        $this->assertContains('/admin/shop', $paths());
        $this->assertNotContains('/admin/theme-customizer/sections/shop', $paths());
        $this->sql("INSERT INTO modules (name, slug, directory, version, status) VALUES ('Theme Customizer', 'theme-customizer', 'ThemeCustomizer', '1', 'enabled')");
        (new \Core\Model('modules'))->clearAllCache();
        ModuleLoader::refresh();
        try {
            $this->assertContains('/admin/theme-customizer/sections/shop', $paths());
        } finally {
            $this->sql("DELETE FROM modules WHERE slug IN ('shop', 'theme-customizer')");
            (new \Core\Model('modules'))->clearAllCache();
        }
    }

    public function testWithoutTheShopItsPagesAreForgotten(): void
    {
        $this->design('home', [['type' => 'recent']]);
        $this->uninstall(new Module());
        $this->assertSame([], $this->rows("SELECT id FROM theme_landing_blocks WHERE context = 'shop'"));
        $this->install(new Module());
    }

    private function context(): array
    {
        return Contexts::get('shop');
    }

    private function design(string $template, array $sections, bool $publish = true): void
    {
        $revision = Templates::editing($this->context(), $template)['revision'];
        Tx::run(fn(Connection $db): array => $publish ? Templates::publish($db, $this->context(), $template, $sections, $revision) : Templates::saveDraft($db, $this->context(), $template, $sections, $revision));
        Customizer::reset();
    }

    private function reset(): void
    {
        Templates::reset();
        Customizer::reset();
    }

    private function category(string $name): string
    {
        return Tx::run(static fn(Connection $db): string => \App\Modules\Catalog\Categories::save($db, null, ['name' => $name]));
    }

    private function page(string $action, ?string $slug = null, array $query = []): string
    {
        $_GET = $query;
        ob_start();
        $slug === null ? (new ShopController())->$action() : (new ShopController())->$action($slug);

        return (string) ob_get_clean();
    }
}
