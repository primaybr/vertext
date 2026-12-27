<?php

declare(strict_types=1);

namespace Tests\App\Modules\Shop;

use App\CMS\Hooks;
use App\CMS\ModuleManager;
use App\CMS\Tx;
use App\Modules\Catalog\Categories;
use App\Modules\Catalog\Groups;
use App\Modules\Catalog\Products;
use App\Modules\ErpCore\Tax;
use App\Modules\Shop\Collections;
use App\Modules\Shop\Listings;
use App\Modules\Shop\Module;
use App\Modules\Shop\Prices;
use App\Modules\Shop\Storefront;
use Core\Database\Connection;
use Core\Model;
use Tests\App\Support\FixtureModule;

/** What is in the shop, and at which price. */
final class ShopTest extends ShopTestCase
{
    public function testOnlyPublishedProductsAreInTheShop(): void
    {
        $id = $this->product('Chair', ['sales_price' => '100']);
        $this->assertSame([], $this->names());
        $this->assertNull(Storefront::find($this->db(), 'chair'));

        $this->publish($id);
        $this->assertSame(['Chair'], $this->names());
        $this->assertSame('100.00', $this->offers('chair')['P00001']['price']);

        $this->publish($id, ['status' => 'draft']);
        $this->assertSame([], $this->names());
        $this->assertNull(Storefront::find($this->db(), 'chair'));

        $this->publish($id);
        $this->product('Chair', ['is_active' => 0], $id);
        $this->assertSame([], $this->names(), 'inactive in the catalogue');
        $this->assertNull(Storefront::find($this->db(), 'chair'));

        $this->product('Chair', ['is_active' => 1], $id);
        $this->assertSame(['Chair'], $this->names());
        Tx::run(static fn(Connection $db) => Products::trash($db, $id));
        $this->assertSame([], $this->names());
        $this->assertNull(Storefront::find($this->db(), 'chair'));
        $this->assertRefused('no longer in the catalogue', static fn(Connection $db) => Listings::save($db, $id, ['status' => 'published']));
    }

    public function testAProductWithVariantsIsOneProductInTheShop(): void
    {
        [$id, $variants] = $this->shirt();
        $this->product('Table');
        $this->assertSame([['Shirt', 'group', 6], ['Table', 'product', 1]], array_map(static fn(array $row): array => [$row['name'], $row['kind'], $row['variants']], Listings::list($this->db())));

        $this->publish($id);
        $this->price($id, [$variants['L / Green'] => ['140']]);
        $row = Storefront::products($this->db(), [])[0];
        $this->assertSame(['Shirt', 'shirt', '100', '140', 6], [$row['name'], $row['slug'], (string) (int) $row['price'], (string) (int) $row['price_to'], $row['variants']]);
        $this->assertSame(['M / Red', 'M / Blue', 'M / Green', 'L / Red', 'L / Blue', 'L / Green'],
            array_map(static fn(array $offer): string => implode(' / ', $offer['values']), Storefront::find($this->db(), 'shirt')['offers']), 'in the order of the options');

        $this->product('', ['is_active' => 0], $variants['M / Red']);
        $this->assertCount(5, Storefront::find($this->db(), 'shirt')['offers']);
        $this->assertRefused('no longer in the catalogue', static fn(Connection $db) => Listings::save($db, $variants['M / Blue'], ['status' => 'published']));
    }

    public function testAnAddressStaysValid(): void
    {
        $chair = $this->sell('Chair');
        $this->publish($chair, ['slug' => 'Oak Chair!']);
        $this->assertSame(['moved' => ['slug' => 'oak-chair', 'variant' => '']], Storefront::find($this->db(), 'chair'));
        $this->publish($chair, ['slug' => 'chair']);
        $this->assertSame('Chair', Storefront::find($this->db(), 'chair')['name']);
        $this->assertSame('chair', Storefront::find($this->db(), 'oak-chair')['moved']['slug']);

        $this->sell('Chair 2');
        $this->publish($other = $this->product('Chair'));
        $this->assertSame('chair-3', Listings::item($this->db(), $other)['slug'], 'two products never share an address');

        // The product becomes a variant of another one
        [$shirt, $variants] = $this->shirt();
        $this->publish($shirt);
        $this->product('', ['is_active' => 1], $variants['M / Red']);
        Tx::run(static function (Connection $db) use ($variants, $shirt, $chair): void {
            Products::trash($db, $variants['M / Red']);
            Groups::attach($db, $shirt, $chair, ['Size' => 'M', 'Colour' => 'Red']);
        });
        $this->assertSame(['slug' => 'shirt', 'variant' => 'P00001'], Storefront::find($this->db(), 'chair')['moved']);
        $this->assertSame(['Chair', 'Chair 2', 'Shirt'], $this->names(), 'the other chair is still there');
    }

