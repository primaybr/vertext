<?php

declare(strict_types=1);

namespace Tests\App\Modules\ErpInventory;

use App\CMS\BackupManager;
use App\CMS\Hooks;
use App\CMS\ModuleLoader;
use App\Modules\Catalog\Module as CatalogModule;
use App\Modules\Catalog\Products as Catalog;
use App\Modules\ErpAccounting\Accounts;
use App\Modules\ErpAccounting\Module as AccountingModule;
use App\Modules\ErpAccounting\Reports;
use App\Modules\ErpContacts\Module as ContactsModule;
use App\Modules\ErpCore\Company;
use App\Modules\ErpCore\Module as CoreModule;
use App\Modules\ErpCore\Money;
use App\Modules\ErpCore\Period;
use App\Modules\ErpCore\Setup;
use App\Modules\ErpCore\Tx;
use App\Modules\ErpInventory\Documents;
use App\Modules\ErpInventory\LowStock;
use App\Modules\ErpInventory\Module;
use App\Modules\ErpInventory\Products;
use App\Modules\ErpInventory\Stock;
use Core\Database\Connection;
use Core\Model;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use Tests\App\Support\DatabaseTestCase;
use Tests\App\Support\FixtureModule;

final class ErpInventoryTest extends DatabaseTestCase
{
    private const SALE = '55555555-5555-4555-8555-555555555555';

    private string $main;
    private string $shop;
    private string $coffee;

    protected function setUp(): void
    {
        parent::setUp();
        $db      = $this->db();
        $modules = [new CatalogModule(), new CoreModule(), new ContactsModule(), new AccountingModule(), new Module()];
        // A table may be missing after another test class, so first complete, then start afresh from the top down
        foreach ([...$modules, ...array_reverse($modules), ...$modules] as $i => $module) {
            $i >= 5 && $i < 10 ? $module->uninstall($db) : $module->install($db);
        }
        Company::forget();
        Hooks::reset();
        FixtureModule::load('Catalog', 'ErpInventory');
        Tx::run(static fn(Connection $db) => Setup::run($db, 'indonesia', ['legal_name' => 'PT Maju', 'fiscal_start_month' => 1], 2026));
        Tx::run(static fn(Connection $db) => Accounts::loadChart($db, 'general'));
        $this->main   = (new Model('erp_warehouses'))->get(1)['id'];
        $this->shop   = (string) (new Model('erp_warehouses'))->save(['code' => 'SHOP', 'name' => 'Shop']);
        $this->coffee = $this->product('Coffee');
    }

    protected function tearDown(): void
    {
        (new Module())->uninstall($this->db());
        (new AccountingModule())->uninstall($this->db());
        Company::forget();
        ModuleLoader::refresh();
        Hooks::reset();
        parent::tearDown();
    }

    // -- Cost --------------------------------------------------------------------

    public function testStockIsValuedAtTheMovingAverage(): void
    {
        $this->receive($this->coffee, '10', '100');
        $this->receive($this->coffee, '20', '130');
        $this->assertStock('30.0000', '3600.0000', '120.0000');

        $this->issue($this->coffee, '7');
        $this->assertStock('23.0000', '2760.0000', '120.0000');
        $this->receive($this->coffee, '1', null); // comes in at the average
        $this->assertStock('24.0000', '2880.0000', '120.0000');
        $this->issue($this->coffee, '24');
        $this->assertStock('0.0000', '0.0000', '120.0000');
        $this->assertBooksAgree('0.0000');
    }

    public function testNothingIsLostByRounding(): void
    {
        $this->receive($this->coffee, '3', null, ['value' => '100']);
        $values = [];
        for ($i = 0; $i < 3; $i++) {
            $values[] = $this->sell('1', "sale-{$i}");
        }
        $this->assertSame(['-33.0000', '-34.0000', '-33.0000'], $values); // whole rupiah that add up to 100
        $this->assertStock('0.0000', '0.0000', '33.0000');
    }

