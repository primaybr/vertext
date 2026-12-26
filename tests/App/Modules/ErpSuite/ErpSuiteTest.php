<?php

declare(strict_types=1);

namespace Tests\App\Modules\ErpSuite;

use App\CMS\ModuleInterface;
use App\CMS\ModuleLoader;
use App\CMS\ModuleManager;
use App\Modules\Catalog\Module as CatalogModule;
use App\Modules\ErpAccounting\Module as AccountingModule;
use App\Modules\ErpContacts\Module as ContactsModule;
use App\Modules\ErpCore\Controllers\Api\ErpApiController;
use App\Modules\ErpCore\Module as CoreModule;
use App\Modules\ErpCore\Setup;
use App\Modules\ErpCore\Tx;
use App\Modules\ErpHr\Module as HrModule;
use App\Modules\ErpInventory\Module as InventoryModule;
use App\Modules\ErpPayroll\Module as PayrollModule;
use App\Modules\ErpPurchasing\Module as PurchasingModule;
use App\Modules\ErpSales\Module as SalesModule;
use Core\Database\Connection;
use Core\Model;
use Tests\App\Support\DatabaseTestCase;
use Tests\App\Support\FixtureModule;

/** What the ERP modules only have together: the bundle, the ready-made roles, and the API's way of reading values. */
final class ErpSuiteTest extends DatabaseTestCase
{
    /** @var array<string, ModuleInterface> In the order of installation */
    private array $modules;

    protected function setUp(): void
    {
        parent::setUp();
        $this->modules = [
            'catalog' => new CatalogModule(), 'erp-core' => new CoreModule(), 'erp-contacts' => new ContactsModule(), 'erp-accounting' => new AccountingModule(), 'erp-inventory' => new InventoryModule(),
            'erp-purchasing' => new PurchasingModule(), 'erp-sales' => new SalesModule(), 'erp-hr' => new HrModule(), 'erp-payroll' => new PayrollModule(),
        ];
        // A table may be missing after another test class, so first complete, then remove everything
        $this->install(...array_keys($this->modules));
        $this->uninstall(...array_reverse(array_keys($this->modules)));
        $this->sql("DELETE FROM roles WHERE slug LIKE 'erp-%'");
        $this->sql("DELETE FROM settings WHERE key = 'erp_roles'");
    }

    protected function tearDown(): void
    {
        $this->install(...array_keys($this->modules));
        ModuleLoader::refresh();
        parent::tearDown();
    }

    /** @return array<string, array> The roles the ERP modules declare in module.json */
    private function declared(): array
    {
        return array_filter(ModuleManager::declaredRoles(), static fn(array $role): bool => str_starts_with($role['module'], 'erp-'));
    }

    public function testBundlesNameEveryModuleTogetherWithWhatItNeeds(): void
    {
        $manifests = [];
        foreach (glob(ROOT . 'App/Modules/*/module.json') as $file) {
            $manifest = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
            $manifests[$manifest['slug']] = $manifest;
        }
        $bundles = [];
        foreach (glob(ROOT . 'App/Bundles/*/bundle.json') as $file) {
            $bundle = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
            $bundles[$bundle['slug']] = array_column($bundle['modules'], 'required', 'slug');
            foreach (array_filter($bundles[$bundle['slug']]) as $slug => $required) {
                foreach ($manifests[$slug]['requires']['modules'] ?? [] as $needed) {
                    $this->assertTrue($bundles[$bundle['slug']][$needed] ?? false, "{$bundle['slug']}: {$slug} needs {$needed}");
                }
            }
            $this->assertSame([], array_diff_key($bundles[$bundle['slug']], $manifests), $bundle['slug']);
        }

        $isErp = static fn(string $slug): bool => str_starts_with($slug, 'erp-') || $slug === 'catalog';
        $this->assertEqualsCanonicalizing(array_filter(array_keys($manifests), $isErp), array_keys($bundles['erp-suite']));
        $this->assertEqualsCanonicalizing(array_filter(array_keys($manifests), static fn(string $slug): bool => !$isErp($slug) && $slug !== 'shop'), array_keys($bundles['full-stack']));
        $this->assertSame([], array_filter(array_keys($bundles['online-shop']), static fn(string $slug): bool => str_starts_with($slug, 'erp-')), 'the shop does not need the ERP');
        $this->assertSame(['erp-hr', 'erp-payroll'], array_keys(array_filter($bundles['erp-suite'], static fn(bool $required): bool => !$required)));
    }