    public function testPricesAndSales(): void
    {
        $id    = $this->sell('Chair', '100');
        $now   = fn(): array => array_map(static fn(mixed $v): mixed => is_string($v) ? (string) (float) $v : $v, array_intersect_key($this->offers('chair')['P00001'], ['regular' => 1, 'price' => 1, 'on_sale' => 1]));
        $this->assertSame(['regular' => '100', 'price' => '100', 'on_sale' => false], $this->sorted($now()));

        $this->price($id, [$id => ['120', '90']]);
        $this->assertSame(['regular' => '120', 'price' => '90', 'on_sale' => true], $this->sorted($now()));

        $this->price($id, [$id => [null, '90']], $this->in(60), $this->in(120));
        $this->assertSame(['regular' => '100', 'price' => '100', 'on_sale' => false], $this->sorted($now()), 'it begins in an hour, in the timezone of the site');
        $this->price($id, [$id => [null, '90']], $this->in(-60), $this->in(1));
        $this->assertTrue($now()['on_sale']);
        $this->sql("UPDATE shop_prices SET sale_until = '" . $this->in(-1) . "'");
        $this->assertFalse($now()['on_sale'], 'it is over');

        $this->price($id, [$id => [null, '90']]);
        $this->product('Chair', ['sales_price' => '80'], $id);
        $this->assertSame(['regular' => '80', 'price' => '80', 'on_sale' => false], $this->sorted($now()), 'nobody pays more because of a sale');

        $this->price($id, [$id => [null]]);
        $this->product('Chair', ['sales_price' => '0'], $id);
        $this->assertNull($this->offers('chair')['P00001']['price'], 'without a price, not for free');

        foreach (['more than zero' => [['0'], null], 'lower than the price' => [[null, '5'], null], 'lower than $ 50.00' => [['50', '50'], null], 'end after it begins' => [['50', '40'], $this->in(-5)]] as $message => [$pair, $until]) {
            $this->assertRefused($message, static fn(Connection $db) => Prices::save($db, $id, [$id => ['price' => $pair[0], 'sale_price' => $pair[1] ?? null]], null, $until));
        }
    }

    public function testASaleForManyProducts(): void
    {
        $furniture = Tx::run(static fn(Connection $db): string => Categories::save($db, null, ['name' => 'Furniture']));
        $chairs    = Tx::run(static fn(Connection $db): string => Categories::save($db, null, ['name' => 'Chairs', 'parent_id' => $furniture]));
        $this->sell('Chair', '99.99', ['category_id' => $chairs]);
        $this->sell('Lamp', '50');
        $this->sell('Sofa', '0', ['category_id' => $furniture]);
        $this->product('Hidden', ['sales_price' => '10', 'category_id' => $chairs]);
        $sale = static fn(array $set, ?int $percent, ?string $until = null): int => Tx::run(static fn(Connection $db): int => Prices::sale($db, [$set], $percent, null, $until));

        $this->assertSame(1, $sale(['category_id' => $furniture], 25, $this->in(60)), 'what has no price or is not in the shop is left out');
        $this->assertSame('74.9900', $this->offers('chair')['P00001']['price']);
        $this->assertSame(['Chair'], $this->names(['sale' => true]));

        $this->assertSame(2, $sale([], 10));
        $this->assertSame('89.9900', $this->offers('chair')['P00001']['price'], 'off the regular price, not off the sale before');
        $this->assertSame(1, $sale(['category_id' => $chairs], null));
        $this->assertSame(['Lamp'], $this->names(['sale' => true]));
        $this->assertRefused('1 to 95', static fn(Connection $db) => Prices::sale($db, [[]], 100));
    }

