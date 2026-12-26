<?php

declare(strict_types=1);

namespace Tests\App\Modules\ErpPurchasing;

use App\CMS\BackupManager;
use App\CMS\Hooks;
use App\CMS\ModuleLoader;
use App\Modules\Catalog\Module as CatalogModule;
use App\Modules\Catalog\Products as Catalog;
use App\Modules\ErpAccounting\Accounts;
use App\Modules\ErpAccounting\Module as AccountingModule;
use App\Modules\ErpAccounting\Reports;
use App\Modules\ErpContacts\Contacts;
use App\Modules\ErpContacts\Module as ContactsModule;
use App\Modules\ErpCore\Approvals;
use App\Modules\ErpCore\Company;
use App\Modules\ErpCore\Module as CoreModule;
use App\Modules\ErpCore\Money;
use App\Modules\ErpCore\Setup;
use App\Modules\ErpCore\Tx;
use App\Modules\ErpInventory\Module as InventoryModule;
use App\Modules\ErpInventory\Stock;
use App\Modules\ErpPurchasing\Bills;
use App\Modules\ErpPurchasing\Module;
use App\Modules\ErpPurchasing\Orders;
use App\Modules\ErpPurchasing\Payments;
use App\Modules\ErpPurchasing\Receipts;
use Core\Database\Connection;
use Core\Model;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use Tests\App\Support\DatabaseTestCase;
use Tests\App\Support\FixtureModule;

final class ErpPurchasingTest extends DatabaseTestCase
{
    private const ALICE = '11111111-1111-4111-8111-111111111111';
    private const BOB   = '22222222-2222-4222-8222-222222222222';

    private string $warehouse;
    private string $supplier;
    private string $coffee;
    private string $ppn;

    protected function setUp(): void
    {
        parent::setUp();
        $db      = $this->db();
        $modules = [new CatalogModule(), new CoreModule(), new ContactsModule(), new AccountingModule(), new InventoryModule(), new Module()];
        // A table may be missing after another test class, so first complete, then start afresh from the top down
        foreach ([...$modules, ...array_reverse($modules), ...$modules] as $i => $module) {
            $i >= 6 && $i < 12 ? $module->uninstall($db) : $module->install($db);
        }
        Company::forget();
        Hooks::reset();
        FixtureModule::load('Catalog', 'ErpInventory');
        Tx::run(static fn(Connection $db) => Setup::run($db, 'indonesia', ['legal_name' => 'PT Maju', 'fiscal_start_month' => 1], 2026));
        Tx::run(static fn(Connection $db) => Accounts::loadChart($db, 'general'));
        $this->warehouse = (new Model('erp_warehouses'))->get(1)['id'];
        $this->ppn       = (new Model('erp_taxes'))->where('code', 'PPN')->get(1)['id'];
        $this->supplier  = Tx::run(static fn(Connection $db): string => Contacts::save($db, null, ['name' => 'CV Biji', 'is_supplier' => 1, 'payment_terms_days' => 30]));
        $this->coffee    = $this->product('Coffee');
    }

    protected function tearDown(): void
    {
        foreach ([new Module(), new InventoryModule(), new AccountingModule()] as $module) {
            $module->uninstall($this->db());
        }
        Company::forget();
        ModuleLoader::refresh();
        Hooks::reset();
        parent::tearDown();
    }

    // -- The whole way -------------------------------------------------------------

