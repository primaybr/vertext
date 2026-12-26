<?php

declare(strict_types=1);

namespace Tests\App\Modules\ErpSales;

use App\CMS\BackupManager;
use App\CMS\Hooks;
use App\CMS\ModuleLoader;
use App\Modules\Catalog\Module as CatalogModule;
use App\Modules\Catalog\Products as Catalog;
use App\Modules\ErpAccounting\Accounts;
use App\Modules\ErpAccounting\Booking;
use App\Modules\ErpAccounting\Ledger;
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
use App\Modules\ErpPurchasing\Module as PurchasingModule;
use App\Modules\ErpSales\Deliveries;
use App\Modules\ErpSales\Invoices;
use App\Modules\ErpSales\Module;
use App\Modules\ErpSales\Orders;
use App\Modules\ErpSales\Payments;
use Core\Database\Connection;
use Core\Model;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use Tests\App\Support\DatabaseTestCase;
use Tests\App\Support\FixtureModule;

final class ErpSalesTest extends DatabaseTestCase
{
    private const ALICE = '11111111-1111-4111-8111-111111111111';
    private const BOB   = '22222222-2222-4222-8222-222222222222';

    private string $warehouse;
    private string $customer;
    private string $coffee;
    private string $ppn;

    protected function setUp(): void
    {
        parent::setUp();
        $db      = $this->db();
        $modules = [new CatalogModule(), new CoreModule(), new ContactsModule(), new AccountingModule(), new InventoryModule(), new PurchasingModule(), new Module()];
        // A table may be missing after another test class, so first complete, then start afresh from the top down
        foreach ([...$modules, ...array_reverse($modules), ...$modules] as $i => $module) {
            $i >= 7 && $i < 14 ? $module->uninstall($db) : $module->install($db);
        }
        Company::forget();
        Hooks::reset();
        FixtureModule::load('Catalog', 'ErpInventory');
        Tx::run(static fn(Connection $db) => Setup::run($db, 'indonesia', ['legal_name' => 'PT Maju', 'fiscal_start_month' => 1], 2026));
        Tx::run(static fn(Connection $db) => Accounts::loadChart($db, 'general'));
        $this->warehouse = (new Model('erp_warehouses'))->get(1)['id'];
        $this->ppn       = (new Model('erp_taxes'))->where('code', 'PPN')->get(1)['id'];
        $this->customer  = Tx::run(static fn(Connection $db): string => Contacts::save($db, null, ['name' => 'Toko Budi', 'is_customer' => 1, 'payment_terms_days' => 14]));
        $this->coffee    = $this->product('Coffee');
    }

    protected function tearDown(): void
    {
        foreach ([new Module(), new PurchasingModule(), new InventoryModule(), new AccountingModule()] as $module) {
            $module->uninstall($this->db());
        }
        Company::forget();
        ModuleLoader::refresh();
        Hooks::reset();
        parent::tearDown();
    }

    // -- The whole way -------------------------------------------------------------

