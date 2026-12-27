<?php

declare(strict_types=1);

namespace Tests\App\Modules\Shop;

use App\CMS\Currency;
use App\CMS\Tx;
use App\Modules\Catalog\Categories;
use App\Modules\Catalog\Groups;
use App\Modules\Catalog\Products;
use App\Modules\Media\Module as MediaModule;
use App\Modules\Media\Support\Images;
use App\Modules\Shop\Channels;
use App\Modules\Shop\Collections;
use App\Modules\Shop\Samples;
use App\Modules\Shop\Settings;
use App\Modules\Shop\Setup;
use Core\Database\Connection;
use Core\Model;
use Tests\App\Support\FixtureModule;

/** The first setup of the shop, and the products to try it with. */
final class SetupTest extends ShopTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->install(new MediaModule());
        $this->sql('DELETE FROM media_files', "DELETE FROM settings WHERE key = 'default_locale'");
        FixtureModule::load('Catalog', 'Shop', 'Media');
    }

    protected function tearDown(): void
    {
        foreach ($this->rows('SELECT * FROM media_files') as $file) {
            Images::delete($file);
        }
        $this->sql('DROP TABLE IF EXISTS test_documents', 'DELETE FROM media_files', "DELETE FROM settings WHERE key = 'default_locale'");
        parent::tearDown();
    }

    public function testTheSetupIsDoneOnce(): void
    {
        $this->assertTrue(Setup::isDue($this->db()));
        [$shopee, $tokopedia] = array_column(Channels::list($this->db()), 'id');
        $this->assertSame(0, $this->setUpShop('Toko Maju', '', 'IDR', [$tokopedia]));

        $this->assertFalse(Setup::isDue($this->db()));
        $this->assertSame('Toko Maju', Settings::all()['shop_title']);
        $this->assertSame('24', Settings::all()['shop_per_page'], 'the rest stays');
        $this->assertSame(['Tokopedia'], array_column(Channels::list($this->db(), true), 'name'));
        $this->assertCount(5, Channels::list($this->db()));
        Currency::forget();
        $this->assertEquals(['currency_code' => 'IDR', 'currency_symbol' => 'Rp', 'currency_decimals' => 0, 'decimal_separator' => ',', 'thousands_separator' => '.'], Currency::current());

        $this->assertRefused('already been set up', static fn(Connection $db) => Setup::run($db, 'Again', '', 'USD', [$shopee]));
        $this->assertSame('Toko Maju', Settings::all()['shop_title']);
    }

    public function testAShopWithProductsNeedsNoSetup(): void
    {
        $this->sell('Chair');
        $this->assertFalse(Setup::isDue($this->db()));
    }

    public function testWhatIsWrongChangesNothing(): void
    {
        $this->assertRefused('needs a name', static fn(Connection $db) => Setup::run($db, ''));
        $this->assertRefused('Choose a currency', static fn(Connection $db) => Setup::run($db, 'Shop', '', 'XXX'));
        $this->assertRefused('Choose the products', static fn(Connection $db) => Setup::run($db, 'Shop', 'everything'));
        $this->assertTrue(Setup::isDue($this->db()));
        $this->assertCount(5, Channels::list($this->db(), true));
    }

    public function testTheProductsOfTheCatalogueCanAllBeShown(): void
    {
        $this->product('Chair');
        $this->product('Table');
        $this->assertFalse(Samples::fit($this->db()));
        $this->assertRefused('while the catalogue is empty', static fn(Connection $db) => Setup::run($db, 'Shop', 'samples'));
        $this->assertSame(2, $this->setUpShop('Shop', 'all'));
        $this->assertSame(['Chair', 'Table'], $this->names());
        $this->assertFalse(Samples::present($this->db()));
    }

    public function testACommonCurrencyIsAlwaysValid(): void
    {
        foreach (array_keys(Currency::COMMON) as $code) {
            Currency::check($currency = Currency::common($code));
            $this->assertLessThanOrEqual(8, mb_strlen($currency['currency_symbol']));
        }
    }

    public function testSampleProductsUseTheNewCurrencyAndTheLanguageOfTheSite(): void
    {
        $this->sql("INSERT INTO settings (key, value, type, grp, label) VALUES ('default_locale', 'id', 'string', 'general', 'x')");
        $this->assertSame(6, $this->setUpShop('Toko', 'samples', 'IDR'));

        $this->assertSame(['Buku Catatan Linen', 'Kaos Katun', 'Lilin Kedelai', 'Mug Keramik', 'Pot Terakota', 'Tas Kanvas'], $this->names());
        $shirt = $this->offers('kaos-katun');
        $this->assertCount(6, $shirt);
        $this->assertSame('150000', $shirt['SAMPLE-SHIRT-M-PUTIH']['price'], 'without decimals at once');
        $this->assertSame([100000, 80000], array_map(intval(...), [$this->offers('tas-kanvas')['SAMPLE-TOTE']['regular'], $this->offers('tas-kanvas')['SAMPLE-TOTE']['price']]));
        $this->assertSame(['Pilihan Kami'], array_column(Collections::list($this->db(), true), 'name'));
        $this->assertSame(4, Collections::list($this->db())[0]['products']);
        $this->assertSame(['Alat Tulis', 'Pakaian', 'Rumah'], array_values(Categories::options($this->db())));
    }

    public function testSampleProductsHaveTheirPictures(): void
    {
        $this->setUpShop('Shop', 'samples');
        $files = array_column($this->rows('SELECT * FROM media_files'), null, 'id');
        $this->assertCount(7, $files);
        foreach ($files as $file) {
            foreach (['filename', 'thumbnail_path', 'medium_path'] as $size) {
                $this->assertFileExists(Images::path($file[$size]));
            }
            $this->assertSame(['image/webp', 1000], [$file['mime_type'], (int) $file['width']]);
            $this->assertNotSame('', $file['alt_text']);
        }
        foreach (['SAMPLE-SHIRT-S-NAVY' => 'sample-shirt-navy.webp', 'SAMPLE-SHIRT-L-WHITE' => 'sample-shirt-white.webp', 'SAMPLE-MUG' => 'sample-mug.webp'] as $code => $name) {
            $images = json_decode($this->rows("SELECT images FROM erp_products WHERE code = '{$code}'")[0]['images'], true);
            $this->assertSame([$name], array_map(static fn(string $id): string => $files[$id]['original_name'], $images));
        }
    }

    public function testRemovingTheSamplesLeavesNothingBehind(): void
    {
        $this->setUpShop('Shop', 'samples');
        $files = $this->rows('SELECT * FROM media_files');
        $this->assertTrue(Samples::present($this->db()));
        Tx::run(Samples::remove(...));

        $this->assertFalse(Samples::present($this->db()));
        foreach (['erp_products', 'catalog_product_groups', 'erp_product_categories', 'shop_listings', 'shop_prices', 'shop_collections', 'media_files'] as $table) {
            $this->assertSame([], $this->rows("SELECT * FROM {$table}"), $table);
        }
        foreach ($files as $file) {
            foreach (['filename', 'thumbnail_path', 'medium_path'] as $size) {
                $this->assertFileDoesNotExist(Images::path($file[$size]));
            }
        }
        $this->assertFalse(Setup::isDue($this->db()), 'the setup is not asked again');
        $this->assertRefused('no sample products', Samples::remove(...));
    }

    public function testRemovingTheSamplesKeepsWhatIsYours(): void
    {
        $this->setUpShop('Shop', 'samples');
        $home  = array_search('Home', Categories::options($this->db()), true);
        $mug   = json_decode($this->rows("SELECT images FROM erp_products WHERE code = 'SAMPLE-MUG'")[0]['images'], true);
        $group = $this->rows('SELECT id FROM catalog_product_groups')[0]['id'];
        $this->sell('Chair', '100', ['category_id' => $home, 'images' => $mug]);
        $own = $this->product('Old Shirt', ['code' => 'OWN']);
        Tx::run(static function (Connection $db) use ($group, $own): void {
            Groups::save($db, $group, ['options' => [['name' => 'Size', 'values' => ['S', 'M', 'L', 'XL']], ['name' => 'Colour', 'values' => ['Navy', 'White']]]]);
            Groups::attach($db, $group, $own, ['Size' => 'XL', 'Colour' => 'Navy']);
        });
        $pot = $this->rows("SELECT id FROM erp_products WHERE code = 'SAMPLE-POT'")[0]['id'];
        Tx::run(static fn(Connection $db) => Products::trash($db, $pot)); // one is in the trash already
        Tx::run(Samples::remove(...));

        $this->assertSame(['Chair', 'Cotton T-Shirt - XL / Navy'], array_column($this->rows('SELECT name FROM erp_products WHERE group_id IS NULL AND deleted_at IS NULL ORDER BY name'), 'name'));
        $this->assertCount(2, $this->rows('SELECT id FROM erp_products'));
        $this->assertSame(['Clothing', 'Home'], array_values(Categories::options($this->db())), 'those with something of yours');
        $this->assertSame($mug, array_column($this->rows('SELECT id FROM media_files'), 'id'), 'the picture is used by the chair');
        $this->assertSame(['Chair'], $this->names());
    }

    public function testASampleInADocumentStopsTheRemoval(): void
    {
        $this->setUpShop('Shop', 'samples');
        $this->sql('CREATE TABLE test_documents (product_id UUID NOT NULL REFERENCES erp_products(id) ON DELETE RESTRICT)', "INSERT INTO test_documents SELECT id FROM erp_products WHERE code = 'SAMPLE-MUG'");
        $this->assertRefused('used in a document', Samples::remove(...));
        $this->assertCount(6, $this->names());
        $this->assertTrue(Samples::present($this->db()));
        $this->assertCount(7, $this->rows('SELECT id FROM media_files'));
        $this->sql('DROP TABLE test_documents');
    }

    public function testNoFilesStayBehindWhenAddingFails(): void
    {
        $before = glob(Images::path(date('Y/m')) . '/*') ?: [];
        $this->sql('ALTER TABLE shop_prices ADD CONSTRAINT test_fails CHECK (sale_price IS NULL)');
        try {
            Tx::run(static fn(Connection $db) => Setup::run($db, 'Shop', 'samples'));
            $this->fail('It should fail in the database.');
        } catch (\Throwable $e) {
            $this->assertStringContainsString('test_fails', $e->getMessage() . $e->getPrevious()?->getMessage());
        }
        $this->sql('ALTER TABLE shop_prices DROP CONSTRAINT test_fails');
        $this->assertSame($before, glob(Images::path(date('Y/m')) . '/*') ?: []);
        $this->assertSame([], $this->rows('SELECT id FROM erp_products'));
        $this->assertTrue(Setup::isDue($this->db()));
    }

    public function testSamplesWorkWithoutTheMediaModule(): void
    {
        FixtureModule::load('Catalog', 'Shop');
        $this->assertSame(6, $this->setUpShop('Shop', 'samples'));
        $this->assertSame([], $this->rows('SELECT id FROM media_files'));
        Tx::run(Samples::remove(...));
        $this->assertSame([], $this->names());
    }

    public function testWithTheErpItsCompanyDecidesAboutTheCurrency(): void
    {
        $this->install(...$this->erp);
        $this->setUpCompany();
        FixtureModule::load('Catalog', 'Shop', 'Media', 'ErpCore', 'ErpContacts', 'ErpAccounting', 'ErpInventory');
        $this->assertRefused('company profile', static fn(Connection $db) => Setup::run($db, 'Shop', '', 'USD'));
        $this->assertSame(6, $this->setUpShop('Shop', 'samples'));
        $this->assertSame('70000', $this->offers('ceramic-mug')['SAMPLE-MUG']['price']);
        Tx::run(Samples::remove(...));
        $this->assertSame([], $this->rows('SELECT id FROM erp_products'));
    }

    private function setUpShop(string $title, string $products = '', ?string $currency = null, ?array $channels = null): int
    {
        $count = Tx::run(static fn(Connection $db): int => Setup::run($db, $title, $products, $currency, $channels));
        (new Model('settings'))->clearAllCache();

        return $count;
    }
}