    public function testFromOrderToPayment(): void
    {
        $order = $this->order([$this->goods('10', '1000', ['tax_id' => $this->ppn])]);
        $row   = $this->row('erp_purchase_orders', $order);
        $this->assertSame(['confirmed', 'PO/2026/00001', '10000.0000', '1100.0000', '11100.0000', 'CV Biji'], [$row['status'], $row['number'], $row['net'], $row['tax'], $row['total'], $row['supplier_name']]);
        $this->assertBalances([]);

        $this->receive($order, '10');
        $this->assertBalances(['inventory' => '10000', 'goods_received' => '-10000']);
        $this->assertSame('10.0000', Stock::onHand($this->db(), $this->coffee, $this->warehouse));

        $bill = $this->bill($order);
        $this->assertBalances(['inventory' => '10000', 'input_tax' => '1100', 'payable' => '-11100']);
        $this->assertSame(['BILL/2026/00001', '2026-07-10'], [$this->row('erp_purchase_bills', $bill)['number'], $this->row('erp_purchase_bills', $bill)['due_on']]);

        $this->pay([$bill => '5000']);
        $this->assertSame('6100.0000', $this->open($bill));
        $payment = $this->pay([$bill => '6100']);
        $this->assertSame('0.0000', $this->open($bill));
        $this->assertBalances(['inventory' => '10000', 'input_tax' => '1100', 'cash' => '-11100']);
        $this->assertRefused('paid or reversed in the meantime', fn(Connection $db) => $this->payIn($db, [$bill => '1']));

        $this->assertRefused('matched with a payment', static fn(Connection $db) => Bills::reverse($db, $bill, '2026-06-30', 'x'));
        Tx::run(static fn(Connection $db) => Payments::reverse($db, $payment, '2026-06-30', 'Bounced'));
        $this->assertSame('6100.0000', $this->open($bill));
        $this->assertRefused('in the meantime', static fn(Connection $db) => Payments::reverse($db, $payment, '2026-06-30', 'Again'));
        $this->assertBalances(['inventory' => '10000', 'input_tax' => '1100', 'cash' => '-5000', 'payable' => '-6100']);

        $this->change('close', $order);
        $this->assertRefused('order is closed', fn(Connection $db) => $this->receiveIn($db, $order, '1'));
        $this->change('reopen', $order);
        $this->assertSame('confirmed', $this->row('erp_purchase_orders', $order)['status']);
    }

    // -- Quantities and rounding ---------------------------------------------------

    public function testPartsAddUpWithoutARemainder(): void
    {
        $order = $this->order([$this->goods('3', '33,3333')]); // 100 in whole rupiah
        foreach (['1', '1', '1'] as $quantity) {
            $this->receive($order, $quantity);
        }
        $this->bill($order, '2');
        $this->assertBalances(['inventory' => '100', 'goods_received' => '-33', 'payable' => '-67']);
        $this->bill($order, '1');
        $this->assertBalances(['inventory' => '100', 'payable' => '-100']);
        $this->change('close', $order);
        $this->assertSame(0, (int) (new Model('erp_journals'))->where('source_type', 'purchase-order')->totalRows(), 'No rounding to book');
    }

    public function testClosingBooksWhatReversalsLeaveBehind(): void
    {
        $order = $this->order([$this->goods('3', '33,3333')]);
        $this->receive($order, '1');           // 33
        $middle = $this->receive($order, '1'); // 34
        $this->receive($order, '1');           // 33
        Tx::run(static fn(Connection $db) => Receipts::reverse($db, $middle, '2026-06-30', 'Counted wrong'));
        $this->bill($order, '2'); // 67 for goods worth 66
        $this->assertBalances(['inventory' => '66', 'goods_received' => '1', 'payable' => '-67']);
        $this->change('close', $order);
        $this->assertBalances(['inventory' => '66', 'price_variance' => '1', 'payable' => '-67']);
        $this->change('reopen', $order);
        $this->receive($order, '1');
        $this->bill($order, '1');
        $this->change('close', $order);
        $this->assertSame('0.0000', $this->balance('goods_received'));
    }

    public function testNothingMoreThanOrdered(): void
    {
        $order = $this->order([$this->goods('5', '100')]);
        $this->assertRefused('at most 5 is still to come', fn(Connection $db) => $this->receiveIn($db, $order, '6'));
        $this->assertRefused('at least one quantity', fn(Connection $db) => $this->receiveIn($db, $order, '0'));
        $this->assertRefused('at most 0 can go back', fn(Connection $db) => $this->receiveIn($db, $order, '1', 'return'));
        $this->assertRefused('more decimals', fn(Connection $db) => $this->receiveIn($db, $order, '0.5000'));
        $this->assertRefused('at most 5 are left to bill', fn(Connection $db) => $this->billIn($db, $order, '6'));
        $this->assertRefused('only 0 were billed', fn(Connection $db) => $this->billIn($db, $order, '1', [], 'credit'));
        $this->assertBalances([]);
        $this->assertSame(0, $this->rowsOf('erp_purchase_receipts'));
    }

    // -- Bills ---------------------------------------------------------------------