    public function testEachRoleGetsItsShareWhateverTheOrder(): void
    {
        $this->install('erp-core', 'erp-hr');
        $this->assertSame(['erp-hr', 'erp-manager'], $this->roles());

        $this->install('erp-contacts', 'erp-accounting', 'catalog', 'erp-inventory', 'erp-purchasing', 'erp-sales', 'erp-payroll');
        $this->assertEqualsCanonicalizing(array_keys($this->declared()), $this->roles());

        $all = array_column($this->sql("SELECT slug FROM permissions WHERE module LIKE 'erp-%' OR module = 'catalog'"), 'slug');
        foreach ($this->declared() as $slug => $role) {
            $wanted   = [...$role['permissions'], 'dashboard.view', 'erp.view', 'erp.hr.self', 'erp.payroll.self'];
            $expected = array_filter([...$all, 'dashboard.view'], static fn(string $p): bool => array_filter($wanted, static fn(string $w): bool => fnmatch($w, $p)) !== []);
            $this->assertEqualsCanonicalizing($expected, $this->rights($slug), $slug);
            // A permission that was renamed or misspelt would silently be missing
            foreach ($wanted as $w) {
                $this->assertNotSame([], array_filter($expected, static fn(string $p): bool => fnmatch($w, $p)), "{$slug}: {$w}");
            }
        }
        $this->assertEqualsCanonicalizing([...$all, 'dashboard.view'], $this->rights('erp-manager'));
        foreach (['erp-sales', 'erp-purchasing', 'erp-warehouse', 'erp-accountant'] as $slug) {
            $this->assertSame([], array_intersect(['erp.hr.salary', 'erp.hr.private', 'erp.payroll.view', 'erp.settings'], $this->rights($slug)), $slug);
        }
    }

    public function testChangesByAnAdministratorLast(): void
    {
        $this->sql("INSERT INTO roles (name, slug) VALUES ('ERP Purchasing', 'erp-purchasing')");
        $this->install('catalog', 'erp-core', 'erp-contacts', 'erp-accounting', 'erp-inventory');
        $this->sql("DELETE FROM role_permissions WHERE role_id = (SELECT id FROM roles WHERE slug = 'erp-accountant') AND permission_id = (SELECT id FROM permissions WHERE slug = 'erp.periods')");
        $this->sql("DELETE FROM roles WHERE slug = 'erp-warehouse'");
        $this->sql("UPDATE roles SET name = 'Books', slug = 'books' WHERE slug = 'erp-accountant'");
        $this->install('erp-purchasing', 'erp-sales');

        $this->assertNotContains('erp.periods', $this->rights('books'));
        $this->assertContains('erp.sales.invoices', $this->rights('books'), 'a renamed role still gets its share of a new module');
        $this->assertNotContains('erp-warehouse', $this->roles());
        $this->assertSame([], $this->rights('erp-purchasing'), 'a role of the site itself is left alone');
    }

    public function testRolesLeaveWithTheCoreUnlessSomebodyHasThem(): void
    {
        $this->install(...array_keys($this->modules));
        $this->sql("INSERT INTO users (name, email, password, status) VALUES ('Ann', 'ann@example.test', 'x', 'active')");
        $this->sql("INSERT INTO user_roles (user_id, role_id) SELECT u.id, r.id FROM users u, roles r WHERE u.email = 'ann@example.test' AND r.slug = 'erp-sales'");
        $this->uninstall(...array_reverse(array_keys($this->modules)));

        $this->assertSame(['erp-sales'], $this->roles());
        $this->assertSame(['dashboard.view'], $this->rights('erp-sales'));

        $this->install(...array_keys($this->modules));
        $this->assertContains('erp.sales.orders', $this->rights('erp-sales'), 'and get their rights back');
        $this->assertCount(count($this->declared()), $this->roles());
    }

