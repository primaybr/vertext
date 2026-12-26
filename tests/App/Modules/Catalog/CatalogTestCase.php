<?php

declare(strict_types=1);

namespace Tests\App\Modules\Catalog;

use App\CMS\Currency;
use App\CMS\ModuleLoader;
use App\CMS\Tx;
use App\Modules\Catalog\Module;
use App\Modules\Catalog\Products;
use App\Modules\ErpAccounting\Module as AccountingModule;
use App\Modules\ErpContacts\Module as ContactsModule;
use App\Modules\ErpCore\Company;
use App\Modules\ErpCore\Module as CoreModule;
use App\Modules\ErpCore\Setup;
use App\Modules\ErpHr\Module as HrModule;
use App\Modules\ErpInventory\Module as InventoryModule;
use App\Modules\ErpPayroll\Module as PayrollModule;
use App\Modules\ErpPurchasing\Module as PurchasingModule;
use App\Modules\ErpSales\Module as SalesModule;
use Core\Database\Connection;
use Core\Model;
use Tests\App\Support\DatabaseTestCase;
use Tests\App\Support\FixtureModule;

/** The catalogue on its own, and the ERP modules to install next to it. */
abstract class CatalogTestCase extends DatabaseTestCase
{
    /** Of the ERP, in the order of installation */
    protected array $erp;

    /** The class whose tests began with a clean database */
    private static string $cleanFor = '';

    private bool $erpInstalled = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->erp = [new CoreModule(), new ContactsModule(), new AccountingModule(), new InventoryModule()];
        if (self::$cleanFor !== static::class) {
            // A table may be missing after another test class, so first complete, then remove everything
            $all = [new Module(), ...$this->erp, new PurchasingModule(), new SalesModule(), new HrModule(), new PayrollModule()];
            $this->install(...$all);
            $this->uninstall(...$all);
            self::$cleanFor = static::class;
        } else {
            $this->uninstall(new Module()); // tearDown() removed the rest
        }
        $this->erpInstalled = false;
        $this->forgetCurrency();
        $this->install(new Module());
        FixtureModule::load('Catalog');
    }

    protected function tearDown(): void
    {
        if ($this->erpInstalled) {
            $this->install(new Module(), ...$this->erp);
            $this->uninstall(...$this->erp);
        }
        $this->forgetCurrency();
        ModuleLoader::refresh();
        parent::tearDown();
    }

    protected function product(string $name, array $data = [], ?string $id = null): string
    {
        $data += ['name' => $name] + ($id === null ? ['unit_id' => $this->unit('PCS')] : []);

        return Tx::run(static fn(Connection $db): string => Products::save($db, $id, $data));
    }

    protected function unit(string $code): string
    {
        return $this->rows("SELECT id FROM erp_units WHERE code = '{$code}'")[0]['id'];
    }

    protected function find(string $id): array
    {
        return (new Model('erp_products'))->where('id', $id)->get(1);
    }

    /** @return list<array> Of the tables of the catalogue, without their order */
    protected function columns(): array
    {
        return $this->rows("SELECT table_name, column_name, data_type, is_nullable, column_default FROM information_schema.columns
            WHERE table_schema = 'public' AND table_name IN ('erp_products', 'erp_product_categories', 'erp_units') ORDER BY table_name, column_name");
    }

    protected function setUpCompany(): void
    {
        Tx::run(static fn(Connection $db) => Setup::run($db, 'indonesia', ['legal_name' => 'PT Maju', 'fiscal_start_month' => 1], 2026));
    }

    protected function forgetCurrency(): void
    {
        $this->sql("DELETE FROM settings WHERE grp = 'currency'");
        (new Model('settings'))->clearAllCache();
        Currency::forget();
        Company::forget();
    }

    protected function install(object ...$modules): void
    {
        $this->erpInstalled = $this->erpInstalled || array_intersect(array_map(get_class(...), $modules), array_map(get_class(...), $this->erp)) !== [];
        foreach ($modules as $module) {
            $module->install($this->db());
        }
    }

    protected function uninstall(object ...$modules): void
    {
        foreach (array_reverse($modules) as $module) {
            $module->uninstall($this->db());
        }
    }

    protected function sql(string ...$statements): void
    {
        foreach ($statements as $sql) {
            $this->db()->query($sql);
            $this->db()->execute();
        }
    }

    protected function rows(string $sql): array
    {
        $this->db()->query($sql);

        return $this->db()->resultSet() ?: [];
    }

    protected function assertRefused(string $message, callable $work): void
    {
        try {
            Tx::run($work);
        } catch (\DomainException $e) {
            $this->assertStringContainsString($message, $e->getMessage());
            return;
        }
        $this->fail("Not refused: {$message}");
    }

    protected function db(): Connection
    {
        static $orm = null; // keeps the connection out of the pool

        return ($orm ??= new Model('settings'))->db;
    }
}