    public function testTheBillCanComeBeforeTheGoods(): void
    {
        $order = $this->order([$this->goods('4', '100')]);
        $this->bill($order, '4');
        $this->assertBalances(['goods_received' => '400', 'payable' => '-400']);
        $this->assertRefused('0 received and 4 billed', static fn(Connection $db) => Orders::close($db, $order));
        $this->receive($order, '4');
        $this->assertBalances(['inventory' => '400', 'payable' => '-400']);
    }

    public function testAnotherPriceOnTheBillIsAVariance(): void
    {
        $order = $this->order([$this->goods('10', '100')]);
        $this->receive($order, '10');
        $this->bill($order, '10', ['unit_price' => '110']);
        $this->assertBalances(['inventory' => '1000', 'price_variance' => '100', 'payable' => '-1100']);
        $order = $this->order([$this->goods('10', '100', ['discount' => '10'])]);
        $this->receive($order, '10');
        $this->bill($order, '10', ['unit_price' => '80', 'discount' => '']);
        $this->assertBalances(['inventory' => '1900', 'price_variance' => '0', 'payable' => '-1900']);
    }

    public function testServicesAndRoundingNeedNoOrder(): void
    {
        $rent = ['description' => 'Rent', 'account_id' => $this->account('6103'), 'quantity' => '1', 'unit_price' => '999', 'tax_id' => $this->ppn];
        $bill = Tx::run(fn(Connection $db): string => $this->postNew($db, ['kind' => 'bill', 'supplier_id' => $this->supplier, 'bill_date' => '2026-06-10', 'reference' => 'R-1', 'rounding' => '1'], [$rent]));
        $this->assertSame('1110.0000', $this->row('erp_purchase_bills', $bill)['total']); // 999 + 110 + 1
        $this->assertBalances(['6103' => '999', 'input_tax' => '110', 'rounding' => '1', 'payable' => '-1110']);

        $new = fn(array $data, array $line) => fn(Connection $db) => Bills::saveDraft($db, null, $data + ['kind' => 'bill', 'supplier_id' => $this->supplier, 'bill_date' => '2026-06-10', 'reference' => 'R-2'], [$line + $rent]);
        $this->assertRefused('needs a purchase order', $new([], ['product_id' => $this->coffee]));
        $this->assertRefused('choose the account', $new([], ['account_id' => '']));
        $this->assertRefused('does not belong to the order', $new([], ['order_line_id' => self::ALICE]));
        $this->assertRefused('Enter the number', $new(['reference' => ''], []));
        $this->assertRefused('due before', $new(['due_on' => '2026-06-09'], []));
        $this->assertRefused('more than zero', $new(['rounding' => '-1109'], []));
        $this->assertRefused('already been entered as BILL/2026/00001', $new(['reference' => 'r-1'], []));
        $this->assertRefused('Choose a supplier', $new(['supplier_id' => ''], []));
    }

    public function testTheSameBillIsEnteredOnce(): void
    {
        $line   = ['description' => 'Rent', 'account_id' => $this->account('6103'), 'quantity' => '1', 'unit_price' => '5', 'tax_id' => 'none'];
        $header = ['kind' => 'bill', 'supplier_id' => $this->supplier, 'bill_date' => '2026-06-10', 'reference' => 'X-1'];
        [$first, $second] = Tx::run(static fn(Connection $db): array => [Bills::saveDraft($db, null, $header, [$line]), Bills::saveDraft($db, null, $header, [$line])]);
        Tx::run(static fn(Connection $db) => Bills::post($db, $first));
        $this->assertRefused('already been posted', static fn(Connection $db) => Bills::post($db, $first));
        $this->assertRefused('already been entered', static fn(Connection $db) => Bills::post($db, $second));
        Tx::run(static fn(Connection $db) => Bills::reverse($db, $first, '2026-06-11', 'Wrong account'));
        Tx::run(static fn(Connection $db) => Bills::post($db, $second)); // free again after the reversal
        $this->assertSame('BILL/2026/00002', $this->row('erp_purchase_bills', $second)['number']);
        $this->assertBalances(['6103' => '5', 'payable' => '-5']);
        $this->assertRefused('Only a posted', static fn(Connection $db) => Bills::reverse($db, $first, '2026-06-11', 'Again'));
    }

    // -- Returns and reversals -----------------------------------------------------