    public function testWithoutAnyCostThePurchasePriceIsUsed(): void
    {
        $tea = $this->product('Tea', ['purchase_price' => '250']);
        $this->receive($tea, '4', null);
        $this->assertSame('1000.0000', $this->total($tea)['value']);

        // Nothing known at all: no value, and so no journal
        $journals = $this->rows('erp_journals');
        $this->receive($this->coffee, '4', null);
        $this->assertSame($journals, $this->rows('erp_journals'));
        $this->assertBooksAgree('1000.0000');
    }

    // -- Movements ---------------------------------------------------------------

    public function testStockCannotGoNegative(): void
    {
        $this->receive($this->coffee, '5', '100');
        $this->assertRefused('5 in stock, 6 needed', fn() => $this->issue($this->coffee, '6'));
        $this->assertRefused('Not enough "Coffee" in Shop', fn() => $this->issue($this->coffee, '1', $this->shop));
        $this->assertSame(1, $this->rows('erp_stock_moves'), 'A refused document leaves nothing');
        $this->assertStock('5.0000', '500.0000', '100.0000');
    }

    public function testWrongMovementsAreRefused(): void
    {
        $service = $this->product('Repair', ['type' => 'service']);
        foreach ([
            'kept in stock' => ['product_id' => $service, 'quantity' => '1'], 'choose a product' => ['product_id' => 'junk', 'quantity' => '1'], 'more decimals' => ['product_id' => $this->coffee, 'quantity' => '1.5'],
            'more than zero' => ['product_id' => $this->coffee, 'quantity' => '0'], 'enter a quantity' => ['product_id' => $this->coffee, 'quantity' => null], 'cost cannot be negative' => ['product_id' => $this->coffee, 'quantity' => '1', 'unit_cost' => '-1'],
        ] as $message => $line) {
            $this->assertRefused($message, fn(Connection $db) => Documents::saveDraft($db, null, $this->header('receipt'), [$line]));
        }
        $this->assertRefused('is a service', fn(Connection $db) => Stock::move($db, $this->entry('x'), [['product_id' => $service, 'warehouse_id' => $this->main, 'quantity' => '1']]));
        $this->assertRefused('two different', fn(Connection $db) => Documents::saveDraft($db, null, ['kind' => 'transfer', 'date' => '2026-06-01', 'warehouse_id' => $this->main, 'to_warehouse_id' => $this->main], []));
        $receivable = Accounts::roles($this->db())['receivable'];
        $this->assertRefused('Choose the account', fn(Connection $db) => Documents::saveDraft($db, null, ['account_id' => $receivable] + $this->header('receipt'), []));
        $this->assertRefused('at least one product', fn(Connection $db) => Documents::post($db, Documents::saveDraft($db, null, $this->header('receipt'), [])));
        $inventory = Accounts::roles($this->db())['inventory'];
        $this->assertRefused('another account', fn() => $this->receive($this->coffee, '1', '5', ['account_id' => $inventory]));

        $january = (new Model('erp_periods'))->where('starts_on', '2026-01-01')->get(1)['id'];
        Tx::run(static fn(Connection $db) => Period::close($db, $january, null));
        $this->assertRefused('is closed', fn() => $this->receive($this->coffee, '1', '5', ['date' => '2026-01-10']));
        (new Model('erp_warehouses'))->where('id', $this->shop)->update(['is_active' => 0]);
        $this->assertRefused('Choose a warehouse', fn() => $this->issue($this->coffee, '1', $this->shop));
    }

    public function testATransferChangesThePlaceAndNotTheValue(): void
    {
        $this->receive($this->coffee, '3', null, ['value' => '100']);
        $journals = $this->rows('erp_journals');
        $id       = $this->transfer('2');

        $this->assertSame(['1.0000', '2.0000'], [$this->onHand($this->main), $this->onHand($this->shop)]);
        $this->assertStock('3.0000', '100.0000', '33.3333');
        $this->assertSame($journals, $this->rows('erp_journals'));

        Tx::run(static fn(Connection $db) => Documents::reverse($db, $id, '2026-06-03', 'Wrong shop'));
        $this->assertSame(['3.0000', '0.0000'], [$this->onHand($this->main), $this->onHand($this->shop)]);
        $this->assertStock('3.0000', '100.0000', '33.3333');
    }