    public function testFromQuoteToPayment(): void
    {
        $this->stock('10', '6000');
        $order = $this->draft([$this->goods('4', '1000', ['tax_id' => $this->ppn])]);
        $this->change('quote', $order);
        $row = $this->row('erp_sales_orders', $order);
        $this->assertSame(['quoted', 'QUO/2026/00001', null, 'Toko Budi', '4440.0000'], [$row['status'], $row['quote_number'], $row['number'], $row['customer_name'], $row['total']]);
        $this->assertRefused('order is quoted', fn(Connection $db) => $this->deliverIn($db, $order, '1'));
        $this->change('toDraft', $order);
        $this->change('quote', $order);
        $this->submit($order);
        $row = $this->row('erp_sales_orders', $order);
        $this->assertSame(['confirmed', 'QUO/2026/00001', 'SO/2026/00001'], [$row['status'], $row['quote_number'], $row['number']]);

        $this->deliver($order, '4');
        $this->assertBalances(['inventory' => '3600', 'cogs' => '2400', '3101' => '-6000']);
        $invoice = $this->invoice($order);
        $this->assertBalances(['inventory' => '3600', 'cogs' => '2400', '3101' => '-6000', 'receivable' => '4440', 'sales' => '-4000', 'output_tax' => '-440']);
        $row = $this->row('erp_sales_invoices', $invoice);
        $this->assertSame(['INV/2026/00001', '2026-06-24', 'Toko Budi'], [$row['number'], $row['due_on'], $row['customer_name']]);

        $this->pay([$invoice => '1440']);
        $payment = $this->pay([$invoice => '3000']);
        $this->assertSame('0.0000', $this->open($invoice));
        $this->assertBalances(['inventory' => '3600', 'cogs' => '2400', '3101' => '-6000', 'cash' => '4440', 'sales' => '-4000', 'output_tax' => '-440']);
        $this->assertRefused('paid or reversed in the meantime', fn(Connection $db) => $this->payIn($db, [$invoice => '1']));
        $this->assertRefused('matched with a payment', static fn(Connection $db) => Invoices::reverse($db, $invoice, '2026-06-30', 'x'));
        Tx::run(static fn(Connection $db) => Payments::reverse($db, $payment, '2026-06-30', 'Bounced'));
        $this->assertSame('3000.0000', $this->open($invoice));
        $this->assertRefused('in the meantime', static fn(Connection $db) => Payments::reverse($db, $payment, '2026-06-30', 'Again'));
        $this->assertRefused('between zero', fn(Connection $db) => $this->payIn($db, [$invoice => '3001']));
        $this->change('close', $order);
        $this->assertRefused('order is closed', fn(Connection $db) => $this->billIn($db, $order, '1'));
    }

    public function testReturnAndCreditNote(): void
    {
        $this->stock('10', '6000');
        $order = $this->order([$this->goods('4', '1000')]);
        $this->deliver($order, '4');
        $invoice = $this->invoice($order);
        $this->stock('10', '9000'); // what is left now costs more, the return must not

        $this->deliver($order, '1', 'return');
        $this->assertSame('1800.0000', $this->balance('cogs'));
        $this->assertSame('13200.0000', $this->balance('inventory'));
        $this->assertSame(['1.0000'], array_column(Tx::run(static fn(Connection $db): array => Invoices::proposal($db, 'credit', $order)), 'quantity'));
        $this->assertRefused('3 delivered and 4 invoiced', static fn(Connection $db) => Orders::close($db, $order));
        $credit = $this->invoice($order, '1', [], 'credit');
        $this->assertSame(['3000.0000', '0.0000', 'CN/2026/00001'], [$this->open($invoice), $this->open($credit), $this->row('erp_sales_invoices', $credit)['number']]);
        $this->assertBalances(['inventory' => '13200', 'cogs' => '1800', '3101' => '-15000', 'receivable' => '3000', 'sales' => '-3000']);
        $this->change('close', $order);
    }

    // -- Deliveries ----------------------------------------------------------------

    public function testReturnsComeBackAtWhatTheyCost(): void
    {
        $this->stock('3', '100');
        $order = $this->order([$this->goods('3', '50')]);
        foreach (['1', '2'] as $quantity) {
            $this->deliver($order, $quantity);
        }
        $this->assertSame('100.0000', $this->line($order)['delivered_cost']);
        foreach (['1', '1', '1'] as $quantity) {
            $this->deliver($order, $quantity, 'return');
        }
        $this->assertSame(['0.0000', '0.0000'], [$this->line($order)['delivered_quantity'], $this->line($order)['delivered_cost']]);
        $this->assertBalances(['inventory' => '100', '3101' => '-100']);
    }

    public function testReversingDeliveries(): void
    {
        $this->stock('10', '1000');
        $order = $this->order([$this->goods('10', '200')]);
        $first = $this->deliver($order, '5');
        $this->stock('5', '1500');
        $second = $this->deliver($order, '5');
        $this->assertSame('1500.0000', $this->balance('cogs')); // 500 and 1000
        $back = $this->deliver($order, '5', 'return');          // 750
        $this->assertRefused('returned again', static fn(Connection $db) => Deliveries::reverse($db, $second, '2026-06-30', 'x'));
        Tx::run(static fn(Connection $db) => Deliveries::reverse($db, $back, '2026-06-30', 'Not ours'));
        Tx::run(static fn(Connection $db) => Deliveries::reverse($db, $second, '2026-06-30', 'Wrong'));
        $this->assertRefused('in the meantime', static fn(Connection $db) => Deliveries::reverse($db, $second, '2026-06-30', 'Again'));
        Tx::run(static fn(Connection $db) => Deliveries::reverse($db, $first, '2026-06-30', 'Wrong'));
        $this->assertBalances(['inventory' => '2500', '3101' => '-2500']);
        $this->change('cancel', $order);
    }