    public function testReturnAndCreditNote(): void
    {
        $this->receive($other = $this->order([$this->goods('10', '100')]), '10');
        $this->bill($other);
        $order = $this->order([$this->goods('10', '200')]);
        $this->receive($order, '10');
        $bill = $this->bill($order);
        $this->assertSame('3000.0000', $this->balance('inventory')); // average 150

        $this->receive($order, '4', 'return');
        // 600 leaves the stock, 800 is claimed back
        $this->assertBalances(['inventory' => '2400', 'goods_received' => '800', 'price_variance' => '-200', 'payable' => '-3000']);
        $proposal = Tx::run(static fn(Connection $db): array => Bills::proposal($db, 'credit', $order));
        $this->assertSame(['4.0000'], array_column($proposal, 'quantity'));

        $credit = $this->bill($order, '4', [], 'credit');
        $this->assertBalances(['inventory' => '2400', 'price_variance' => '-200', 'payable' => '-2200']);
        $this->assertSame(['1200.0000', '0.0000'], [$this->open($bill), $this->open($credit)], 'The credit note pays the bill of its order');
        $this->assertRefused('matched with a payment', static fn(Connection $db) => Bills::reverse($db, $credit, '2026-06-30', 'x'));
        $this->change('close', $order);
    }

    public function testAnOpenOrderIsFinishedAfterItsProductAndSupplierWereRetired(): void
    {
        $order = $this->order([$this->goods('4', '1000')]);
        (new Model('erp_products'))->where('id', $this->coffee)->update(['is_active' => 0]);
        $this->receive($order, '1');
        $first = $this->bill($order, '1');

        foreach (['erp_products' => $this->coffee, 'erp_contacts' => $this->supplier] as $table => $id) {
            (new Model($table))->where('id', $id)->update(['deleted_at' => '2026-06-05 10:00:00']);
        }
        $this->receive($order, '3');
        $second = $this->bill($order, '3');
        $this->pay([$first => '1000', $second => '3000']);
        $this->assertBalances(['inventory' => '4000', 'cash' => '-4000']);
        $this->change('close', $order);

        $this->assertRefused('no longer exists or is inactive', fn(Connection $db) => Orders::saveDraft($db, null, $this->header(), [$this->goods('1', '1')]));
        $this->assertRefused('contact no longer exists', fn(Connection $db) => $this->postNew($db, ['kind' => 'bill', 'supplier_id' => $this->supplier, 'bill_date' => '2026-06-10', 'reference' => 'NEW'], [['description' => 'x', 'quantity' => '1', 'unit_price' => '1', 'account_id' => $this->account('6103')]]));
    }

    public function testFreeGoodsNeedNoBill(): void
    {
        $order = $this->order([$this->goods('2', '0')]);
        $this->receive($order, '2');
        $this->change('close', $order);
        $this->assertSame('closed', $this->row('erp_purchase_orders', $order)['status']);
        $this->assertBalances([]);

        $paid = $this->order([$this->goods('1', '500')]);
        $this->receive($paid, '1');
        $this->assertRefused('1 received and 0 billed', static fn(Connection $db) => Orders::close($db, $paid));
    }

    public function testReversingTakesEverythingBack(): void
    {
        $order   = $this->order([$this->goods('10', '100', ['tax_id' => $this->ppn])]);
        $receipt = $this->receive($order, '10');
        $bill    = $this->bill($order, '10', ['unit_price' => '120']);
        $this->assertRefused('Say why', static fn(Connection $db) => Receipts::reverse($db, $receipt, '2026-06-30', ' '));
        $this->assertRefused('dated before', static fn(Connection $db) => Bills::reverse($db, $bill, '2026-06-01', 'x'));
        Tx::run(static fn(Connection $db) => Bills::reverse($db, $bill, '2026-06-30', 'Wrong'));
        Tx::run(static fn(Connection $db) => Receipts::reverse($db, $receipt, '2026-06-30', 'Wrong'));
        $this->assertBalances([]);
        $this->assertSame('0.0000', Stock::onHand($this->db(), $this->coffee, $this->warehouse));
        $line = $this->line($order);
        $this->assertSame(['0.0000', '0.0000', '0.0000', '0.0000'], [$line['received_quantity'], $line['received_value'], $line['billed_quantity'], $line['billed_value']]);
        $this->assertRefused('receipts or bills', static fn(Connection $db) => Orders::toDraft($db, $order));
        $this->change('cancel', $order);
        $this->assertBalances([]);

        $order   = $this->order([$this->goods('10', '100')]);
        $receipt = $this->receive($order, '10');
        $back    = $this->receive($order, '3', 'return');
        $this->assertRefused('returned in the meantime', static fn(Connection $db) => Receipts::reverse($db, $receipt, '2026-06-30', 'x'));
        $this->assertRefused('Reverse them first', static fn(Connection $db) => Orders::cancel($db, $order));
        $this->receive($order, '3');
        $this->assertRefused('delivered again', static fn(Connection $db) => Receipts::reverse($db, $back, '2026-06-30', 'x'));
    }