    public function testFilters(): void
    {
        [$shirt, $variants] = $this->shirt('100', ['brand' => 'Acme']);
        $this->publish($shirt);
        $this->price($shirt, [$variants['L / Red'] => ['200']]);
        $this->product('', ['is_active' => 0], $variants['M / Green']);
        $this->sell('Mug', '30', ['brand' => 'Bolt', 'description' => 'Holds a red drink']);
        $this->sell('100% cotton bag', '20', ['code' => 'BAG-1']);

        $this->assertSame(['Shirt'], $this->names(['options' => ['Size' => ['L'], 'Colour' => ['Red', 'Blue']]]));
        $this->assertSame([], $this->names(['options' => ['Size' => ['M'], 'Colour' => ['Green']]]), 'no variant has both');
        $this->assertSame([], $this->names(['options' => ['Size' => ['L'], 'Colour' => ['Red']], 'max' => '150']), 'the price of that variant counts');
        $this->assertSame(['Mug', 'Shirt'], $this->names(['min' => '25']));
        $this->assertSame(['Mug', 'Shirt'], $this->names(['brands' => ['Acme', 'Bolt']]));
        $this->assertSame(['Mug'], $this->names(['q' => ['red', 'mug']]));
        $this->assertSame(['100% cotton bag'], $this->names(['q' => ['0%']]));
        $this->assertSame(['100% cotton bag'], $this->names(['q' => ['bag-1']]));
        $this->assertSame(['100% cotton bag', 'Mug', 'Shirt'], $this->names([], 'price'));
        $this->assertSame(['Shirt', 'Mug', '100% cotton bag'], $this->names([], 'price-desc'));
        $this->assertSame(2, Storefront::count($this->db(), [['min' => '25'], ['brands' => ['Acme', 'Bolt']]]));

        $facets = Storefront::facets($this->db(), []);
        $this->assertSame(['Acme' => 1, 'Bolt' => 1], $facets['brands']);
        $this->assertSame(['Size' => ['M' => 1, 'L' => 1], 'Colour' => ['Red' => 1, 'Blue' => 1, 'Green' => 1]], $facets['options']);
        $this->assertSame([20.0, 200.0, false], [(float) $facets['min'], (float) $facets['max'], $facets['sale']]);
        $this->assertSame(['brands' => [], 'options' => [], 'min' => null, 'max' => null, 'sale' => false], Storefront::facets($this->db(), [['slugs' => []]]));
    }

    public function testCategoriesCountWhatIsBelowThem(): void
    {
        [$top, $below, $empty] = Tx::run(static function (Connection $db): array {
            $top = Categories::save($db, null, ['name' => 'Furniture']);

            return [$top, Categories::save($db, null, ['name' => 'Chairs', 'parent_id' => $top]), Categories::save($db, null, ['name' => 'Empty'])];
        });
        $this->sell('Chair', '1', ['category_id' => $below]);
        $this->product('Hidden', ['category_id' => $empty]);
        $this->assertSame(['Furniture' => 1, 'Chairs' => 1], array_column(Storefront::categories($this->db()), 'total', 'name'));
        $this->assertSame(['Chair'], $this->names(['category_id' => $top]));

        $this->sell('Stool', '1', ['category_id' => $below]);
        $this->sell('Lamp');
        $this->assertSame(['Stool'], array_column(Storefront::related($this->db(), Storefront::find($this->db(), 'chair')), 'name'));
        $this->assertSame([], Storefront::related($this->db(), Storefront::find($this->db(), 'lamp')), 'nothing in common');
    }

    public function testCollections(): void
    {
        $a = $this->sell('A', '10', ['brand' => 'Acme']);
        $b = $this->sell('B', '20', ['brand' => 'Acme']);
        $c = $this->sell('C', '30');
        $save = static fn(array $data, ?string $id = null): string => Tx::run(static fn(Connection $db): string => Collections::save($db, $id, $data));

        $picked = $save(['name' => 'Our favourites']);
        Tx::run(static fn(Connection $db) => Collections::pick($db, $picked, [$c, $a, $c]));
        $collection = Collections::bySlug($this->db(), 'our-favourites');
        $this->assertSame(['C', 'A'], $this->names(Collections::set($collection), Collections::sort($collection)));
        $this->publish($c, ['status' => 'draft']);
        $this->assertSame(['A'], $this->names(Collections::set($collection), Collections::sort($collection)));
        $this->assertSame(['C', 'A'], array_column(Collections::picked($this->db(), $picked), 'name'));

        $cheap = $save(['name' => 'Cheap', 'rules' => ['brands' => ['Acme'], 'max' => '15', 'sale' => false]]);
        $rule  = Collections::bySlug($this->db(), 'cheap');
        $this->assertSame(['A'], $this->names(Collections::set($rule)));
        $this->price($b, [$b => [null, '12']]);
        $this->assertSame(['A', 'B'], $this->names(Collections::set($rule)), 'the collection follows its products');
        $this->assertRefused('follow from its conditions', static fn(Connection $db) => Collections::pick($db, $cheap, [$a]));
        $this->assertRefused('at least one condition', static fn(Connection $db) => Collections::save($db, null, ['name' => 'X', 'rules' => ['sale' => false]]));

        $save(['is_published' => 0], $cheap);
        $this->assertNull(Collections::bySlug($this->db(), 'cheap'));
        $this->assertSame(['Our favourites'], array_column(Collections::list($this->db(), true), 'name'));
        Tx::run(static fn(Connection $db) => Collections::trash($db, $picked));
        $this->assertSame([], Collections::list($this->db(), true));
    }

