<?php

declare(strict_types=1);

namespace Tests\App\Modules\Catalog;

use App\CMS\Currency;
use App\CMS\ModuleLoader;
use App\CMS\Money;
use App\CMS\Trash;
use App\CMS\Tx;
use App\Modules\Catalog\Module;
use App\Modules\Catalog\Products;
use App\Modules\ErpAccounting\Module as AccountingModule;
use App\Modules\ErpContacts\Module as ContactsModule;
use App\Modules\ErpCore\Company;
use App\Modules\ErpCore\Module as CoreModule;
use App\Modules\ErpCore\Money as ErpMoney;
use App\Modules\ErpCore\Setup;
use App\Modules\ErpInventory\Module as InventoryModule;
use App\Modules\ErpInventory\Products as Stocked;
use App\Modules\ErpInventory\Stock;
use Core\Database\Connection;
use Core\Model;
use Tests\App\Support\DatabaseTestCase;
use Tests\App\Support\FixtureModule;

/** The catalogue without the ERP, and what happens when one joins or leaves the other. */
final class CatalogTest extends DatabaseTestCase
{
    /** Of the ERP, in the order of installation */
    private array $erp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->erp = [new CoreModule(), new ContactsModule(), new AccountingModule(), new InventoryModule()];
        // A table may be missing after another test class, so first complete, then remove everything
        $this->install(new Module(), ...$this->erp);
        $this->uninstall(new Module(), ...$this->erp);
        $this->forgetCurrency();
        $this->install(new Module());
        FixtureModule::load('Catalog');
    }

    protected function tearDown(): void
    {
        $this->install(new Module(), ...$this->erp);
        $this->uninstall(...$this->erp);
        $this->forgetCurrency();
        ModuleLoader::refresh();
        parent::tearDown();
    }

    // -- Without the ERP -----------------------------------------------------------

    public function testProductsNeedNoErp(): void
    {
        $this->assertSame([], $this->rows("SELECT 1 FROM information_schema.tables WHERE table_name IN ('erp_company', 'erp_taxes', 'erp_stock_moves')"));
        $this->assertSame(['BOX', 'DAY', 'HOUR', 'KG', 'L', 'M', 'PCS', 'SET'], array_column($this->rows('SELECT code FROM erp_units ORDER BY code'), 'code'));

        $coffee = $this->product('Coffee', ['sales_price' => '25000', 'barcode' => '899']);
        $this->assertSame(['P00001', '25000.0000', false], [$this->find($coffee)['code'], $this->find($coffee)['sales_price'], (bool) $this->find($coffee)['has_history']]);
        $this->product('Typed', ['code' => 'P00007']);
        $this->product('Other', ['code' => 'P-9']);
        $this->assertSame('P00008', $this->find($this->product('Next'))['code']);

        $this->assertSame([4, 1], [Products::count($this->db()), Products::count($this->db(), '', '899')]);
        $this->assertSame(['Coffee', 'PCS', null], array_values(array_intersect_key(Products::list($this->db(), 'stock', 'coff')[0], ['name' => 1, 'unit' => 1, 'category_name' => 1])));
    }

    public function testAChangeKeepsWhatItDoesNotMention(): void
    {
        $category = (string) (new Model('erp_product_categories'))->save(['name' => 'Drinks']);
        $id       = $this->product('Coffee', ['category_id' => $category, 'sales_price' => '10', 'is_active' => 0]);
        $before   = $this->find($id);
        Tx::run(static fn(Connection $db) => Products::save($db, $id, ['name' => 'Tea', 'code' => '']));

        $this->assertEquals(['name' => 'Tea'] + $before, ['updated_at' => $before['updated_at']] + $this->find($id));
        $this->assertSame([1, 0, 1], [Products::count($this->db(), '', '', $category), Products::count($this->db(), 'active'), Products::count($this->db(), 'inactive')]);
    }

    public function testWrongValuesAreRefused(): void
    {
        foreach ([
            'name is required' => ['name' => ''], 'goods or service' => ['type' => 'x'], 'Choose a unit' => ['unit_id' => 'junk'], 'Choose a category' => ['category_id' => 'junk'], 'cannot be negative' => ['sales_price' => '-1'],
        ] as $message => $data) {
            $this->assertRefused($message, fn() => $this->product('X', $data));
        }
        $this->assertRefused('Choose a unit', static fn(Connection $db) => Products::save($db, null, ['name' => 'X']));
        $this->assertRefused('no longer exists', static fn(Connection $db) => Products::trash($db, 'junk'));

        // A unit in the trash may stay, but cannot be chosen anew
        $box = $this->unit('BOX');
        $id  = $this->product('Tea', ['unit_id' => $box]);
        (new Model('erp_units'))->where('id', $box)->update(['deleted_at' => date('Y-m-d H:i:s')]);
        $this->product('Green tea', ['unit_id' => $box], $id);
        $this->assertRefused('Choose a unit', fn() => $this->product('X', ['unit_id' => $box]));
    }

    public function testDeletedProductsGoToTheTrash(): void
    {
        $id = $this->product('Coffee');
        $this->assertSame('Coffee', Tx::run(static fn(Connection $db): array => Products::trash($db, $id))['name']);
        $this->assertSame(0, Products::count($this->db()));
        Trash::restore(Trash::types()['erp_products'], $id);
        $this->assertSame(1, Products::count($this->db()));
    }

    // -- Currency --------------------------------------------------------------------

    public function testTheSiteHasACurrencyOfItsOwn(): void
    {
        $this->assertSame('$ 1,234.50', Money::withSymbol('1234.5'));
        $form = ['currency_code' => 'idr', 'currency_symbol' => 'Rp', 'currency_decimals' => '0', 'number_format' => 'dot'];
        $read = static fn(array $form): array => Currency::fromForm(static fn(string $field): string => $form[$field] ?? '');
        Currency::save($this->db(), $read($form));
        $this->assertSame(['Rp 1.500.000', '1500.0000'], [Money::withSymbol('1500000'), Money::parse('1.500')]);

        Currency::save($this->db(), $read(['number_format' => 'space'] + $form)); // a second time changes the same rows
        Currency::forget();
        $this->assertSame('1 500 000', Money::format('1500000'));
        $this->assertCount(5, $this->rows("SELECT 1 FROM settings WHERE grp = 'currency'"));

        $refused = function (array $change) use ($form, $read): string {
            try {
                Currency::save($this->db(), $read($change + $form));
            } catch (\DomainException $e) {
                return $e->getMessage();
            }
            $this->fail('Accepted: ' . json_encode($change));
        };
        $this->assertStringContainsString('three-letter', $refused(['currency_code' => 'RUPIAH']));
        $this->assertStringContainsString('decimals', $refused(['currency_decimals' => '9']));
        $this->assertStringContainsString('how numbers', $refused(['number_format' => 'x']));
        $this->assertSame('IDR', Currency::current()['currency_code'], 'nothing of it was saved');
    }

    public function testTheErpDecidesAboutTheCurrencyWhileItIsThere(): void
    {
        Currency::save($this->db(), ['currency_code' => 'EUR', 'currency_symbol' => 'E', 'currency_decimals' => 2, 'thousands_separator' => '.', 'decimal_separator' => ',']);
        $this->install(...$this->erp);
        FixtureModule::load('Catalog', 'ErpCore');
        $this->assertSame(['EUR', 'erp-core'], [Company::current()['currency_code'], Currency::module()], 'the company begins with the currency of the site');

        $this->setUpCompany();
        $this->assertSame(['Rp 1.500', 'Rp 1.500'], [Money::withSymbol('1500'), ErpMoney::withSymbol('1500')]);
        $this->assertSame('EUR', Currency::site()['currency_code']);

        $this->uninstall(...$this->erp);
        FixtureModule::load('Catalog');
        $this->assertSame('Rp 1.500', Money::withSymbol('1500'), 'the prices stay in the currency they were entered in');
    }

    // -- Together with the ERP ---------------------------------------------------------

    public function testAnErpInstalledLaterFindsTheProducts(): void
    {
        $coffee = $this->product('Coffee', ['sales_price' => '10']);
        $this->install(...$this->erp);
        FixtureModule::load('Catalog', 'ErpCore', 'ErpInventory');
        $this->setUpCompany();

        $this->assertSame([1, 1], [Stocked::count($this->db()), Stocked::count($this->db(), 'incomplete')]);
        $this->product('Coffee', ['sales_price' => '10'], $coffee);
        $this->assertSame(1, Stocked::count($this->db(), 'incomplete'), 'saved by somebody who does not see the ERP fields');
        $this->product('Coffee', ['purchase_price' => '6', 'min_stock' => '2'], $coffee);
        $this->assertSame([0, 1], [Stocked::count($this->db(), 'incomplete'), Stocked::count($this->db(), 'low')]);
        $this->assertSame('P00002', $this->find($this->product('Tea'))['code'], 'the document numbers skip what the catalogue gave out');
        $this->assertRefused('Choose a sales tax', fn() => $this->product('X', ['sales_tax_id' => 'junk']));
        $this->assertRefused('purchase price cannot be negative', fn() => $this->product('X', ['purchase_price' => '-1']));
    }

    public function testStockProtectsAProductEvenWhileTheErpIsDisabled(): void
    {
        $this->install(...$this->erp);
        FixtureModule::load('Catalog', 'ErpInventory');
        $this->setUpCompany();
        $coffee    = $this->product('Coffee', ['purchase_price' => '6']);
        $warehouse = $this->rows('SELECT id FROM erp_warehouses')[0]['id'];
        $entry     = ['date' => '2026-06-01', 'source_type' => 'test', 'source_id' => $coffee, 'kind' => 'opening'];
        Tx::run(static fn(Connection $db) => Stock::move($db, $entry, [['product_id' => $coffee, 'warehouse_id' => $warehouse, 'quantity' => '3']]));
        $this->assertRefused('still in stock', static fn(Connection $db) => Products::trash($db, $coffee));

        FixtureModule::load('Catalog');
        $this->assertRefused('type and unit cannot change', fn() => $this->product('Coffee', ['type' => 'service'], $coffee));
        $this->assertRefused('type and unit cannot change', fn() => $this->product('Coffee', ['unit_id' => $this->unit('BOX')], $coffee));
        $this->product('Arabica', ['sales_price' => '12'], $coffee);
        $this->assertSame('Arabica', $this->find($coffee)['name']);
    }

    public function testProductsOutliveTheErpAndTheTablesAreTheSameInAnyOrder(): void
    {
        $catalogue = $this->columns();
        $this->install(...$this->erp);
        FixtureModule::load('Catalog', 'ErpInventory');
        $this->setUpCompany();
        $id   = $this->product('Coffee', ['purchase_price' => '6', 'sales_tax_id' => $this->rows("SELECT id FROM erp_taxes WHERE code = 'PPN'")[0]['id']]);
        $both = $this->columns();
        $this->uninstall(...$this->erp);
        $this->assertSame('Coffee', $this->find($id)['name']);
        $this->assertSame($catalogue, $this->columns(), 'nothing of the ERP is left');

        FixtureModule::load('Catalog');
        $this->product('Black coffee', [], $id);
        $this->uninstall(new Module());
        $this->install(new Module(), ...$this->erp);
        $this->assertSame($both, $this->columns());
    }

    public function testAnUpdateFrom019KeepsProductsAndRights(): void
    {
        $this->install(...$this->erp);
        FixtureModule::load('Catalog', 'ErpInventory');
        $this->setUpCompany();
        $ids       = [$this->product('Coffee', ['purchase_price' => '6']), $this->product('Tea', ['purchase_price' => '0'])];
        $warehouse = $this->rows('SELECT id FROM erp_warehouses')[0]['id'];
        Tx::run(static fn(Connection $db) => Stock::move($db, ['date' => '2026-06-01', 'source_type' => 'test', 'source_id' => $ids[0], 'kind' => 'opening'], [['product_id' => $ids[0], 'warehouse_id' => $warehouse, 'quantity' => '3']]));
        // As 0.1.9 left it: no catalogue, and purchase prices that are never empty
        $this->sql("DELETE FROM role_permissions WHERE permission_id IN (SELECT id FROM permissions WHERE module = 'catalog')", "DELETE FROM permissions WHERE module = 'catalog'",
            'ALTER TABLE erp_products DROP COLUMN has_history', 'ALTER TABLE erp_products ALTER COLUMN purchase_price SET DEFAULT 0, ALTER COLUMN purchase_price SET NOT NULL',
            "DELETE FROM roles WHERE slug IN ('buyer', 'looker', 'nobody')", "INSERT INTO roles (name, slug) VALUES ('Buyer', 'buyer'), ('Looker', 'looker'), ('Nobody', 'nobody')",
            "INSERT INTO role_permissions (role_id, permission_id) SELECT r.id, p.id FROM roles r JOIN permissions p ON p.slug = CASE r.slug WHEN 'buyer' THEN 'erp.inventory.products' WHEN 'looker' THEN 'erp.inventory.view' ELSE 'erp.settings' END WHERE r.slug IN ('buyer', 'looker', 'nobody')");
        $before = $this->rows('SELECT id, code, name, purchase_price FROM erp_products ORDER BY code');

        $this->install(new Module());
        (new InventoryModule())->upgrade($this->db(), '0.0.5');

        $this->assertSame($before, $this->rows('SELECT id, code, name, purchase_price FROM erp_products ORDER BY code'));
        $this->assertSame([$ids[0]], array_column($this->rows('SELECT id FROM erp_products WHERE has_history'), 'id'));
        $rights = fn(string $role): array => array_column($this->rows("SELECT p.slug FROM role_permissions rp JOIN roles r ON r.id = rp.role_id JOIN permissions p ON p.id = rp.permission_id WHERE r.slug = '{$role}' AND p.module = 'catalog' ORDER BY p.slug"), 'slug');
        $this->assertSame([['catalog.manage', 'catalog.view'], ['catalog.view'], []], array_map($rights, ['buyer', 'looker', 'nobody']));
        $this->assertCount(8, $this->rows('SELECT 1 FROM erp_units'), 'no second set of units');
        $this->sql("DELETE FROM roles WHERE slug IN ('buyer', 'looker', 'nobody')");
    }

    // -- Helpers -----------------------------------------------------------------------

    private function product(string $name, array $data = [], ?string $id = null): string
    {
        $data += ['name' => $name] + ($id === null ? ['unit_id' => $this->unit('PCS')] : []);

        return Tx::run(static fn(Connection $db): string => Products::save($db, $id, $data));
    }

    private function unit(string $code): string
    {
        return $this->rows("SELECT id FROM erp_units WHERE code = '{$code}'")[0]['id'];
    }

    private function find(string $id): array
    {
        return (new Model('erp_products'))->where('id', $id)->get(1);
    }

    /** @return list<array> Of the tables of the catalogue, without their order */
    private function columns(): array
    {
        return $this->rows("SELECT table_name, column_name, data_type, is_nullable, column_default FROM information_schema.columns
            WHERE table_schema = 'public' AND table_name IN ('erp_products', 'erp_product_categories', 'erp_units') ORDER BY table_name, column_name");
    }

    private function setUpCompany(): void
    {
        Tx::run(static fn(Connection $db) => Setup::run($db, 'indonesia', ['legal_name' => 'PT Maju', 'fiscal_start_month' => 1], 2026));
    }

    private function forgetCurrency(): void
    {
        $this->sql("DELETE FROM settings WHERE grp = 'currency'");
        (new Model('settings'))->clearAllCache();
        Currency::forget();
        Company::forget();
    }

    private function install(object ...$modules): void
    {
        foreach ($modules as $module) {
            $module->install($this->db());
        }
    }

    private function uninstall(object ...$modules): void
    {
        foreach (array_reverse($modules) as $module) {
            $module->uninstall($this->db());
        }
    }

    private function sql(string ...$statements): void
    {
        foreach ($statements as $sql) {
            $this->db()->query($sql);
            $this->db()->execute();
        }
    }

    private function rows(string $sql): array
    {
        $this->db()->query($sql);

        return $this->db()->resultSet() ?: [];
    }

    private function assertRefused(string $message, callable $work): void
    {
        try {
            Tx::run($work);
        } catch (\DomainException $e) {
            $this->assertStringContainsString($message, $e->getMessage());
            return;
        }
        $this->fail("Not refused: {$message}");
    }

    private function db(): Connection
    {
        static $orm = null; // keeps the connection out of the pool

        return ($orm ??= new Model('settings'))->db;
    }
}