    // -- Orders --------------------------------------------------------------------

    public function testAnOrderKeepsItsNumberWhenItIsChanged(): void
    {
        $order = $this->order([$this->goods('1', '100')]);
        $this->change('toDraft', $order);
        Tx::run(fn(Connection $db) => Orders::saveDraft($db, $order, $this->header(), [$this->goods('2', '100'), $this->goods('1', '')]));
        $this->assertRefused('already has a number', static fn(Connection $db) => Orders::deleteDraft($db, $order));
        Tx::run(static fn(Connection $db) => Orders::submit($db, $order, null));
        $row = $this->row('erp_purchase_orders', $order);
        $this->assertSame(['PO/2026/00001', '950.0000'], [$row['number'], $row['net']]); // the second line at the product's price of 750
        $this->assertRefused('order is confirmed', fn(Connection $db) => Orders::saveDraft($db, $order, $this->header(), [$this->goods('1', '1')]));
        $this->assertRefused('order is confirmed', static fn(Connection $db) => Orders::submit($db, $order, null));

        $draft = Tx::run(fn(Connection $db): string => Orders::saveDraft($db, null, $this->header(), [$this->goods('1', '1')]));
        $this->assertRefused('order is draft', fn(Connection $db) => $this->receiveIn($db, $draft, '1'));
        $this->change('deleteDraft', $draft);
        $this->assertSame(2, $this->rowsOf('erp_purchase_order_lines'));
    }

    public function testWrongOrdersAreRefused(): void
    {
        $customer = Tx::run(static fn(Connection $db): string => Contacts::save($db, null, ['name' => 'Budi', 'is_customer' => 1]));
        foreach ([
            'not a supplier' => [['supplier_id' => $customer], []], 'Choose a supplier' => [['supplier_id' => 'x'], []], 'Choose a warehouse' => [['warehouse_id' => ''], []], 'more than zero' => [[], ['quantity' => '-1']],
            'cannot be negative' => [[], ['unit_price' => '-1']], 'between 0 and 100' => [[], ['discount' => '101']], 'no longer exists' => [[], ['product_id' => self::ALICE]], 'Choose a tax' => [[], ['tax_id' => 'x']],
        ] as $message => [$header, $line]) {
            $this->assertRefused($message, fn(Connection $db) => Orders::saveDraft($db, null, $header + $this->header(), [$line + $this->goods('1', '100')]));
        }
        $this->assertRefused('at least one line', fn(Connection $db) => Orders::saveDraft($db, null, $this->header(), []));
        $this->assertSame(0, $this->rowsOf('erp_purchase_orders'));
    }

    public function testApprovalConfirmsOrReturnsTheOrder(): void
    {
        FixtureModule::set(['erp-purchasing' => json_decode((string) file_get_contents(ROOT . 'App/Modules/ErpPurchasing/module.json'), true)], ['erp-purchasing' => 'ErpPurchasing']);
        Tx::run(static fn(Connection $db) => Approvals::setRule($db, 'purchase-order', '1000', false));
        $order  = $this->order([$this->goods('1', '999')]);
        $large  = Tx::run(fn(Connection $db): string => Orders::saveDraft($db, null, $this->header(), [$this->goods('1', '1000')]));
        $status = fn(): array => [$this->row('erp_purchase_orders', $large)['status'], $this->row('erp_purchase_orders', $large)['number']];
        $submit = static fn(Connection $db): bool => Orders::submit($db, $large, self::ALICE);
        $decide = static fn(bool $approve): array => Tx::run(static fn(Connection $db): array => Approvals::decide($db, (new Model('erp_approvals'))->where('status', 'pending')->get(1)['id'], $approve, 'Too much', self::BOB, static fn(string $p): bool => $p === 'erp.purchasing.approve'));

        $this->assertFalse(Tx::run($submit));
        $this->assertSame(['pending', null], $status());
        $this->assertRefused('waiting for approval', fn(Connection $db) => $this->receiveIn($db, $large, '1'));
        $this->assertNull($decide(false)['after']);
        $this->assertSame(['draft', null], $status());

        Tx::run($submit);
        $this->change('toDraft', $large); // taken back before anyone decided
        $this->assertSame([], Approvals::pending(static fn(): bool => true));
        Tx::run($submit);
        $this->assertIsCallable($decide(true)['after']);
        $this->assertSame(['confirmed', 'PO/2026/00002'], $status());
        $this->assertSame('PO/2026/00001', $this->row('erp_purchase_orders', $order)['number']);
    }

