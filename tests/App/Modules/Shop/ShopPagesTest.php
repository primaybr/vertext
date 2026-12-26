<?php

declare(strict_types=1);

namespace Tests\App\Modules\Shop;

use App\CMS\ModuleManager;
use App\CMS\Tx;
use App\Modules\Catalog\Categories;
use App\Modules\Catalog\Groups;
use App\Modules\Shop\Channels;
use App\Modules\Shop\Collections;
use App\Modules\Shop\Controllers\Front\ShopController;
use App\Modules\Shop\Filters;
use App\Modules\Shop\Settings;
use App\Theme\ThemeEngine;
use Core\Database\Connection;
use Tests\App\Support\FixtureModule;

/** The pages visitors get, as HTML. */
final class ShopPagesTest extends ShopTestCase
{
    private bool $deployed;

    protected function setUp(): void
    {
        parent::setUp();
        $this->deployed = is_dir(ROOT . 'App/Views/modules/shop');
        (new \ReflectionMethod(ModuleManager::class, 'deployViews'))->invoke(null, ROOT . 'App/Modules/Shop', 'shop');
        (new \ReflectionProperty(ThemeEngine::class, 'resolvedTheme'))->setValue(null, 'default');
        http_response_code(200);
    }

    protected function tearDown(): void
    {
        if (!$this->deployed) {
            (new \ReflectionMethod(ModuleManager::class, 'removeViews'))->invoke(null, 'shop');
        }
        (new \ReflectionProperty(ThemeEngine::class, 'resolvedTheme'))->setValue(null, '');
        $_GET = [];
        unset($_SERVER['HTTP_USER_AGENT'], $_SERVER['HTTP_SEC_FETCH_SITE'], $_SESSION['shop_seen'], $_SESSION['user_id']);
        http_response_code(200);
        parent::tearDown();
    }