    public function testNothingMoreThanOrderedOrInStock(): void
    {
        $this->stock('3', '300');
        $order = $this->order([$this->goods('5', '100')]);
        $this->assertRefused('at most 5 is still to be delivered', fn(Connection $db) => $this->deliverIn($db, $order, '6'));
        $this->assertRefused('3 in stock, 5 needed', fn(Connection $db) => $this->deliverIn($db, $order, '5'));
        $this->assertRefused('at most 0 can come back', fn(Connection $db) => $this->deliverIn($db, $order, '1', 'return'));
        $this->assertRefused('at least one quantity', fn(Connection $db) => $this->deliverIn($db, $order, '0'));
        $this->assertRefused('at most 5 are left to invoice', fn(Connection $db) => $this->billIn($db, $order, '6'));
        $this->assertRefused('only 0 were invoiced', fn(Connection $db) => $this->billIn($db, $order, '1', [], 'credit'));
        $this->assertSame([0, 0], [$this->rowsOf('erp_sales_deliveries'), $this->rowsOf('erp_sales_invoices')]);
        $this->assertSame('DO/2026/00001', $this->row('erp_sales_deliveries', $this->deliver($order, '3'))['number'], 'Refused documents leave no gap');
    }

    // -- Invoices ------------------------------------------------------------------

    public function testServicesNeedNoOrder(): void
    {
        $line = ['description' => 'Repair', 'quantity' => '1', 'unit_price' => '999', 'tax_id' => $this->ppn];
        $new  = fn(array $data, array $change) => fn(Connection $db): string => $this->postNew($db, $data + ['kind' => 'invoice', 'customer_id' => $this->customer, 'invoice_date' => '2026-06-10'], [$change + $line]);
        $id   = Tx::run($new(['rounding' => '1'], []));
        $this->assertBalances(['receivable' => '1110', 'sales' => '-999', 'output_tax' => '-110', 'rounding' => '-1']);
        $other = Tx::run($new([], ['account_id' => $this->account('6103'), 'tax_id' => 'none', 'unit_price' => '1']));
        $this->assertSame('-1.0000', $this->balance('6103'), 'A line can name another account');

        $this->assertRefused('needs a sales order', $new([], ['product_id' => $this->coffee]));
        $this->assertRefused('does not belong to the order', $new([], ['order_line_id' => self::ALICE]));
        $this->assertRefused('due before', $new(['due_on' => '2026-06-09'], []));
        $this->assertRefused('more than zero', $new(['rounding' => '-1109'], []));
        $this->assertRefused('Choose a customer', $new(['customer_id' => ''], []));
        $this->assertRefused('already been posted', static fn(Connection $db) => Invoices::post($db, $id));
        Tx::run(static fn(Connection $db) => Invoices::reverse($db, $id, '2026-06-30', 'Wrong'));
        Tx::run(static fn(Connection $db) => Invoices::reverse($db, $other, '2026-06-30', 'Wrong'));
        $this->assertRefused('only once', static fn(Connection $db) => Invoices::reverse($db, $id, '2026-06-30', 'Again'));
        $this->assertBalances([]);
    }

    public function testAnInvoiceKeepsTheAddressOfItsDay(): void
    {
        (new Model('erp_contact_addresses'))->save(['contact_id' => $this->customer, 'address' => 'Jl. Satu', 'city' => 'Solo', 'postal_code' => '57111', 'is_billing' => 1]);
        (new Model('erp_contact_addresses'))->save(['contact_id' => $this->customer, 'address' => 'Gudang', 'is_shipping' => 1]);
        $order   = $this->order([$this->goods('1', '100')]);
        $invoice = $this->invoice($order); // before the delivery
        (new Model('erp_contacts'))->where('id', $this->customer)->update(['name' => 'New name']);
        (new Model('erp_contact_addresses'))->where('contact_id', $this->customer)->update(['address' => 'Moved']);
        $row = $this->row('erp_sales_invoices', $invoice);
        $this->assertSame(['Toko Budi', "Jl. Satu\n57111 Solo", 'Gudang'], [$row['customer_name'], $row['customer_address'], $this->row('erp_sales_orders', $order)['delivery_address']]);
    }