    public function testTheShopAnnouncesWhatChanged(): void
    {
        $id      = $this->product('Chair', ['sales_price' => '10']);
        $changes = [];
        Hooks::listen('content.changed', static function (array $payload) use (&$changes): void { $changes[] = [$payload['table'], count($payload['ids'])]; });

        $this->publish($id);
        $this->assertSame([['shop_listings', 1]], $changes);
        $this->price($id, [$id => ['12']]);
        $this->product('Chair', ['description' => 'New'], $id);
        $this->assertSame([['shop_listings', 1], ['shop_listings', 1], ['shop_listings', 1]], $changes, 'also when the catalogue changes');
        $this->product('Other');
        $this->assertCount(3, $changes, 'nothing visitors can see');
    }

    public function testWithTheErpItsSalesTaxIsPartOfThePrice(): void
    {
        $this->sell('Before', '100');
        $this->install(...$this->erp);
        FixtureModule::load('Catalog', 'Shop', 'ErpCore', 'ErpContacts', 'ErpAccounting', 'ErpInventory');
        $this->setUpCompany();
        $tax  = $this->rows("SELECT id FROM erp_taxes WHERE deleted_at IS NULL ORDER BY code LIMIT 1")[0]['id'];
        $rate = Tax::rateOn($this->db(), $tax, date('Y-m-d'));
        foreach (['99999', '12345', '1'] as $i => $price) {
            $id    = $this->sell("Taxed {$i}", $price, ['sales_tax_id' => $tax, 'purchase_price' => '7654321']);
            $offer = array_values($this->offers("taxed-{$i}"))[0];
            $this->assertSame(Tax::calculate($price, $rate)['gross'], bcadd($offer['price'], '0', 4), 'as on an invoice');
            $this->assertStringNotContainsString('7654321', json_encode(Storefront::find($this->db(), "taxed-{$i}")), 'what the shop paid stays inside');
        }
        $this->price($id, [$id => ['5000']]);
        $this->assertSame('5000.0000', array_values($this->offers('taxed-2'))[0]['price'], 'a price of the shop is final');
        $this->assertSame(['Before', 'Taxed 0', 'Taxed 1', 'Taxed 2'], $this->names(), 'the products from before are still there');
    }

    public function testNothingButTheCatalogueIsNeeded(): void
    {
        $manifest = json_decode((string) file_get_contents(ROOT . 'App/Modules/Shop/module.json'), true);
        $this->assertSame(['catalog'], $manifest['requires']['modules']);
        foreach (glob(ROOT . 'App/Modules/Shop/{*,*/*,*/*/*}.{php,js,json}', GLOB_BRACE) as $file) {
            $this->assertDoesNotMatchRegularExpression('/Modules\\\\Erp|erp-|erp_(?!products|product_categories|units)|has_history|purchase_price|\bstock_/', (string) file_get_contents($file), $file);
        }
        $this->sell('Chair');
        $this->uninstall(new Module());
        $this->assertSame([['name' => 'Chair']], $this->rows('SELECT name FROM erp_products'), 'the products stay when the shop goes');
        $this->assertSame([], $this->rows("SELECT slug FROM permissions WHERE module = 'shop' UNION ALL SELECT key FROM settings WHERE grp = 'shop' UNION ALL SELECT slug FROM roles WHERE slug LIKE 'shop-%'"));
        $this->install(new Module());
        $this->assertSame(['shop-designer', 'shop-editor', 'shop-manager'], array_column($this->rows("SELECT slug FROM roles WHERE slug LIKE 'shop-%' ORDER BY slug"), 'slug'));
        $this->assertEqualsCanonicalizing(['shop-designer', 'shop-editor', 'shop-manager'], array_values(array_filter(array_keys(ModuleManager::declaredRoles()), static fn(string $slug): bool => str_starts_with($slug, 'shop-'))));
    }

    private function sorted(array $values): array
    {
        return array_replace(array_flip(['regular', 'price', 'on_sale']), $values);
    }
}
