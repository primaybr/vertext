<?php

declare(strict_types=1);

namespace Tests\App\Modules\ErpAccounting;

use App\CMS\BackupManager;
use App\Modules\ErpAccounting\Accounts;
use App\Modules\ErpAccounting\Ledger;
use App\Modules\ErpAccounting\Module;
use App\Modules\ErpAccounting\Reports;
use App\Modules\ErpContacts\Contacts;
use App\Modules\ErpContacts\Module as ContactsModule;
use App\Modules\ErpCore\Company;
use App\Modules\ErpCore\Module as CoreModule;
use App\Modules\ErpCore\Money;
use App\Modules\ErpCore\Period;
use App\Modules\ErpCore\Setup;
use App\Modules\ErpCore\Tx;
use Core\Database\Connection;
use Core\Model;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use Tests\App\Support\DatabaseTestCase;

final class ErpAccountingTest extends DatabaseTestCase
{
    private const DOCUMENT = '44444444-4444-4444-8444-444444444444';

    private string $customer;
    private string $other;

    protected function setUp(): void
    {
        parent::setUp();
        $db = $this->db();
        // From the top down; a table may be missing after another test class
        (new CoreModule())->install($db);
        (new ContactsModule())->install($db);
        foreach ([new Module(), new ContactsModule(), new CoreModule()] as $module) {
            $module->uninstall($db);
        }
        foreach ([new CoreModule(), new ContactsModule(), new Module()] as $module) {
            $module->install($db);
        }
        Company::forget();
        Tx::run(static fn(Connection $db) => Setup::run($db, 'indonesia', ['legal_name' => 'PT Maju', 'fiscal_start_month' => 1], 2026));
        Tx::run(static fn(Connection $db) => Accounts::loadChart($db, 'general'));
        $this->customer = $this->contact('Kopi');
        $this->other    = $this->contact('Teh');
    }

    protected function tearDown(): void
    {
        // Leaves the tables of the modules below free to be dropped by their own tests
        (new Module())->uninstall($this->db());
        Company::forget();
        parent::tearDown();
    }

    // -- Journals ----------------------------------------------------------------

    public function testOnlyBalancedJournalsArePosted(): void
    {
        $this->assertRefused('differ by Rp 1', fn(Connection $db) => Ledger::post($db, $this->entry(), $this->lines(['1102', 100], ['4101', -99])));
        $this->assertRefused('at least two lines', fn(Connection $db) => Ledger::post($db, $this->entry(), $this->lines(['1102', 0], ['4101', 0])));
        $this->assertSame(0, (int) (new Model('erp_journals'))->totalRows(), 'A refused posting leaves nothing');

        $this->post(['1102', 100], ['4101', -100], ['4102', 0]);
        $journal = (new Model('erp_journals'))->get(1);
        $this->assertSame(['JV/2026/00001', 'posted', '100.0000'], [$journal['number'], $journal['status'], $journal['total']]);
        $this->assertSame(2, (int) (new Model('erp_journal_lines'))->totalRows());
        $this->assertNotNull(Company::current()['currency_locked_at']);
        $this->assertStringContainsString('posted journals', (string) (new Module())->canUninstall($this->db()));
    }

    public function testWrongLinesAreRefused(): void
    {
        $id = $this->account('1102');
        foreach ([
            'choose an account' => ['account_id' => 'junk', 'debit' => '1'], 'cannot be negative' => ['account_id' => $id, 'debit' => '-1'], 'either a debit' => ['account_id' => $id, 'debit' => '1', 'credit' => '1'],
            'more decimals' => ['account_id' => $id, 'debit' => '1.5'], 'needs a contact' => ['account_id' => $this->account('1201'), 'debit' => '1'],
            'contact no longer exists' => ['account_id' => $id, 'debit' => '1', 'contact_id' => $id], 'valid date' => ['account_id' => $id, 'debit' => '1', 'due_on' => '2026-02-30'],
        ] as $message => $line) {
            $this->assertRefused($message, fn(Connection $db) => Ledger::saveDraft($db, null, $this->entry(), [$line]));
        }
        Tx::run(fn(Connection $db) => Accounts::save($db, $id, ['code' => '1102', 'name' => 'Bank', 'category' => 'cash', 'is_active' => 0]));
        $this->assertRefused('no longer active', fn(Connection $db) => Ledger::saveDraft($db, null, $this->entry(), [['account_id' => $id, 'debit' => '1']]));
    }