    // -- Orders --------------------------------------------------------------------

    public function testTheCreditLimitCountsWhatIsOwedAndOrdered(): void
    {
        (new Model('erp_contacts'))->where('id', $this->customer)->update(['credit_limit' => '1000']);
        $this->stock('10', '1000');
        $first = $this->order([$this->goods('6', '100')]);
        $this->assertSame('600.0000', $this->exposure());
        $second = $this->draft([$this->goods('5', '100')]);
        $this->assertRefused('would owe Rp 1.100, more than the credit limit of Rp 1.000', static fn(Connection $db) => Orders::submit($db, $second, null));

        $this->deliver($first, '4');
        $invoice = $this->invoice($first, '4');
        $this->assertSame('600.0000', $this->exposure(), 'Invoicing changes nothing about the total');
        $this->pay([$invoice => '100']);
        $this->submit($second); // exactly the limit
        $this->assertSame('1000.0000', $this->exposure());
        $third = $this->draft([$this->goods('1', '100')]);
        $this->assertRefused('credit limit', static fn(Connection $db) => Orders::submit($db, $third, null));
        $this->assertTrue(Tx::run(static fn(Connection $db): bool => Orders::submit($db, $third, null, true)));
    }

    public function testStatesOfAnOrder(): void
    {
        $order = $this->draft([$this->goods('1', '')]);
        $this->assertSame('750.0000', $this->row('erp_sales_orders', $order)['net'], 'The price of the product');
        $this->assertRefused('only a draft', static fn(Connection $db) => Orders::cancel($db, $order));
        $this->change('quote', $order);
        $this->change('decline', $order);
        $this->assertRefused('order is declined', static fn(Connection $db) => Orders::submit($db, $order, null));
        $this->change('toDraft', $order);
        $this->assertRefused('already has a number', static fn(Connection $db) => Orders::deleteDraft($db, $order));
        $this->submit($order);
        $this->assertRefused('order is confirmed', static fn(Connection $db) => Orders::submit($db, $order, null));
        $this->change('toDraft', $order);
        $this->assertRefused('already an order', static fn(Connection $db) => Orders::quote($db, $order));
        $this->submit($order);
        $this->assertSame('SO/2026/00001', $this->row('erp_sales_orders', $order)['number']);
        $invoice = $this->invoice($order);
        $this->assertRefused('deliveries or invoices', static fn(Connection $db) => Orders::toDraft($db, $order));
        $this->assertRefused('delivered or invoiced', static fn(Connection $db) => Orders::cancel($db, $order));
        Tx::run(static fn(Connection $db) => Invoices::reverse($db, $invoice, '2026-06-30', 'x'));
        $this->change('cancel', $order);

        $draft = $this->draft([$this->goods('1', '1')]);
        $this->change('deleteDraft', $draft);
        $supplier = Tx::run(static fn(Connection $db): string => Contacts::save($db, null, ['name' => 'S', 'is_supplier' => 1]));
        $this->assertRefused('not a customer', fn(Connection $db) => Orders::saveDraft($db, null, ['customer_id' => $supplier] + $this->header(), [$this->goods('1', '1')]));
        $this->assertRefused('end before', fn(Connection $db) => Orders::saveDraft($db, null, ['valid_until' => '2026-05-01'] + $this->header(), [$this->goods('1', '1')]));
        $this->assertSame(1, $this->rowsOf('erp_sales_orders'));
    }