    public function testTheHomePageShowsWhatThereIs(): void
    {
        $this->assertStringContainsString('There are no products here yet.', $this->page('index'));
        $chairs = $this->category('Chairs');
        $this->sell('Armchair', '100', ['category_id' => $chairs]);
        $this->sell('Lamp', '50');
        $this->price($id = $this->sell('Sofa', '900'), [$id => [null, '700']]);
        $this->product('Hidden stool', ['sales_price' => '10']);
        $picked = Tx::run(fn(Connection $db): string => Collections::save($db, null, ['name' => 'Living room']));
        Tx::run(fn(Connection $db) => Collections::pick($db, $picked, [$id]));

        $html = $this->page('index');
        foreach (['Armchair', 'Lamp', 'Sofa', '/shop/category/chairs', '1 product', '/shop/collection/living-room', 'On sale', '/shop/products?sale=1'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->assertStringNotContainsString('Hidden stool', $html);
        $this->assertStringNotContainsString('csrf_token', $html, 'the page has to stay cacheable');
    }

    public function testAProductPageLeadsToTheMarketplaces(): void
    {
        [$shirt, $variants] = $this->shirt('100', ['description' => 'Soft <b>cotton</b>', 'brand' => 'Acme', 'specifications' => [['Fabric', 'Cotton']]]);
        $this->publish($shirt);
        $this->price($shirt, [$variants['L / Red'] => ['120', '90']], null, '2099-05-01 00:00:00');
        $shopee = array_column(Channels::list($this->db()), 'id', 'slug')['shopee'];
        Tx::run(static fn(Connection $db) => Channels::saveLinks($db, $shirt, [
            ['channel_id' => $shopee, 'product_id' => null, 'url' => 'https://shopee.co.id/shirt', 'price' => null],
            ['channel_id' => $shopee, 'product_id' => $variants['L / Red'], 'url' => 'https://shopee.co.id/shirt-l-red', 'price' => '85'],
        ]));

        $html = $this->page('product', 'shirt');
        foreach (['<h1>Shirt</h1>', 'Acme', 'Soft &lt;b&gt;cotton&lt;/b&gt;', 'Fabric', 'href="https://shopee.co.id/shirt"', 'rel="nofollow noopener"', 'name="option-1" value="Green"', 'application/ld+json'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->assertStringNotContainsString('csrf_token', $html);

        $code = $this->rows("SELECT code FROM erp_products WHERE id = '{$variants['L / Red']}'")[0]['code'];
        $html = $this->page('product', 'shirt', ['variant' => strtolower($code)]);
        $this->assertStringContainsString('href="https://shopee.co.id/shirt-l-red"', $html);
        $this->assertMatchesRegularExpression('/data-shop-text="price">[^<]*90/', $html);
        $this->assertMatchesRegularExpression('/data-shop-text="regular">[^<]*120/', $html);
        $this->assertMatchesRegularExpression('/data-shop-text="until">Sale until [^<]*2099/', $html);

        $this->assertSame(1, preg_match('#<script type="application/json" data-shop-variants>(.*?)</script>#s', $html, $match));
        $json = json_decode($match[1], true, flags: JSON_THROW_ON_ERROR);
        $this->assertCount(6, $json);
        $this->assertSame(['code', 'name', 'values', 'price', 'regular', 'until', 'weight', 'size', 'picture', 'links', 'ask'], array_keys($json[0]));
        $this->assertSame(['M', 'Red'], $json[0]['values']);
    }

    public function testNothingInternalLeavesTheShop(): void
    {
        $this->install(...$this->erp);
        FixtureModule::load('Catalog', 'Shop', 'ErpCore', 'ErpContacts', 'ErpAccounting', 'ErpInventory');
        $this->setUpCompany();
        $this->sell('Chair', '100');
        $this->sql("UPDATE erp_products SET purchase_price = 73.19 WHERE name = 'Chair'");
        $html = $this->page('product', 'chair') . $this->page('index') . $this->page('products') . $this->page('compare', null, ['items' => 'chair']) . $this->page('cards', null, ['items' => 'chair']);
        $this->assertStringContainsString('Chair', $html);
        $this->assertDoesNotMatchRegularExpression('/73[.,]19|purchase|InStock|OutOfStock|availability/i', $html);
    }

    public function testWhatIsNotInTheShopDoesNotExist(): void
    {
        $this->sell('Chair');
        $trashed = $this->sell('Table');
        $this->product('Bench');
        Tx::run(static fn(Connection $db) => \App\Modules\Catalog\Products::trash($db, $trashed));
        Tx::run(static fn(Connection $db) => Collections::save($db, null, ['name' => 'Secret', 'is_published' => 0]));
        foreach ([['product', 'table'], ['product', 'bench'], ['product', 'nothing'], ['category', 'nothing'], ['collection', 'secret'], ['collection', 'nothing']] as [$action, $slug]) {
            http_response_code(200);
            $html = $this->page($action, $slug);
            $this->assertSame(404, http_response_code(), "{$action} {$slug}");
            $this->assertStringContainsString('Page Not Found', $html);
        }
        http_response_code(200);
        $this->page('product', 'chair');
        $this->assertSame(200, http_response_code());
    }

    public function testAnOldAddressLeadsToTheNewOne(): void
    {
        $id = $this->sell('Chair');
        $this->publish($id, ['slug' => 'armchair']);
        $this->assertSame('', $this->page('product', 'chair'));
        $this->assertSame(301, http_response_code());
    }

    public function testListsCanBeFilteredSortedAndPaged(): void
    {
        [$shirt] = $this->shirt('100', ['brand' => 'Acme & Co']);
        $this->publish($shirt);
        $this->sell('Cap', '40', ['brand' => 'Hat "House"']);
        $this->sell('Scarf', '60', ['brand' => 'Acme & Co']);

        $this->assertSame(['Cap', 'Scarf', 'Shirt'], $this->shown($this->page('products', null, ['sort' => 'price'])));
        $html = $this->page('products', null, ['brand' => ['Acme & Co'], 'option' => ['Size:M']]);
        $this->assertSame(['Shirt'], $this->shown($html));
        $this->assertStringContainsString('value="Acme &amp; Co" checked', $html);
        $this->assertStringContainsString('value="Size:M" checked', $html);
        $this->assertStringContainsString('/shop/products?option%5B%5D=Size%3AM"', $html, 'each choice can be taken back alone');
        $this->assertSame(['Scarf'], $this->shown($this->page('products', null, ['min' => '50', 'max' => '99'])));
        $this->assertSame(['Cap'], $this->shown($this->page('products', null, ['q' => 'hat'])));
        $this->assertStringContainsString('No product matches your choice.', $this->page('products', null, ['q' => 'nothing like it']));

        // Nonsense in the address is ignored
        $this->assertCount(3, $this->shown($this->page('products', null, ['min' => 'abc', 'max' => ['1'], 'sort' => 'drop', 'page' => '-3', 'brand' => [['x']], 'option' => 'Size', 'q' => ["\0"], 'sale' => '2'])));
        $this->assertCount(3, $this->shown($this->page('products', null, ['q' => "\0\x01", 'page' => '99999999999999999999'])));

        Tx::run(static fn(Connection $db) => Settings::save($db, ['shop_title' => 'Shop', 'shop_per_page' => '4']));
        foreach (range(1, 6) as $i) {
            $this->sell("Mug {$i}", '5');
        }
        $html = $this->page('products', null, ['sort' => 'name', 'page' => '2']);
        $this->assertSame(['Mug 4', 'Mug 5', 'Mug 6', 'Scarf'], $this->shown($html));
        $this->assertStringContainsString('/shop/products?sort=name&amp;page=3', $html);
        $this->assertSame(['Shirt'], $this->shown($this->page('products', null, ['sort' => 'name', 'page' => '99'])));
    }

    public function testTheAddressOfAChoiceReadsBackAsTheSameChoice(): void
    {
        $filters = Filters::read(['q' => 'red  shirt', 'brand' => ['A&B', 'C'], 'option' => ['Size:M', 'Size:L', 'Colour:Dark red'], 'min' => '10', 'max' => '20.5', 'sale' => '1', 'sort' => 'price', 'page' => '3']);
        parse_str(substr(Filters::address($filters), 1), $query);
        $this->assertSame($filters, Filters::read($query));
        $this->assertSame('', Filters::address(Filters::read([])));
        $this->assertSame(['q' => ['red', 'shirt']], Filters::search($filters));
        $this->assertCount(9, Filters::chosen($filters));
    }

    public function testCategoriesAndCollectionsHaveTheirOwnPages(): void
    {
        $furniture = $this->category('Furniture');
        $chairs    = $this->category('Chairs', $furniture);
        $this->sell('Armchair', '100', ['category_id' => $chairs]);
        $this->sell('Lamp', '50');
        $html = $this->page('category', 'furniture');
        $this->assertSame(['Armchair'], $this->shown($html));
        $this->assertStringContainsString('/shop/category/chairs', $html);
        $this->assertStringContainsString('BreadcrumbList', $html);
        $this->assertMatchesRegularExpression('#shop-breadcrumb.*/shop/category/furniture#s', $this->page('category', 'chairs'));

        $id = Tx::run(static fn(Connection $db): string => Collections::save($db, null, ['name' => 'Cheap', 'description' => 'Below 60', 'rules' => ['max' => '60']]));
        $this->assertNotSame('', $id);
        $html = $this->page('collection', 'cheap');
        $this->assertSame(['Lamp'], $this->shown($html));
        $this->assertStringContainsString('Below 60', $html);
    }

    public function testQuestionsGoToTheContactPage(): void
    {
        $this->sell('Chair & Table', '0');
        $html = $this->page('product', 'chair-table');
        $this->assertStringContainsString('Ask us for the price', $html);
        $this->assertStringNotContainsString('data-shop-ask', $html, 'there is no contact page');

        FixtureModule::load('Catalog', 'Shop', 'Contact');
        $this->assertStringContainsString('/contact?subject=Question%20about%20Chair%20%26%20Table', $this->page('product', 'chair-table'));
        Tx::run(static fn(Connection $db) => Settings::save($db, ['shop_title' => 'Shop', 'shop_per_page' => '24', 'shop_ask' => '0']));
        $this->assertStringNotContainsString('data-shop-ask', $this->page('product', 'chair-table'));
    }

    public function testProductsCanBeCompared(): void
    {
        [$shirt] = $this->shirt();
        $this->publish($shirt);
        $this->sell('Mug', '5', ['weight' => '250', 'specifications' => [['Material', 'Clay']]]);
        $html = $this->page('compare', null, ['items' => 'mug,shirt,nothing,mug,../x']);
        $this->assertSame(['Mug', 'Shirt'], $this->shown($html));
        foreach (['Material', 'Clay', '250 g', 'M, L', 'compare?items=shirt"'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->assertStringContainsString('Choose products to compare', $this->page('compare'));
        $this->assertSame(['Shirt', 'Mug'], $this->shown($this->page('cards', null, ['items' => 'shirt,mug'])), 'in the order asked for');
    }

    public function testVisitsAreCountedOnceADayAndNotForStaffOrRobots(): void
    {
        $listing = $this->publish($id = $this->product('Chair', ['sales_price' => '10']));
        $shopee  = array_column(Channels::list($this->db()), 'id', 'slug')['shopee'];
        Tx::run(static fn(Connection $db) => Channels::saveLinks($db, $id, [['channel_id' => $shopee, 'product_id' => null, 'url' => 'https://shopee.co.id/chair', 'price' => null]]));
        $visit = function (string $channel = '', string $browser = 'Mozilla/5.0', string $from = 'same-origin') use ($listing): int {
            $_SERVER['HTTP_USER_AGENT']     = $browser;
            $_SERVER['HTTP_SEC_FETCH_SITE'] = $from;
            $this->assertSame('', $this->page('visit', null, ['listing' => $listing, 'channel' => $channel]));

            return (int) $this->rows('SELECT COALESCE(SUM(total), 0) AS n FROM shop_visits')[0]['n'];
        };
        $this->assertSame(0, $visit('', 'Googlebot/2.1'));
        $this->assertSame(0, $visit('', ''));
        $this->assertSame(0, $visit('', 'Mozilla/5.0', 'cross-site'));
        $this->assertSame(0, $visit('nonsense'));
        $this->assertSame(1, $visit());
        $this->assertSame(1, $visit(), 'the same visitor on the same day');
        $this->assertSame(2, $visit($shopee));
        unset($_SESSION['shop_seen']);
        $this->assertSame(3, $visit());
    }

    private function category(string $name, ?string $parent = null): string
    {
        return Tx::run(static fn(Connection $db): string => Categories::save($db, null, ['name' => $name, 'parent_id' => $parent]));
    }

    private function page(string $action, ?string $slug = null, array $query = []): string
    {
        $_GET                   = $query;
        $_SERVER['REQUEST_URI'] = '/shop' . ($slug === null ? "/{$action}" : "/{$action}/{$slug}");
        ob_start();
        try {
            (new ShopController())->{$action}(...($slug === null ? [] : [$slug]));
        } finally {
            $html = (string) ob_get_clean();
        }

        return $html;
    }

    /** @return list<string> Names on the cards */
    private function shown(string $html): array
    {
        preg_match_all('#class="shop-card-name"><a [^>]*>([^<]*)</a>#', $html, $matches);

        return $matches[1];
    }
}