    // -- Several at once -----------------------------------------------------------

    public function testParallelReceiptsAndBillsStayWithinTheOrder(): void
    {
        $order = $this->order([$this->goods('10', '100')]);
        $line  = $this->line($order)['id'];
        $code  = 'require $argv[1]; use App\Modules\ErpCore\Tx; use App\Modules\ErpPurchasing\{Bills, Receipts};
            for ($i = 0; $i < 4; $i++) foreach (["r", "b"] as $what) try {
                Tx::run(function ($db) use ($argv, $what, $i) {
                    if ($what === "r") { Receipts::post($db, "receipt", $argv[2], ["date" => "2026-06-05", "warehouse_id" => $argv[4]], [$argv[3] => "1"]); return; }
                    Bills::post($db, Bills::saveDraft($db, null, ["kind" => "bill", "order_id" => $argv[2], "bill_date" => "2026-06-05", "reference" => "P-$argv[5]-$i"], [["order_line_id" => $argv[3], "quantity" => "1", "unit_price" => "100"]]));
                }); echo $what;
            } catch (\DomainException) { echo "-"; }';
        $processes = $pipes = [];
        for ($i = 0; $i < 4; $i++) {
            $processes[$i] = proc_open([PHP_BINARY, '-r', $code, '--', dirname(__DIR__, 3) . '/bootstrap.php', $order, $line, $this->warehouse, (string) $i], [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes[$i], dirname(__DIR__, 4));
        }
        $output = '';
        foreach ($processes as $i => $process) {
            $output .= $part = (string) stream_get_contents($pipes[$i][1]);
            $this->assertSame(0, proc_close($process), $part);
        }
        $this->assertSame([10, 10, 12], [substr_count($output, 'r'), substr_count($output, 'b'), substr_count($output, '-')], $output);
        $this->assertBalances(['inventory' => '1000', 'payable' => '-1000']);
    }

    // -- Backup and uninstall ------------------------------------------------------

    public function testUninstallIsRefusedOnceSomethingHasANumber(): void
    {
        $this->assertNull((new Module())->canUninstall($this->db()));
        $this->order([$this->goods('1', '1')]);
        $this->assertStringContainsString('cannot be uninstalled', (string) (new Module())->canUninstall($this->db()));
    }

    #[RequiresPhpExtension('zip')]
    public function testPurchasingSurvivesABackup(): void
    {
        $order = $this->order([$this->goods('2', '100')]);
        $this->receive($order, '2');
        $bill     = $this->bill($order);
        $database = ['host' => TEST_DB_HOST, 'port' => TEST_DB_PORT, 'database' => TEST_DB_NAME, 'username' => TEST_DB_USER, 'password' => TEST_DB_PASS];
        $archive  = sys_get_temp_dir() . DS . 'vtx-erp-' . bin2hex(random_bytes(6)) . '.zip';
        try {
            $this->assertTrue(BackupManager::backup($database, false, $archive)['success']);
            $this->pay([$bill => '200']);
            $restored = BackupManager::restore($archive, $database);
            $this->assertTrue($restored['success'], $restored['message']);
        } finally {
            @unlink($archive);
            (new Model('settings'))->clearAllCache();
        }
        $this->assertSame([0, '200.0000'], [$this->rowsOf('erp_purchase_payments'), $this->open($bill)]);
        $this->pay([$bill => '200']);
        $this->assertBalances(['inventory' => '200', 'cash' => '-200']);
    }

    // -- Helpers -------------------------------------------------------------------

    private function product(string $name): string
    {
        $unit = (new Model('erp_units'))->where('decimals', 0)->orderBy('code', 'ASC')->get(1)['id'];

        return Tx::run(static fn(Connection $db): string => Catalog::save($db, null, ['code' => '', 'name' => $name, 'type' => 'stock', 'unit_id' => $unit, 'sales_price' => '0', 'purchase_price' => '750', 'min_stock' => null]));
    }

    private function goods(string $quantity, string $price, array $data = []): array
    {
        return $data + ['product_id' => $this->coffee, 'quantity' => $quantity, 'unit_price' => $price];
    }

    private function header(): array
    {
        return ['supplier_id' => $this->supplier, 'order_date' => '2026-06-01', 'warehouse_id' => $this->warehouse];
    }

    private function order(array $lines): string
    {
        return Tx::run(function (Connection $db) use ($lines): string {
            $id = Orders::saveDraft($db, null, $this->header(), $lines);
            $this->assertTrue(Orders::submit($db, $id, null));
            return $id;
        });
    }

    private function change(string $step, string $order): void
    {
        Tx::run(static fn(Connection $db) => Orders::$step($db, $order));
    }

    private function receive(string $order, string $quantity, string $kind = 'receipt'): string
    {
        return Tx::run(fn(Connection $db): string => $this->receiveIn($db, $order, $quantity, $kind));
    }

    private function receiveIn(Connection $db, string $order, string $quantity, string $kind = 'receipt'): string
    {
        return Receipts::post($db, $kind, $order, ['date' => '2026-06-05', 'warehouse_id' => $this->warehouse], [$this->line($order)['id'] => $quantity]);
    }

    private function bill(string $order, string $quantity = '', array $line = [], string $kind = 'bill'): string
    {
        return Tx::run(fn(Connection $db): string => $this->billIn($db, $order, $quantity ?: Money::plain($this->line($order)['quantity']), $line, $kind));
    }

    private function billIn(Connection $db, string $order, string $quantity, array $line = [], string $kind = 'bill'): string
    {
        static $n = 0;
        $from = $this->line($order);

        return $this->postNew($db, ['kind' => $kind, 'order_id' => $order, 'bill_date' => '2026-06-10', 'reference' => 'INV-' . ++$n], [
            $line + ['order_line_id' => $from['id'], 'quantity' => $quantity, 'unit_price' => Money::plain($from['unit_price']), 'discount' => Money::plain($from['discount']), 'tax_id' => $from['tax_id'] ?? 'none'],
        ]);
    }

    private function postNew(Connection $db, array $header, array $lines): string
    {
        $id = Bills::saveDraft($db, null, $header, $lines);
        Bills::post($db, $id);

        return $id;
    }

    private function pay(array $amounts): string
    {
        return Tx::run(fn(Connection $db): string => $this->payIn($db, $amounts));
    }

    private function payIn(Connection $db, array $amounts): string
    {
        return Payments::post($db, $this->supplier, ['date' => '2026-06-20', 'account_id' => $this->account('1102')], $amounts);
    }

    private function open(string $bill): string
    {
        return Bills::open($this->db(), $bill);
    }

    private function account(string $code): string
    {
        return (new Model('erp_accounts'))->where('code', $code)->get(1)['id'];
    }

    private function balance(string $name): string
    {
        $id = $name === 'cash' ? $this->account('1102') : (ctype_digit($name) ? $this->account($name) : Accounts::forRole($this->db(), $name));

        return Reports::balances($this->db(), null, '2026-12-31')[$id] ?? '0.0000';
    }

    /** Every account that is not named has to be zero; debits are positive. */
    private function assertBalances(array $expected): void
    {
        $expected = array_filter(array_map(static fn(string $v): string => Money::add($v), $expected), static fn(string $v): bool => !Money::isZero($v));
        $actual   = [];
        foreach (array_keys($expected) as $name) {
            $actual[$name] = $this->balance((string) $name);
        }
        $this->assertSame($expected, $actual);
        $this->assertCount(count($expected), array_filter(Reports::balances($this->db(), null, '2026-12-31'), static fn(string $v): bool => !Money::isZero($v)));
        $this->assertSame($this->balance('inventory'), Money::add('0', ...array_column(Stock::asOf($this->db(), '2026-12-31'), 'value')));
    }

    private function row(string $table, string $id): array
    {
        return (new Model($table))->where('id', $id)->get(1);
    }

    private function line(string $order): array
    {
        return (new Model('erp_purchase_order_lines'))->where('order_id', $order)->orderBy('position', 'ASC')->get(1);
    }

    private function rowsOf(string $table): int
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