    public function testApprovalConfirmsOrReturnsTheOrder(): void
    {
        FixtureModule::set(['erp-sales' => json_decode((string) file_get_contents(ROOT . 'App/Modules/ErpSales/module.json'), true)], ['erp-sales' => 'ErpSales']);
        Tx::run(static fn(Connection $db) => Approvals::setRule($db, 'sales-order', '1000', false));
        $this->order([$this->goods('1', '999')]);
        $large  = $this->draft([$this->goods('1', '1000')]);
        $submit = static fn(Connection $db): bool => Orders::submit($db, $large, self::ALICE);
        $decide = static fn(bool $approve): array => Tx::run(static fn(Connection $db): array => Approvals::decide($db, (new Model('erp_approvals'))->where('status', 'pending')->get(1)['id'], $approve, 'Too cheap', self::BOB, static fn(string $p): bool => $p === 'erp.sales.approve'));
        $this->change('quote', $large);
        $this->assertFalse(Tx::run($submit));
        $this->assertNull($decide(false)['after']);
        $this->assertSame('draft', $this->row('erp_sales_orders', $large)['status']);
        $this->assertFalse(Tx::run($submit));
        $this->assertIsCallable($decide(true)['after']);
        $this->assertSame(['confirmed', 'SO/2026/00002'], [$this->row('erp_sales_orders', $large)['status'], $this->row('erp_sales_orders', $large)['number']]);
    }

    // -- Finishing what was ordered -------------------------------------------------

    public function testAnOpenOrderIsFinishedAfterItsProductAndCustomerWereRetired(): void
    {
        $this->stock('4', '400');
        $order = $this->order([$this->goods('4', '1000')]);
        (new Model('erp_products'))->where('id', $this->coffee)->update(['is_active' => 0]);
        $this->deliver($order, '1');
        $first = $this->invoice($order, '1');

        $this->retire('erp_products', $this->coffee);
        $this->retire('erp_contacts', $this->customer);
        $this->deliver($order, '3');
        $second = $this->invoice($order, '3');
        $this->pay([$first => '1000', $second => '2000']);
        $this->deliver($order, '1', 'return');
        $this->assertSame('Toko Budi', $this->row('erp_sales_invoices', $this->invoice($order, '1', [], 'credit'))['customer_name']);
        $this->assertBalances(['inventory' => '100', 'cogs' => '300', '3101' => '-400', 'sales' => '-3000', 'cash' => '3000']);
        $this->change('close', $order);
    }

    public function testNothingNewIsWrittenForRetiredRecords(): void
    {
        $service = ['description' => 'Repair', 'quantity' => '1', 'unit_price' => '100', 'tax_id' => 'none'];
        $order   = $this->order([$this->goods('1', '100')]);
        $draft   = $this->draft([$this->goods('1', '100')]);
        $this->retire('erp_products', $this->coffee);
        $this->assertRefused('no longer exists or is inactive', fn(Connection $db) => Orders::saveDraft($db, null, $this->header(), [$this->goods('1', '100')]));
        $this->assertRefused('no longer exists or is inactive', fn(Connection $db) => $this->postNew($db, ['kind' => 'invoice', 'order_id' => $order, 'invoice_date' => '2026-06-10'], [$this->goods('1', '100')]));

        $this->retire('erp_contacts', $this->customer);
        $this->assertRefused('contact no longer exists', static fn(Connection $db) => Orders::submit($db, $draft, null));
        $this->assertRefused('contact no longer exists', fn(Connection $db) => $this->postNew($db, ['kind' => 'invoice', 'customer_id' => $this->customer, 'invoice_date' => '2026-06-10'], [$service]));
        foreach (['manual', 'cash'] as $source) {
            $this->assertRefused('contact no longer exists', fn(Connection $db) => $this->receiveCash($db, '100', $source));
        }
    }

    public function testFreeGoodsNeedNoInvoice(): void
    {
        $this->stock('10', '1000');
        $order = $this->order([$this->goods('2', '0'), $this->goods('1', '500', ['discount' => '100'])]);
        foreach (Tx::run(static fn(Connection $db): array => Orders::lines($db, $order)) as $line) {
            Tx::run(fn(Connection $db) => Deliveries::post($db, 'delivery', $order, ['date' => '2026-06-05', 'warehouse_id' => $this->warehouse], [$line['id'] => $line['quantity']]));
        }
        $this->change('close', $order);
        $this->assertSame('closed', $this->row('erp_sales_orders', $order)['status']);
        $this->assertBalances(['inventory' => '700', 'cogs' => '300', '3101' => '-1000']);

        $paid = $this->order([$this->goods('1', '500')]);
        $this->deliver($paid, '1');
        $this->assertRefused('1 delivered and 0 invoiced', static fn(Connection $db) => Orders::close($db, $paid));
    }