    public function testClosedPeriodsAcceptNothing(): void
    {
        $january = (new Model('erp_periods'))->where('starts_on', '2026-01-01')->get(1)['id'];
        Tx::run(static fn(Connection $db) => Period::close($db, $january, null));
        $this->assertRefused('is closed', fn(Connection $db) => Ledger::post($db, $this->entry('2026-01-31'), $this->lines(['1102', 1], ['4101', -1])));
        $this->assertRefused('no accounting period', fn(Connection $db) => Ledger::post($db, $this->entry('2027-01-01'), $this->lines(['1102', 1], ['4101', -1])));
        $this->assertIsString($this->post(['1102', 1], ['4101', -1]));
    }

    public function testADocumentIsBookedOnce(): void
    {
        $entry = $this->entry() + ['source_type' => 'invoice', 'source_id' => self::DOCUMENT];
        Tx::run(fn(Connection $db) => Ledger::post($db, $entry, $this->lines(['1102', 1], ['4101', -1])));
        try {
            Tx::run(fn(Connection $db) => Ledger::post($db, $entry, $this->lines(['1102', 1], ['4101', -1])));
            $this->fail('Booked twice');
        } catch (\Throwable $e) {
            $this->assertTrue(\App\CMS\DbError::isDuplicate($e), $e->getMessage());
        }
        $this->assertSame(1, (int) (new Model('erp_journals'))->totalRows());
    }

    public function testTheDatabaseItselfProtectsPostedJournals(): void
    {
        $id = $this->post(['1102', 100], ['4101', -100]);
        foreach ([
            "UPDATE erp_journals SET description = 'x' WHERE id = '{$id}'", "DELETE FROM erp_journals WHERE id = '{$id}'", "UPDATE erp_journal_lines SET debit = 5 WHERE debit > 0",
            "DELETE FROM erp_journal_lines WHERE journal_id = '{$id}'", "INSERT INTO erp_journal_lines (journal_id, position, account_id, debit) SELECT '{$id}', 9, id, 5 FROM erp_accounts LIMIT 1",
            "INSERT INTO erp_journals (entry_date, description, status, number) VALUES ('2026-01-01', 'x', 'posted', 'X')",
        ] as $sql) {
            $this->assertDatabaseRefuses($sql);
        }
        $draft = Tx::run(fn(Connection $db) => Ledger::saveDraft($db, null, $this->entry(), $this->lines(['1102', 100], ['4101', -99])));
        $this->assertDatabaseRefuses("UPDATE erp_journals SET status = 'posted', number = 'X' WHERE id = '{$draft}'");

        Tx::run(static fn(Connection $db) => Ledger::deleteDraft($db, $draft));
        $this->assertSame(1, (int) (new Model('erp_journals'))->totalRows());
        $this->assertRefused('already been posted', static fn(Connection $db) => Ledger::deleteDraft($db, $id));
    }