    public function testADocumentMovesGoodsOnce(): void
    {
        $this->receive($this->coffee, '5', '100');
        $this->sell('1', 'sale');
        try {
            $this->sell('1', 'sale');
            $this->fail('Moved twice');
        } catch (\Throwable $e) {
            $this->assertTrue(\App\CMS\DbError::isDuplicate($e), $e->getMessage());
        }
        $this->assertStock('4.0000', '400.0000', '100.0000');
    }

    public function testMovementsCannotBeChangedInTheDatabase(): void
    {
        $this->receive($this->coffee, '5', '100');
        foreach (['UPDATE erp_stock_moves SET quantity = 6', 'DELETE FROM erp_stock_moves'] as $sql) {
            try {
                Tx::run(static function (Connection $db) use ($sql): void {
                    $db->query($sql);
                    $db->execute();
                });
                $this->fail("Accepted: {$sql}");
            } catch (\Core\Exception\DatabaseException | \PDOException | \RuntimeException $e) {
                $this->assertStringContainsString('cannot be changed', $e->getMessage() . $e->getPrevious()?->getMessage());
            }
        }
        $this->assertStringContainsString('stock movements', (string) (new Module())->canUninstall($this->db()));
    }

    public function testParallelSalesNeverTakeMoreThanThereIs(): void
    {
        $tea = $this->product('Tea');
        $this->receive($this->coffee, '20', '100');
        $this->receive($tea, '20', '100');
        // Two of them take the products in the opposite order, which must not block
        $code = 'require $argv[1]; use App\Modules\ErpInventory\Stock; use App\Modules\ErpCore\Tx;
            $products = $argv[4] % 2 ? [$argv[2], $argv[3]] : [$argv[3], $argv[2]];
            for ($i = 0; $i < 8; $i++) try {
                Tx::run(fn($db) => Stock::move($db, ["date" => "2026-06-05", "source_type" => "test", "source_id" => sprintf("66666666-6666-4666-8666-%012d", $argv[4] * 100 + $i), "kind" => "out"],
                    array_map(fn($id) => ["product_id" => $id, "warehouse_id" => $argv[5], "quantity" => "-1"], $products))); echo "+";
            } catch (\DomainException) { echo "-"; }';
        $processes = $pipes = [];
        for ($i = 0; $i < 4; $i++) {
            $processes[$i] = proc_open([PHP_BINARY, '-r', $code, '--', dirname(__DIR__, 3) . '/bootstrap.php', $this->coffee, $tea, (string) $i, $this->main], [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes[$i], dirname(__DIR__, 4));
        }
        $output = '';
        foreach ($processes as $i => $process) {
            $output .= $part = (string) stream_get_contents($pipes[$i][1]);
            $this->assertSame(0, proc_close($process), $part);
        }
        $this->assertSame([20, 12], [substr_count($output, '+'), substr_count($output, '-')], $output);
        $this->assertStock('0.0000', '0.0000', '100.0000');
    }

    // -- Reversal ----------------------------------------------------------------

    public function testReversingADocumentRestoresStockAndBooks(): void
    {
        $this->receive($this->coffee, '10', '100');
        $id = $this->receive($this->coffee, '10', '200');
        $this->reverse($id);
        $this->assertStock('10.0000', '1000.0000', '100.0000');
        $this->assertBooksAgree('1000.0000');
        $this->assertRefused('only once', fn() => $this->reverse($id));

        $issue = $this->issue($this->coffee, '4');
        $this->reverse($issue);
        $this->assertStock('10.0000', '1000.0000', '100.0000');
        $this->assertBooksAgree('1000.0000');
    }

    public function testAReversalThatWouldDistortTheCostIsRefused(): void
    {
        $this->receive($this->coffee, '10', '100');
        $id = $this->receive($this->coffee, '10', '200');
        $this->issue($this->coffee, '10'); // 10 left, worth 1500, less than the 2000 that would go back
        $this->assertRefused('cannot be undone at its old value', fn() => $this->reverse($id));
        $this->issue($this->coffee, '5');
        $this->assertRefused('Not enough', fn() => $this->reverse($id));
        $this->assertBooksAgree('750.0000');
    }

    // -- Counts ------------------------------------------------------------------

    public function testACountBooksTheDifferences(): void
    {
        $tea  = $this->product('Tea');
        $milk = $this->product('Milk', ['purchase_price' => '40']);
        $this->receive($this->coffee, '10', '100');
        $this->receive($tea, '10', '50');
        $id = Tx::run(fn(Connection $db) => Documents::startCount($db, ['date' => '2026-06-02', 'warehouse_id' => $this->main]));
        $this->assertSame(2 + 2, $this->rows('erp_stock_document_lines'), 'Two receipts, and both products in the count');
        $this->assertRefused('has not been counted', static fn(Connection $db) => Documents::post($db, $id));

        $count = fn(string $coffee) => Tx::run(fn(Connection $db) => Documents::saveDraft($db, $id, ['date' => '2026-06-02', 'warehouse_id' => $this->main], [
            ['product_id' => $this->coffee, 'quantity' => $coffee], ['product_id' => $tea, 'quantity' => '10'], ['product_id' => $milk, 'quantity' => '2'],
        ]));
        $count('8');
        $this->sell('1', 'between');
        $this->assertRefused('changed from 10 to 9', static fn(Connection $db) => Documents::post($db, $id));
        $count('8');
        Tx::run(static fn(Connection $db) => Documents::post($db, $id));

        $this->assertStock('8.0000', '800.0000', '100.0000');
        $this->assertSame('80.0000', $this->total($milk)['value']);
        $this->assertSame(3 + 2, $this->rows('erp_stock_moves'), 'Tea was right, so it did not move');
        $difference = Reports::balances($this->db(), null, '2026-12-31')[Accounts::forRole($this->db(), 'stock_difference')];
        $this->assertSame('20.0000', $difference); // 100 lost, 80 found

        $this->reverse($id);
        $this->assertStock('9.0000', '900.0000', '100.0000');
        $this->assertRefused('already in this count', fn(Connection $db) => Documents::saveDraft($db, null, ['kind' => 'count', 'date' => '2026-06-02', 'warehouse_id' => $this->main], [['product_id' => $tea, 'quantity' => '1'], ['product_id' => $tea, 'quantity' => '1']]));
    }

    public function testACountWithoutDifferencesCanBePostedAndReversed(): void
    {
        $this->receive($this->coffee, '10', '100');
        $id = Tx::run(fn(Connection $db) => Documents::saveDraft($db, null, ['kind' => 'count', 'date' => '2026-06-02', 'warehouse_id' => $this->main], [['product_id' => $this->coffee, 'quantity' => '10']]));
        Tx::run(static fn(Connection $db) => Documents::post($db, $id));
        $this->reverse($id);
        $this->assertSame(1, $this->rows('erp_stock_moves'));
        $this->assertRefused('Nothing is in stock', fn(Connection $db) => Documents::startCount($db, ['date' => '2026-06-02', 'warehouse_id' => $this->shop]));
    }

    // -- Products ----------------------------------------------------------------

    public function testProductsKeepTheirCodeAndUnit(): void
    {
        $this->assertSame('P00001', $this->find($this->coffee)['code']);
        $this->product('Taken', ['code' => 'P00002']);
        $this->assertSame('P00003', $this->find($this->product('Next'))['code']);

        $kilogram = (new Model('erp_units'))->where('decimals', 0, '>')->get(1)['id'];
        $this->product('Coffee', ['unit_id' => $kilogram], $this->coffee); // still free to change
        $this->receive($this->coffee, '1.5', '100');
        $this->assertRefused('type and unit cannot change', fn() => $this->product('Coffee', [], $this->coffee));
        $this->assertRefused('type and unit cannot change', fn() => $this->product('Coffee', ['unit_id' => $kilogram, 'type' => 'service'], $this->coffee));
        $this->assertRefused('name is required', fn() => $this->product(''));
        $this->assertRefused('Choose a unit', fn() => $this->product('X', ['unit_id' => 'junk']));
        $this->assertRefused('cannot be negative', fn() => $this->product('X', ['sales_price' => '-1']));
        $this->assertRefused('more than zero', fn() => $this->product('X', ['min_stock' => '0']));
    }

    public function testLowStockIsAnnouncedOnceUntilItRecovers(): void
    {
        $heard = [];
        Hooks::listen('erp.stock.low', static function (array $payload) use (&$heard): void {
            $heard[] = $payload['name'] . ' ' . Money::plain($payload['quantity']);
        });
        $this->product('Coffee', ['min_stock' => '5'], $this->coffee);
        $this->product('Repair', ['type' => 'service', 'min_stock' => '5']);
        LowStock::announce();
        LowStock::announce();
        $this->assertSame(['Coffee 0'], $heard);
        $this->receive($this->coffee, '6', '100');
        LowStock::announce();
        $this->issue($this->coffee, '1');
        LowStock::announce();
        $this->assertSame(['Coffee 0', 'Coffee 5'], $heard);
        $this->assertSame([1, 1, 2], [Products::count($this->db(), 'low'), Products::count($this->db(), 'service'), Products::count($this->db())]);
        $this->assertSame(1, Products::count($this->db(), '', 'cof'));
    }

    public function testALongListOfLowProductsDoesNotHideNewOnes(): void
    {
        $this->db()->query("INSERT INTO erp_products (code, name, type, unit_id, min_stock, low_announced_at)
            SELECT 'OLD-' || n, 'A ' || n, 'stock', (SELECT unit_id FROM erp_products LIMIT 1), 5, NOW() FROM generate_series(1, 1000) n");
        $this->db()->execute();
        $heard = [];
        Hooks::listen('erp.stock.low', static function (array $payload) use (&$heard): void {
            $heard[] = $payload['name'];
        });
        $this->product('Zinc', ['min_stock' => '5']);
        LowStock::announce();
        LowStock::announce();
        $this->assertSame(['Zinc'], $heard);
    }

    public function testStockValueOnADayFollowsTheBooks(): void
    {
        $this->receive($this->coffee, '10', '100');
        $this->issue($this->coffee, '4', null, '2026-06-20');
        $this->assertSame([['10.0000', '1000.0000']], array_map(static fn(array $r): array => [$r['quantity'], $r['value']], Stock::asOf($this->db(), '2026-06-19')));
        $this->assertSame('600.0000', Stock::asOf($this->db(), '2026-06-20')[0]['value']);
        $this->assertSame([], Stock::asOf($this->db(), '2026-05-31'));
        $this->assertBooksAgree('1000.0000', '2026-06-19');
    }

    #[RequiresPhpExtension('zip')]
    public function testStockSurvivesABackup(): void
    {
        $this->reverse($this->receive($this->coffee, '10', '100'));
        $this->receive($this->coffee, '3', '100');
        $database = ['host' => TEST_DB_HOST, 'port' => TEST_DB_PORT, 'database' => TEST_DB_NAME, 'username' => TEST_DB_USER, 'password' => TEST_DB_PASS];
        $archive  = sys_get_temp_dir() . DS . 'vtx-erp-' . bin2hex(random_bytes(6)) . '.zip';
        try {
            $this->assertTrue(BackupManager::backup($database, false, $archive)['success']);
            $this->issue($this->coffee, '3');
            $restored = BackupManager::restore($archive, $database);
            $this->assertTrue($restored['success'], $restored['message']);
        } finally {
            @unlink($archive);
            (new Model('settings'))->clearAllCache();
        }
        $this->assertStock('3.0000', '300.0000', '100.0000');
        $this->assertBooksAgree('300.0000');
        $this->issue($this->coffee, '1');
        $this->assertStock('2.0000', '200.0000', '100.0000');
    }

    // -- Helpers -----------------------------------------------------------------

    private function product(string $name, array $data = [], ?string $id = null): string
    {
        $unit = (new Model('erp_units'))->where('decimals', 0)->orderBy('code', 'ASC')->get(1)['id'];

        return Tx::run(static fn(Connection $db): string => Catalog::save($db, $id, $data + ['code' => '', 'name' => $name, 'type' => 'stock', 'unit_id' => $unit, 'sales_price' => '0', 'purchase_price' => '0', 'min_stock' => null]));
    }

    private function header(string $kind, array $data = []): array
    {
        return $data + ['kind' => $kind, 'date' => '2026-06-01', 'warehouse_id' => $this->main, 'account_id' => (new Model('erp_accounts'))->where('code', $kind === 'receipt' ? '3101' : '6103')->get(1)['id']];
    }

    /** With "value" the goods cost that much in total, which only another module can say. */
    private function receive(string $product, string $quantity, ?string $cost, array $data = []): string
    {
        if (isset($data['value'])) {
            Tx::run(fn(Connection $db) => Stock::move($db, $this->entry('receipt'), [['product_id' => $product, 'warehouse_id' => $this->main, 'quantity' => $quantity, 'value' => $data['value']]]));
            return '';
        }

        return $this->postNew($this->header('receipt', $data), $product, $quantity, $cost);
    }

    private function issue(string $product, string $quantity, ?string $warehouse = null, string $date = '2026-06-01'): string
    {
        return $this->postNew($this->header('issue', ['date' => $date, 'warehouse_id' => $warehouse ?? $this->main]), $product, $quantity);
    }

    private function transfer(string $quantity): string
    {
        return $this->postNew(['kind' => 'transfer', 'date' => '2026-06-02', 'warehouse_id' => $this->main, 'to_warehouse_id' => $this->shop], $this->coffee, $quantity);
    }

    private function postNew(array $header, string $product, string $quantity, ?string $cost = null): string
    {
        return Tx::run(static function (Connection $db) use ($header, $product, $quantity, $cost): string {
            $id = Documents::saveDraft($db, null, $header, [['product_id' => $product, 'quantity' => $quantity, 'unit_cost' => $cost]]);
            Documents::post($db, $id);

            return $id;
        });
    }

    private function reverse(string $id): void
    {
        Tx::run(static fn(Connection $db) => Documents::reverse($db, $id, '2026-06-30', 'Mistake'));
    }

    private function sell(string $quantity, string $kind): string
    {
        return Tx::run(fn(Connection $db) => Stock::move($db, $this->entry($kind), [['product_id' => $this->coffee, 'warehouse_id' => $this->main, 'quantity' => "-{$quantity}"]]))[0];
    }

    private function entry(string $kind): array
    {
        return ['date' => '2026-06-02', 'source_type' => 'test', 'source_id' => self::SALE, 'kind' => $kind];
    }

    private function assertStock(string $quantity, string $value, string $cost): void
    {
        $total = $this->total($this->coffee);
        $this->assertSame([$quantity, $value, $cost], [$total['quantity'], $total['value'], $total['average_cost']]);
        $moves = (new Model('erp_stock_moves'))->where('product_id', $this->coffee)->get();
        $this->assertSame([$quantity, $value], [Money::add(...array_column($moves, 'quantity')), Money::add(...array_column($moves, 'value'))], 'The movements add up to the stock');
        $this->assertSame($quantity, Money::add($this->onHand($this->main), $this->onHand($this->shop)));
    }

    private function assertBooksAgree(string $value, string $date = '2026-12-31'): void
    {
        $this->assertSame($value, Reports::balances($this->db(), null, $date)[Accounts::forRole($this->db(), 'inventory')] ?? '0.0000');
        $this->assertSame($value, Money::add('0', ...array_column(Stock::asOf($this->db(), $date), 'value')));
    }

    private function total(string $product): array
    {
        return (new Model('erp_stock_totals'))->where('product_id', $product)->get(1);
    }

    private function onHand(string $warehouse): string
    {
        return Stock::onHand($this->db(), $this->coffee, $warehouse);
    }

    private function find(string $id): array
    {
        return (new Model('erp_products'))->where('id', $id)->get(1);
    }

    private function rows(string $table): int
    {
        return (int) (new Model($table))->totalRows();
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
        // Kept, because a connection goes back to the pool together with its Model
        static $orm;

        return ($orm ??= new Model('settings'))->db;
    }
}