    public function testAPaidInvoiceIsAnnouncedOnceHoweverItWasSettled(): void
    {
        $this->useOwnListeners();
        $heard = [];
        Hooks::listen('erp.invoice.paid', static function (array $payload) use (&$heard): void {
            $heard[] = $payload['number'];
        });
        $this->stock('10', '1000');

        $order   = $this->order([$this->goods('5', '100')]);
        $invoice = $this->invoice($order, '1');
        $this->pay([$invoice => '40']);
        $this->assertSame([], $heard);
        $payment = $this->pay([$invoice => '60']);
        $this->assertSame(['INV/2026/00001'], $heard);
        Tx::run(static fn(Connection $db) => Payments::reverse($db, $payment, '2026-06-30', 'Bounced'));
        $this->pay([$invoice => '60']);
        $this->assertSame(['INV/2026/00001'], $heard, 'Not again when it is paid a second time');

        $this->invoice($order, '2');
        $this->assertRefused('stop', function (Connection $db): void {
            $this->receiveCash($db, '200', 'cash');
            Ledger::settleOldest($db, $this->customer, 'receivable');
            throw new \DomainException('stop');
        });
        $this->assertCount(1, $heard, 'Nothing is announced that was not saved');
        Tx::run(fn(Connection $db) => $this->receiveCash($db, '200', 'cash'));
        Tx::run(fn(Connection $db) => Ledger::settleOldest($db, $this->customer, 'receivable'));
        $this->assertSame(['INV/2026/00001', 'INV/2026/00002'], $heard, 'Matched in Accounting');

        $this->invoice($order, '1');
        $this->invoice($order, '1', [], 'credit');
        $this->assertSame(['INV/2026/00001', 'INV/2026/00002', 'INV/2026/00003'], $heard, 'Settled by a credit note, which is not announced itself');

        $wrong = $this->invoice($order, '1');
        Tx::run(static fn(Connection $db) => Invoices::reverse($db, $wrong, '2026-06-30', 'Wrong'));
        $this->assertCount(3, $heard, 'A reversed invoice was not paid');
    }

    public function testAnUpdateDoesNotAnnounceOldInvoicesAgain(): void
    {
        $this->useOwnListeners();
        $order = $this->order([$this->goods('3', '100')]);
        $paid  = $this->invoice($order, '1');
        $open  = $this->invoice($order, '1');
        $this->pay([$paid => '100']);
        $db = $this->db();
        $db->query('ALTER TABLE erp_sales_invoices DROP COLUMN paid_announced_at');
        $db->execute();
        Tx::run(static fn(Connection $db) => (new Module())->upgrade($db, '0.0.2'));
        $this->assertNotNull($this->row('erp_sales_invoices', $paid)['paid_announced_at']);
        $this->assertNull($this->row('erp_sales_invoices', $open)['paid_announced_at']);
    }

    // -- Several at once -----------------------------------------------------------