    public function testParallelPostingsGiveOneNumberEachAndOneDraftPostsOnce(): void
    {
        $draft = Tx::run(fn(Connection $db) => Ledger::saveDraft($db, null, $this->entry(), $this->lines(['1102', 7], ['4101', -7])));
        $code  = 'require $argv[1]; use App\Modules\ErpAccounting\Ledger; use App\Modules\ErpCore\Tx;
            try { Tx::run(fn($db) => Ledger::postDraft($db, $argv[2])); echo "posted "; } catch (\DomainException) { echo "refused "; }
            for ($i = 0; $i < 5; $i++) Tx::run(fn($db) => Ledger::post($db, ["date" => "2026-06-01", "description" => "P"], [["account_id" => $argv[3], "debit" => "1"], ["account_id" => $argv[4], "credit" => "1"]]));';
        $processes = $pipes = $outputs = [];
        for ($i = 0; $i < 3; $i++) {
            $processes[$i] = proc_open([PHP_BINARY, '-r', $code, '--', dirname(__DIR__, 3) . '/bootstrap.php', $draft, $this->account('1102'), $this->account('4101')],
                [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes[$i], dirname(__DIR__, 4));
        }
        foreach ($processes as $i => $process) {
            $outputs[$i] = (string) stream_get_contents($pipes[$i][1]);
            $this->assertSame(0, proc_close($process), $outputs[$i]);
        }
        sort($outputs);
        $this->assertSame(['posted ', 'refused ', 'refused '], $outputs);
        $numbers = array_column((new Model('erp_journals'))->orderBy('number', 'ASC')->get(), 'number');
        $this->assertSame(array_map(static fn(int $n): string => sprintf('JV/2026/%05d', $n), range(1, 16)), $numbers);
    }

    public function testAReversalTakesEverythingBack(): void
    {
        $id = $this->post(['1102', 100], ['4101', -100]);
        $this->assertRefused('before the journal', static fn(Connection $db) => Ledger::reverse($db, $id, '2026-05-31', 'Typo'));
        $reversal = Tx::run(static fn(Connection $db) => Ledger::reverse($db, $id, '2026-06-02', 'Typo'));

        $this->assertSame(['0.0000', '0.0000'], [$this->balance('1102'), $this->balance('4101')]);
        $this->assertRefused('already been reversed', static fn(Connection $db) => Ledger::reverse($db, $id, '2026-06-02', 'Again'));
        $this->assertRefused('reversal itself', static fn(Connection $db) => Ledger::reverse($db, $reversal, '2026-06-02', 'Back'));
    }

    // -- Open items --------------------------------------------------------------

    public function testPaymentsSettleTheOldestInvoicesFirst(): void
    {
        $this->invoice(1000, '2026-05-01', '2026-05-31');
        $this->invoice(500, '2026-04-01', '2026-04-30');
        $this->pay(1200, '2026-06-10');
        $this->assertSame(['500.0000', '1000.0000', '-1200.0000'], $this->open());

        $this->assertSame(2, Tx::run(fn(Connection $db) => Ledger::settleOldest($db, $this->customer, 'receivable')));
        $this->assertSame(['300.0000'], $this->open());
        $this->assertSame(0, Tx::run(fn(Connection $db) => Ledger::settleOldest($db, $this->customer, 'receivable')));

        // Seen from a day before the payment, both were still open
        $this->assertSame(['500.0000', '1000.0000'], $this->open('2026-06-09'));
    }

    public function testAgeingAddsUpToTheReceivablesAccount(): void
    {
        $this->invoice(1000, '2026-05-01', '2026-05-31');
        $this->invoice(500, '2026-01-01', '2026-01-31', $this->other);
        $this->pay(200, '2026-06-10');

        $ageing = Reports::ageing($this->db(), 'receivable', '2026-06-15');
        $this->assertSame(['Kopi', '1000.0000', '-200.0000', '800.0000'], [$ageing['rows'][0]['contact_name'], $ageing['rows'][0]['d30'], $ageing['rows'][0]['unmatched'], $ageing['rows'][0]['total']]);
        $this->assertSame(['Teh', '500.0000'], [$ageing['rows'][1]['contact_name'], $ageing['rows'][1]['older']]);
        $this->assertSame($this->balance('1201'), $ageing['totals']['total']);

        // Payables are positive too when the company owes
        Tx::run(fn(Connection $db) => Ledger::post($db, $this->entry(), $this->lines(['6103', 300], ['2101', -300, $this->customer])));
        $this->assertSame('300.0000', Reports::ageing($this->db(), 'payable', '2026-06-01')['totals']['current']);
    }

    public function testOnlyFittingItemsCanBeMatched(): void
    {
        $invoice = $this->invoice(100, '2026-05-01');
        $theirs  = $this->invoice(100, '2026-05-01', null, $this->other);
        $payment = $this->pay(60, '2026-05-02');
        $settle  = static fn(string $debit, string $credit, ?string $amount = null) => static fn(Connection $db) => Ledger::settle($db, $debit, $credit, $amount);

        $this->assertRefused('same contact', $settle($theirs, $payment));
        $this->assertRefused('cannot be matched', $settle($payment, $invoice));
        $this->assertRefused('cannot be matched', $settle($invoice, $invoice));
        $this->assertRefused('between zero and Rp 60', $settle($invoice, $payment, '61'));
        $this->assertRefused('between zero', $settle($invoice, $payment, '-1'));
        Tx::run($settle($invoice, $payment));
        $this->assertRefused('already settled', $settle($invoice, $payment));

        $match = (new Model('erp_settlements'))->get(1)['id'];
        Tx::run(static fn(Connection $db) => Ledger::unsettle($db, $match));
        $this->assertSame(['100.0000', '-60.0000'], $this->open());
    }

    public function testReversingAPaymentOpensTheInvoiceAgain(): void
    {
        $this->invoice(100, '2026-05-01');
        $this->pay(100, '2026-05-10');
        Tx::run(fn(Connection $db) => Ledger::settleOldest($db, $this->customer, 'receivable'));
        $payment = (new Model('erp_journals'))->where('description', 'Payment')->get(1)['id'];
        Tx::run(static fn(Connection $db) => Ledger::reverse($db, $payment, '2026-05-20', 'Bounced'));

        $this->assertSame(['100.0000'], $this->open());
        $this->assertSame([], $this->open('2026-05-15'), 'On that day it counted as paid');
        $this->assertSame(['100.0000'], $this->open('2026-05-20'));
        $match = (new Model('erp_settlements'))->whereNull('ended_on')->get(1)['id'];
        $this->assertRefused('stays matched with its reversal', static fn(Connection $db) => Ledger::unsettle($db, $match));
    }

    public function testARetiredContactOrAccountDoesNotBlockAReversal(): void
    {
        $this->invoice(100, '2026-05-01');
        $id = (new Model('erp_journals'))->get(1)['id'];
        (new Model('erp_contacts'))->where('id', $this->customer)->update(['deleted_at' => '2026-05-02 00:00:00']);
        Tx::run(fn(Connection $db) => Accounts::save($db, $this->account('4101'), ['code' => '4101', 'name' => 'Sales', 'category' => 'income', 'is_active' => 1]));
        Tx::run(static fn(Connection $db) => Ledger::reverse($db, $id, '2026-05-03', 'Wrong customer'));
        $this->assertSame('0.0000', $this->balance('1201'));
    }

    // -- Accounts ----------------------------------------------------------------

    public function testAccountsInUseKeepTheirMeaning(): void
    {
        $this->post(['1102', 100], ['6103', -100]);
        $save = fn(string $code, string $category, int $active = 1) => fn(Connection $db) => Accounts::save($db, $this->account($code), ['code' => $code, 'name' => 'X', 'category' => $category, 'is_active' => $active]);
        $this->assertRefused('same type', $save('6103', 'income'));
        $this->assertRefused('same type', $save('1102', 'receivable'));
        Tx::run($save('6103', 'other_expense'));
        $this->assertRefused('default account', $save('1201', 'current_asset'));
        $this->assertRefused('default account', $save('1201', 'receivable', 0));
        $this->assertRefused('has entries', fn(Connection $db) => Accounts::delete($db, $this->account('6103')));
        $this->assertRefused('default account', fn(Connection $db) => Accounts::delete($db, $this->account('1201')));
        Tx::run(fn(Connection $db) => Accounts::delete($db, $this->account('6108')));

        $this->assertSame($this->account('1201'), Accounts::forRole($this->db(), 'receivable'));
        $this->assertRefused('does not fit', fn(Connection $db) => Accounts::setRoles($db, ['receivable' => $this->account('1102')]));
        $this->assertRefused('does not fit', fn(Connection $db) => Accounts::setRoles($db, ['inventory' => $this->account('1201')]));
        Tx::run(static fn(Connection $db) => Accounts::setRoles($db, []));
        $this->assertRefused('No account is chosen for "Customer receivables"', static fn(Connection $db) => Accounts::forRole($db, 'receivable'));
    }

    public function testEveryChartIsComplete(): void
    {
        foreach (array_keys(Accounts::charts()) as $chart) {
            $db = $this->db();
            (new Module())->uninstall($db);
            (new Module())->install($db);
            $this->assertSame(43, Tx::run(static fn(Connection $db) => Accounts::loadChart($db, $chart)));
            $this->assertSame([], array_diff(array_keys(Accounts::ROLES), array_keys(Accounts::roles($db))), $chart);
        }
    }

    // -- Reports -----------------------------------------------------------------

    public function testStatementsAgreeAcrossYears(): void
    {
        Tx::run(static fn(Connection $db) => Period::createYear($db, 2027));
        $this->post(['1102', 1000], ['3101', -1000]);
        $this->post(['1102', 500], ['4101', -500]);
        $this->post(['5101', 200], ['1301', -200]);
        Tx::run(fn(Connection $db) => Ledger::post($db, $this->entry('2027-02-01'), $this->lines(['6103', 50], ['1102', -50])));
        Tx::run(fn(Connection $db) => Ledger::saveDraft($db, null, $this->entry('2027-02-01'), $this->lines(['1102', 9999], ['3101', -9999])));

        $result = Reports::profitAndLoss($this->db(), '2026-01-01', '2026-12-31');
        $this->assertSame(['300.0000', '300.0000'], [$result['gross'], $result['net']]);
        $this->assertSame('-50.0000', Reports::profitAndLoss($this->db(), '2027-01-01', '2027-12-31')['net']);

        $sheet = Reports::balanceSheet($this->db(), '2027-12-31');
        $this->assertSame(['1250.0000', '1250.0000'], [$sheet['assets'], Money::add($sheet['liabilities'], $sheet['equity'])]);
        $this->assertSame(['Capital' => '1000.0000', 'Result of earlier years' => '300.0000', 'Result of this year' => '-50.0000'], array_column($sheet['sections']['equity']['rows'], 'amount', 'name'));

        $trial = Reports::trialBalance($this->db(), '2027-01-01', '2027-12-31');
        $this->assertSame(['0.0000', '50.0000', '50.0000', '0.0000'], [$trial['opening'], $trial['debit'], $trial['credit'], $trial['closing']]);
        $opening = array_column($trial['rows'], 'opening', 'name');
        $this->assertSame(['1500.0000', '-300.0000', '0.0000'], [$opening['Bank'], $opening['Result of earlier years'], $opening['Rent']]);
        $this->assertArrayNotHasKey('Sales', $opening);
    }

    public function testTheGeneralLedgerRunsOnAcrossPages(): void
    {
        foreach ([10, 20, 30] as $amount) {
            $this->post(['1102', $amount], ['4101', -$amount]);
        }
        $account = (new Model('erp_accounts'))->where('code', '1102')->get(1);
        $page    = Reports::generalLedger($this->db(), $account, '2026-06-01', '2026-06-30', 2, 2);
        $this->assertSame([3, '60.0000', '60.0000'], [$page['total'], $page['lines'][0]['balance'], $page['closing']]);
        $later = Reports::generalLedger($this->db(), $account, '2026-07-01', '2026-07-31', 10);
        $this->assertSame(['60.0000', '60.0000', []], [$later['opening'], $later['closing'], $later['lines']]);
    }

    public function testTheFiscalYearFollowsTheCompany(): void
    {
        $this->assertSame('2026-01-01', Reports::yearStart('2026-12-31'));
        (new Model('erp_company'))->where('singleton', 1)->update(['fiscal_start_month' => 4]);
        Company::forget();
        $this->assertSame(['2025-04-01', '2026-04-01'], [Reports::yearStart('2026-03-31'), Reports::yearStart('2026-04-01')]);
    }

    // -- Backup ------------------------------------------------------------------

    #[RequiresPhpExtension('zip')]
    public function testPostedJournalsSurviveABackup(): void
    {
        $this->invoice(100, '2026-05-01');
        $database = ['host' => TEST_DB_HOST, 'port' => TEST_DB_PORT, 'database' => TEST_DB_NAME, 'username' => TEST_DB_USER, 'password' => TEST_DB_PASS];
        $archive  = sys_get_temp_dir() . DS . 'vtx-erp-' . bin2hex(random_bytes(6)) . '.zip';
        try {
            $this->assertTrue(BackupManager::backup($database, false, $archive)['success']);
            $this->post(['1102', 1], ['4101', -1]);
            $restored = BackupManager::restore($archive, $database);
            $this->assertTrue($restored['success'], $restored['message']);
        } finally {
            @unlink($archive);
            (new Model('settings'))->clearAllCache();
        }
        $this->assertSame(['100.0000'], $this->open());
        $this->assertSame(1, (int) (new Model('erp_journals'))->totalRows());
        $this->assertDatabaseRefuses('DELETE FROM erp_journals');
    }

    // -- Helpers -----------------------------------------------------------------

    private function entry(string $date = '2026-06-01', string $description = 'Test'): array
    {
        return ['date' => $date, 'description' => $description];
    }

    /** @param array{0: string, 1: int, 2?: string, 3?: ?string} ...$lines Account code, amount (negative is credit), contact, due date */
    private function lines(array ...$lines): array
    {
        return array_map(fn(array $line): array => [
            'account_id' => $this->account($line[0]), $line[1] < 0 ? 'credit' : 'debit' => (string) abs($line[1]), 'contact_id' => $line[2] ?? null, 'due_on' => $line[3] ?? null,
        ], $lines);
    }

    private function post(array ...$lines): string
    {
        return Tx::run(fn(Connection $db): string => Ledger::post($db, $this->entry(), $this->lines(...$lines)));
    }

    /** @return string The receivable line */
    private function invoice(int $amount, string $date, ?string $due = null, ?string $contact = null): string
    {
        return $this->item($this->entry($date, 'Invoice'), $this->lines(['1201', $amount, $contact ?? $this->customer, $due], ['4101', -$amount]));
    }

    private function pay(int $amount, string $date): string
    {
        return $this->item($this->entry($date, 'Payment'), $this->lines(['1201', -$amount, $this->customer], ['1102', $amount]));
    }

    private function item(array $entry, array $lines): string
    {
        $id = Tx::run(static fn(Connection $db): string => Ledger::post($db, $entry, $lines));

        return (new Model('erp_journal_lines'))->where('journal_id', $id)->where('position', 1)->get(1)['id'];
    }

    private function open(?string $date = null): array
    {
        return array_column(Reports::openItems($this->db(), 'receivable', $date, $this->customer), 'open');
    }

    private function balance(string $code): string
    {
        return Reports::balances($this->db(), null, '2099-12-31')[$this->account($code)] ?? '0.0000';
    }

    private function account(string $code): string
    {
        return (new Model('erp_accounts'))->where('code', $code)->get(1)['id'];
    }

    private function contact(string $name): string
    {
        return Tx::run(static fn(Connection $db): string => Contacts::save($db, null, ['name' => $name, 'is_customer' => 1]));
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

    private function assertDatabaseRefuses(string $sql): void
    {
        try {
            Tx::run(static function (Connection $db) use ($sql): void {
                $db->query($sql);
                $db->execute();
            });
        } catch (\Throwable $e) {
            $this->assertMatchesRegularExpression('/cannot be changed|does not balance|starts as a draft/', $e->getMessage() . ($e->getPrevious()?->getMessage() ?? ''));
            return;
        }
        $this->fail("Accepted: {$sql}");
    }

    private function db(): Connection
    {
        // Kept, because a connection goes back to the pool together with its Model
        static $orm;

        return ($orm ??= new Model('settings'))->db;
    }
}