    public function testAnOlderCoreGetsTheRolesOnUpgrade(): void
    {
        $this->install('catalog', 'erp-core', 'erp-contacts', 'erp-accounting', 'erp-inventory', 'erp-sales');
        $this->sql("DELETE FROM roles WHERE slug LIKE 'erp-%'");
        $this->sql("DELETE FROM settings WHERE key = 'erp_roles'");
        foreach (['erp-core', 'erp-contacts', 'erp-accounting', 'erp-inventory', 'erp-sales'] as $slug) {
            $this->sql("INSERT INTO modules (name, slug, version, status) VALUES ('{$slug}', '{$slug}', '0.0.1', 'enabled')");
        }
        $core = new CoreModule();
        $core->upgrade($this->db(), '0.0.8');

        $this->assertSame(['erp-accountant', 'erp-manager', 'erp-sales', 'erp-warehouse'], $this->roles());
        $this->assertContains('erp.sales.payments', $this->rights('erp-accountant'));
        $this->assertContains('erp.sales.deliver', $this->rights('erp-warehouse'));

        $this->sql("DELETE FROM roles WHERE slug = 'erp-sales'");
        $core->upgrade($this->db(), '0.0.9');
        $this->assertNotContains('erp-sales', $this->roles());
    }

    public function testTheApiReadsNumbersWithADecimalPointInEveryCountry(): void
    {
        $this->install('erp-core');
        Tx::run(static fn(Connection $db) => Setup::run($db, 'indonesia', ['legal_name' => 'PT Maju', 'fiscal_start_month' => 1], 2026));
        FixtureModule::load('ErpCore'); // its currency applies once it is enabled

        $read = static fn(mixed $value): string => ErpApiController::number(['n' => $value], 'n');
        $this->assertSame(['1.500', '1,5', '1,5', '12.500.000,25', '0', ''], array_map($read, ['1500', '1.500', 1.5, '12500000.25', 0, null]));
        foreach (['1,5', '1.500.000', '1e3', '1.23456', 'x', true, ['1'], 1e20] as $wrong) {
            try {
                $read($wrong);
                $this->fail(json_encode($wrong) . ' was accepted');
            } catch (\DomainException $e) {
                $this->assertStringContainsString('"n" has to be a number', $e->getMessage());
            }
        }
        $this->expectExceptionMessage('Unknown field "tottal"');
        ErpApiController::onlyKnown(['total' => 1, 'tottal' => 1], ['total']);
    }

    private function install(string ...$slugs): void
    {
        foreach ($slugs as $slug) {
            $this->modules[$slug]->install($this->db());
        }
    }

    private function uninstall(string ...$slugs): void
    {
        foreach ($slugs as $slug) {
            $this->modules[$slug]->uninstall($this->db());
        }
    }

    /** @return list<string> */
    private function roles(): array
    {
        return array_column($this->sql("SELECT slug FROM roles WHERE slug LIKE 'erp-%' ORDER BY slug"), 'slug');
    }

    /** @return list<string> */
    private function rights(string $role): array
    {
        return array_column($this->sql("SELECT p.slug FROM role_permissions rp JOIN roles r ON r.id = rp.role_id JOIN permissions p ON p.id = rp.permission_id WHERE r.slug = '{$role}' ORDER BY p.slug"), 'slug');
    }

    private function db(): Connection
    {
        static $orm = null; // keeps the connection out of the pool

        return ($orm ??= new Model('settings'))->db;
    }

    private function sql(string $sql): array
    {
        $db = $this->db();
        $db->query($sql);

        return str_starts_with($sql, 'SELECT') ? ($db->resultSet() ?: []) : [(int) $db->execute()];
    }
}