    public function testParallelDeliveriesInvoicesAndPayments(): void
    {
        $this->stock('8', '800');
        $order   = $this->order([$this->goods('10', '100')]);
        $invoice = Tx::run(fn(Connection $db): string => $this->postNew($db, ['kind' => 'invoice', 'customer_id' => $this->customer, 'invoice_date' => '2026-06-10'], [['description' => 'x', 'quantity' => '1', 'unit_price' => '10', 'tax_id' => 'none']]));
        $code    = 'require $argv[1]; use App\Modules\ErpCore\Tx; use App\Modules\ErpSales\{Deliveries, Invoices, Payments};
            for ($i = 0; $i < 4; $i++) foreach (["d", "i", "p"] as $what) try {
                Tx::run(function ($db) use ($argv, $what) {
                    match ($what) {
                        "d" => Deliveries::post($db, "delivery", $argv[2], ["date" => "2026-06-12", "warehouse_id" => $argv[4]], [$argv[3] => "1"]),
                        "i" => Invoices::post($db, Invoices::saveDraft($db, null, ["kind" => "invoice", "order_id" => $argv[2], "invoice_date" => "2026-06-12"], [["order_line_id" => $argv[3], "quantity" => "1", "unit_price" => "100"]])),
                        "p" => Payments::post($db, $argv[5], ["date" => "2026-06-12", "account_id" => $argv[6]], [$argv[7] => "1"]),
                    };
                }); echo $what;
            } catch (\DomainException) { echo "-"; }';
        $processes = $pipes = [];
        for ($i = 0; $i < 4; $i++) {
            $processes[$i] = proc_open([PHP_BINARY, '-r', $code, '--', dirname(__DIR__, 3) . '/bootstrap.php', $order, $this->line($order)['id'], $this->warehouse, $this->customer, $this->account('1102'), $invoice], [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes[$i], dirname(__DIR__, 4));
        }
        $output = '';
        foreach ($processes as $i => $process) {
            $output .= $part = (string) stream_get_contents($pipes[$i][1]);
            $this->assertSame(0, proc_close($process), $part);
        }
        $this->assertSame([8, 10, 10], [substr_count($output, 'd'), substr_count($output, 'i'), substr_count($output, 'p')], $output);
        $this->assertBalances(['cogs' => '800', '3101' => '-800', 'receivable' => '1000', 'sales' => '-1010', 'cash' => '10']);
    }

    // -- Backup and uninstall ------------------------------------------------------

    public function testUninstallIsRefusedOnceSomethingHasANumber(): void
    {
        $this->assertNull((new Module())->canUninstall($this->db()));
        $this->change('quote', $this->draft([$this->goods('1', '1')]));
        $this->assertStringContainsString('cannot be uninstalled', (string) (new Module())->canUninstall($this->db()));
    }

    #[RequiresPhpExtension('zip')]
    public function testSalesSurviveABackup(): void
    {
        $this->stock('2', '100');
        $order = $this->order([$this->goods('2', '100')]);
        $this->deliver($order, '2');
        $invoice  = $this->invoice($order);
        $database = ['host' => TEST_DB_HOST, 'port' => TEST_DB_PORT, 'database' => TEST_DB_NAME, 'username' => TEST_DB_USER, 'password' => TEST_DB_PASS];
        $archive  = sys_get_temp_dir() . DS . 'vtx-erp-' . bin2hex(random_bytes(6)) . '.zip';
        try {
            $this->assertTrue(BackupManager::backup($database, false, $archive)['success']);
            $this->pay([$invoice => '200']);
            $restored = BackupManager::restore($archive, $database);
            $this->assertTrue($restored['success'], $restored['message']);
        } finally {
            @unlink($archive);
            (new Model('settings'))->clearAllCache();
        }
        $this->assertSame([0, '200.0000'], [$this->rowsOf('erp_sales_payments'), $this->open($invoice)]);
        $this->pay([$invoice => '200']);
        $this->assertBalances(['cogs' => '100', '3101' => '-100', 'sales' => '-200', 'cash' => '200']);
    }

    // -- Helpers -------------------------------------------------------------------

    private function product(string $name): string
    {
        $unit = (new Model('erp_units'))->where('decimals', 0)->orderBy('code', 'ASC')->get(1)['id'];

        return Tx::run(static fn(Connection $db): string => Catalog::save($db, null, ['code' => '', 'name' => $name, 'type' => 'stock', 'unit_id' => $unit, 'sales_price' => '750', 'purchase_price' => '0', 'min_stock' => null]));
    }

    private function goods(string $quantity, string $price, array $data = []): array
    {
        return $data + ['product_id' => $this->coffee, 'quantity' => $quantity, 'unit_price' => $price];
    }

    /** Opening stock, booked against equity. */
    private function stock(string $quantity, string $value): void
    {
        static $n = 0;
        $n++;
        Tx::run(function (Connection $db) use ($quantity, $value, $n): void {
            $entry = ['date' => '2026-06-01', 'source_type' => 'test', 'source_id' => sprintf('77777777-7777-4777-8777-%012d', $n), 'kind' => 'entry', 'description' => 'Opening'];
            Stock::move($db, $entry, [['product_id' => $this->coffee, 'warehouse_id' => $this->warehouse, 'quantity' => $quantity, 'value' => $value]]);
            Booking::post($db, $entry, [[Accounts::forRole($db, 'inventory'), $value], [$this->account('3101'), "-{$value}"]]);
        });
    }

    private function header(): array
    {
        return ['customer_id' => $this->customer, 'order_date' => '2026-06-01', 'warehouse_id' => $this->warehouse];
    }

    private function draft(array $lines): string
    {
        return Tx::run(fn(Connection $db): string => Orders::saveDraft($db, null, $this->header(), $lines));
    }

    private function submit(string $order): void
    {
        $this->assertTrue(Tx::run(static fn(Connection $db): bool => Orders::submit($db, $order, null)));
    }

    private function order(array $lines): string
    {
        $this->submit($id = $this->draft($lines));

        return $id;
    }

    private function change(string $step, string $order): void
    {
        Tx::run(static fn(Connection $db) => Orders::$step($db, $order));
    }

    private function deliver(string $order, string $quantity, string $kind = 'delivery'): string
    {
        return Tx::run(fn(Connection $db): string => $this->deliverIn($db, $order, $quantity, $kind));
    }

    private function deliverIn(Connection $db, string $order, string $quantity, string $kind = 'delivery'): string
    {
        return Deliveries::post($db, $kind, $order, ['date' => '2026-06-05', 'warehouse_id' => $this->warehouse], [$this->line($order)['id'] => $quantity]);
    }

    private function invoice(string $order, string $quantity = '', array $line = [], string $kind = 'invoice'): string
    {
        return Tx::run(fn(Connection $db): string => $this->billIn($db, $order, $quantity ?: Money::plain($this->line($order)['quantity']), $line, $kind));
    }

    private function billIn(Connection $db, string $order, string $quantity, array $line = [], string $kind = 'invoice'): string
    {
        $from = $this->line($order);

        return $this->postNew($db, ['kind' => $kind, 'order_id' => $order, 'invoice_date' => '2026-06-10'], [
            $line + ['order_line_id' => $from['id'], 'quantity' => $quantity, 'unit_price' => Money::plain($from['unit_price']), 'discount' => Money::plain($from['discount']), 'tax_id' => $from['tax_id'] ?? 'none'],
        ]);
    }

    private function postNew(Connection $db, array $header, array $lines): string
    {
        $id = Invoices::saveDraft($db, null, $header, $lines);
        Invoices::post($db, $id);

        return $id;
    }

    private function pay(array $amounts): string
    {
        return Tx::run(fn(Connection $db): string => $this->payIn($db, $amounts));
    }

    private function payIn(Connection $db, array $amounts): string
    {
        return Payments::post($db, $this->customer, ['date' => '2026-06-20', 'account_id' => $this->account('1102')], $amounts);
    }

    /** Money from the customer that is not matched with an invoice. */
    private function receiveCash(Connection $db, string $amount, string $source): string
    {
        return Ledger::post($db, ['date' => '2026-06-20', 'description' => 'Cash', 'source_type' => $source], [
            ['account_id' => $this->account('1102'), 'debit' => $amount], ['account_id' => Accounts::forRole($db, 'receivable'), 'credit' => $amount, 'contact_id' => $this->customer],
        ]);
    }

    private function retire(string $table, string $id): void
    {
        (new Model($table))->where('id', $id)->update(['deleted_at' => '2026-06-05 10:00:00']);
    }

    /** Listeners come from module.json of the enabled modules. */
    private function useOwnListeners(): void
    {
        FixtureModule::set(['erp-sales' => json_decode((string) file_get_contents(ROOT . 'App/Modules/ErpSales/module.json'), true)], ['erp-sales' => 'ErpSales']);
    }

    private function exposure(): string
    {
        return Orders::exposure($this->db(), $this->customer);
    }

    private function open(string $invoice): string
    {
        return Invoices::open($this->db(), $invoice);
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
        return (new Model('erp_sales_order_lines'))->where('order_id', $order)->orderBy('position', 'ASC')->get(1);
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
