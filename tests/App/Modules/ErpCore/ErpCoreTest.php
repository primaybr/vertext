<?php

declare(strict_types=1);

namespace Tests\App\Modules\ErpCore;

use App\CMS\Currency;
use App\CMS\ModuleLoader;
use App\CMS\Trash;
use App\Modules\Catalog\Module as CatalogModule;
use App\Modules\ErpCore\Approvals;
use App\Modules\ErpCore\Company;
use App\Modules\ErpCore\Module;
use App\Modules\ErpCore\Money;
use App\Modules\ErpCore\Period;
use App\Modules\ErpCore\Sequence;
use App\Modules\ErpCore\Setup;
use App\Modules\ErpCore\Tax;
use App\Modules\ErpCore\Tx;
use Core\Database\Connection;
use Core\Model;
use Tests\App\Support\DatabaseTestCase;
use Tests\App\Support\FixtureModule;

final class ErpCoreTest extends DatabaseTestCase
{
    private const ALICE = '11111111-1111-4111-8111-111111111111';
    private const BOB   = '22222222-2222-4222-8222-222222222222';
    private const ORDER = '33333333-3333-4333-8333-333333333333';

    /** @var list<array> Decisions the pretend document type was told about */
    public static array $decided = [];
    public static ?string $refuse = null;

    protected function setUp(): void
    {
        parent::setUp();
        $db = $this->db();
        // The catalogue holds the units. A table may be missing after another test class, so first complete, then start afresh
        foreach ([new CatalogModule(), new Module()] as $module) {
            $module->install($db);
        }
        (new Module())->uninstall($db);
        (new CatalogModule())->uninstall($db);
        (new Model('settings'))->where('grp', 'currency')->delete(); // the company leaves its currency to the site
        Currency::forget();
        (new CatalogModule())->install($db);
        (new Module())->install($db);
        self::$decided = [];
        self::$refuse  = null;
    }

    protected function tearDown(): void
    {
        ModuleLoader::refresh();
        Company::forget();
        parent::tearDown();
    }

    // -- Money -------------------------------------------------------------------

    public function testArithmeticIsExactAndRoundsHalvesAwayFromZero(): void
    {
        $this->assertSame('0.3000', Money::add('0.1', '0.2'));
        $this->assertSame('99999999999999.9999', Money::sub('100000000000000', '0.0001'));
        $this->assertSame('3', Money::round('2.5', 0));
        $this->assertSame('-3', Money::round('-2.5', 0));
        $this->assertSame('1.01', Money::round('1.005', 2));
        $this->assertSame('0.00', Money::round('-0.001', 2));
        $this->assertSame('0.3333', Money::div('1', '3'));
        $this->assertSame('2.2500', Money::mul('1.5', '1.5'));
    }

    public function testNumbersAreReadAndWrittenTheWayTheCompanyWritesThem(): void
    {
        $this->assertSame('1234.5000', Money::parse('1,234.5'));
        $this->assertSame('$ 1,234.50', Money::withSymbol('1234.5'));

        $this->setUpIndonesia();
        $this->assertSame('1500000.5000', Money::parse(' 1.500.000,50 '));
        $this->assertSame('1500000.0000', Money::parse('1500000'));
        $this->assertSame('-Rp 1.500.001', Money::withSymbol('-1500000.5'));
        $this->assertSame('999', Money::format('999'));
        $this->assertSame('2,5', Money::plain('2.5000'));
        $this->assertSame('10', Money::plain('10.0000'));

        foreach (['1.5', '1,234.5', '1.50.000', '', 'abc', '1e5', '1,23456', '999999999999999', '-', "1\n"] as $wrong) {
            try {
                Money::parse($wrong === "1\n" ? '1,' : $wrong);
                $this->fail("\"{$wrong}\" was accepted");
            } catch (\DomainException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    // -- Taxes -------------------------------------------------------------------

    public function testPpnIsTwelvePercentOfElevenTwelfths(): void
    {
        $this->setUpIndonesia();
        $db   = $this->db();
        $rate = Tax::rateOn($db, $this->id('erp_taxes', 'PPN'), '2026-12-25');

        $this->assertSame('12% of 11/12', Tax::describe($rate));
        $expected = ['net' => '1000000.0000', 'base' => '916667.0000', 'tax' => '110000.0000', 'gross' => '1110000.0000'];
        $this->assertSame($expected, Tax::calculate('1000000', $rate));
        $this->assertSame($expected, Tax::calculate('1110000', $rate, true));
        // Net and tax always add up to the total, whatever the rounding
        $included = Tax::calculate('99999', $rate, true);
        $this->assertSame('99999.0000', Money::add($included['net'], $included['tax']));
    }

    public function testTheRateOfTheDocumentDateApplies(): void
    {
        $this->setUpIndonesia();
        $db  = $this->db();
        $tax = $this->id('erp_taxes', 'PPN-LUX');

        $this->assertSame('110000.0000', Tax::calculate('1000000', Tax::rateOn($db, $tax, '2025-01-31'))['tax']);
        $this->assertSame('120000.0000', Tax::calculate('1000000', Tax::rateOn($db, $tax, '2025-02-01'))['tax']);

        $this->expectException(\DomainException::class);
        Tax::rateOn($db, $tax, '2024-12-31');
    }

    // -- Document numbers ----------------------------------------------------------

    public function testNumbersCountPerPeriodOfTheDocumentDate(): void
    {
        $take = fn(string $date): string => Tx::run(static fn(Connection $db): string => Sequence::next($db, 'invoice', $date));
        Sequence::register($this->db(), 'invoice', 'Invoices', 'INV/{YYYY}/{ROMAN}/{SEQ:4}', 'month');

        $this->assertSame('INV/2026/III/0001', $take('2026-03-31'));
        $this->assertSame('INV/2026/IV/0001', $take('2026-04-01'));
        $this->assertSame('INV/2026/III/0002', $take('2026-03-02'), 'a backdated document continues its own month');

        // A module update registers again and must not undo the administrator's pattern
        Tx::run(fn(Connection $db) => Sequence::change($db, $this->id('erp_sequences', 'invoice'), 'F-{YY}{MM}-{SEQ:3}', 'month'));
        Sequence::register($this->db(), 'invoice', 'Invoices', 'INV/{YYYY}/{ROMAN}/{SEQ:4}', 'month');
        $this->assertSame('F-2603-003', $take('2026-03-05'));

        $this->assertRefused('Numbers have already been issued', fn(Connection $db) => Sequence::change($db, $this->id('erp_sequences', 'invoice'), 'F-{YY}-{SEQ:3}', 'year'));
    }

    public function testAFailedDocumentGivesItsNumberBack(): void
    {
        Sequence::register($this->db(), 'order', 'Orders', 'SO-{SEQ:3}', 'never');
        try {
            Tx::run(static function (Connection $db): void {
                Sequence::next($db, 'order', '2026-01-01');
                throw new \RuntimeException('saving failed');
            });
        } catch (\RuntimeException) {
        }
        $this->assertSame('SO-001', Tx::run(static fn(Connection $db): string => Sequence::next($db, 'order', '2026-01-01')));

        $this->expectException(\LogicException::class);
        Sequence::next($this->db(), 'order', '2026-01-01'); // outside a transaction
    }

    public function testParallelProcessesGetEveryNumberOnce(): void
    {
        Sequence::register($this->db(), 'order', 'Orders', 'SO-{SEQ:3}', 'never');
        $code = 'require $argv[1]; for ($i = 0; $i < 20; $i++) echo App\Modules\ErpCore\Tx::run('
            . 'fn($db) => App\Modules\ErpCore\Sequence::next($db, "order", "2026-01-01")), "\n";';

        $numbers = [];
        foreach ($this->parallel($code, [[], [], []]) as $output) {
            array_push($numbers, ...explode("\n", trim($output)));
        }
        sort($numbers);
        $this->assertSame(array_map(static fn(int $n): string => sprintf('SO-%03d', $n), range(1, 60)), $numbers);
    }

    public function testPatternsThatWouldRepeatNumbersAreRefused(): void
    {
        foreach ([['INV-{SEQ}', 'year'], ['INV-{YYYY}-{SEQ}', 'month'], ['INV-{MM}-{SEQ}', 'month'], ['INV-{YYYY}', 'year'],
            ['{SEQ}{SEQ}', 'never'], ['INV {SEQ}', 'never'], ['{DAY}-{SEQ}', 'never'], ['{SEQ}', 'weekly']] as [$pattern, $reset]) {
            try {
                Sequence::check($pattern, $reset);
                $this->fail("{$pattern} / {$reset} was accepted");
            } catch (\DomainException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    // -- Periods -----------------------------------------------------------------

    public function testPeriodsCloseInOrderAndClosedOnesRefuseDocuments(): void
    {
        $this->setUpIndonesia();
        $month = fn(int $n): string => (string) (new Model('erp_periods'))->where('starts_on', sprintf('2026-%02d-01', $n))->get(1)['id'];
        $open  = static fn(string $date) => static fn(Connection $db): array => Period::assertOpen($db, $date);

        $this->assertRefused('Close Jan 2026 first', static fn(Connection $db) => Period::close($db, $month(2), null));
        $this->assertSame('Jan 2026', Tx::run(static fn(Connection $db): string => Period::close($db, $month(1), self::ALICE)));
        Tx::run(static fn(Connection $db): string => Period::close($db, $month(2), self::ALICE));

        $this->assertRefused('Jan 2026 is closed', $open('2026-01-31'));
        $this->assertSame('Mar 2026', Tx::run($open('2026-03-01'))['name']);
        $this->assertRefused('no accounting period for 2027-01-01', $open('2027-01-01'));
        $this->assertRefused('not a valid date', $open('2026-02-30'));

        $this->assertRefused('Reopen the later periods first', static fn(Connection $db) => Period::reopen($db, $month(1)));
        Tx::run(static fn(Connection $db): string => Period::reopen($db, $month(2)));
        $this->assertSame('Feb 2026', Tx::run($open('2026-02-28'))['name']);
    }

    public function testFiscalYearsFollowEachOther(): void
    {
        Tx::run(static fn(Connection $db) => Company::update($db, ['legal_name' => 'PT Maju', 'fiscal_start_month' => 4]));
        Tx::run(static fn(Connection $db) => Period::createYear($db, 2026));
        $this->assertRefused('already exists', static fn(Connection $db) => Period::createYear($db, 2026));
        $this->assertRefused('next is 2027', static fn(Connection $db) => Period::createYear($db, 2028));
        Tx::run(static fn(Connection $db) => Period::createYear($db, 2027));

        $periods = (new Model('erp_periods'))->orderBy('starts_on', 'ASC')->get();
        $this->assertCount(24, $periods);
        $this->assertSame(['2026-04-01', '2028-03-31'], [$periods[0]['starts_on'], $periods[23]['ends_on']]);
        $this->assertSame('2028-02-29', $periods[22]['ends_on']);
        $this->assertRefused('start of the fiscal year', static fn(Connection $db) => Company::update($db, ['fiscal_start_month' => 1]));
    }

    public function testTheNextFiscalYearIsAddedInTime(): void
    {
        $lastDay = static fn(): ?string => (new Model('erp_periods'))->orderBy('ends_on', 'DESC')->get(1)['ends_on'] ?? null;
        Period::addUpcoming('2026-12-31');
        $this->assertNull($lastDay(), 'Not before the company setup');

        $this->setUpIndonesia();
        Period::addUpcoming('2026-10-31');
        $this->assertSame('2026-12-31', $lastDay());
        Period::addUpcoming('2026-11-01');
        Period::addUpcoming('2026-11-02');
        $this->assertSame('2027-12-31', $lastDay());
        Period::addUpcoming('2029-06-01');
        $this->assertSame('2029-12-31', $lastDay(), 'Catches up after a long break');
        $this->assertCount(48, (new Model('erp_periods'))->get());
    }

    public function testWorkAfterTheCommitRunsOnlyWhenItWasSaved(): void
    {
        $ran = [];
        $add = static function (string $name) use (&$ran): void {
            Tx::afterCommit(static function () use ($name, &$ran): void {
                $ran[] = $name;
            });
        };
        $this->assertSame('result', Tx::run(static function (Connection $db) use ($add, &$ran): string {
            $add('first');
            Tx::afterCommit(static fn() => throw new \RuntimeException('A listener is broken'));
            $add('second');
            $ran[] = 'work';
            return 'result';
        }));
        $this->assertRefused('stop', static function (Connection $db) use ($add): void {
            $add('undone');
            throw new \DomainException('stop');
        });
        Tx::run(static fn(Connection $db) => null);
        $this->assertSame(['work', 'first', 'second'], $ran);
    }

    public function testClosingWaitsForADocumentThatIsBeingPosted(): void
    {
        $this->setUpIndonesia();
        $january = (string) (new Model('erp_periods'))->where('starts_on', '2026-01-01')->get(1)['id'];

        $connect  = static fn(): \PDO => new \PDO('pgsql:host=' . TEST_DB_HOST . ';port=' . TEST_DB_PORT . ';dbname=' . TEST_DB_NAME, TEST_DB_USER, TEST_DB_PASS);
        $monitor  = $connect();
        $waited   = false;
        $children = [];
        Tx::run(function (Connection $db) use ($january, $monitor, &$waited, &$children, &$pipes): void {
            Period::assertOpen($db, '2026-01-15');
            $children = $this->start('require $argv[1]; App\Modules\ErpCore\Tx::run(fn($db) => App\Modules\ErpCore\Period::close($db, $argv[2], null)); echo "closed";', [[$january]], $pipes);
            for ($i = 0; $i < 100 && !$waited; $i++) {
                usleep(50_000);
                $waited = (int) $monitor->query("SELECT COUNT(*) FROM pg_stat_activity WHERE datname = current_database() AND wait_event_type = 'Lock'")->fetchColumn() === 1;
            }
        });
        $this->assertSame(['closed'], $this->finish($children, $pipes));
        $this->assertTrue($waited, 'closing waited for the open transaction');
    }

    // -- Company -----------------------------------------------------------------

    public function testTheCurrencyIsFixedOnceAnAmountIsPosted(): void
    {
        $this->setUpIndonesia();
        Tx::run(static fn(Connection $db) => Company::update($db, ['currency_code' => 'SGD', 'currency_decimals' => 2]));
        Tx::run(static fn(Connection $db) => Company::lockCurrency($db));

        $this->assertRefused('currency cannot change', static fn(Connection $db) => Company::update($db, ['currency_code' => 'IDR']));
        $this->assertRefused('currency cannot change', static fn(Connection $db) => Company::update($db, ['currency_decimals' => 0]));
        Tx::run(static fn(Connection $db) => Company::update($db, ['legal_name' => 'PT Baru']));
        $this->assertSame('PT Baru', Company::current()['legal_name']);
    }

    public function testTheProfileIsChecked(): void
    {
        $this->setUpIndonesia();
        foreach ([
            ['legal_name' => ' '], ['currency_code' => 'rupiah'], ['currency_decimals' => 5], ['decimal_separator' => '.'],
            ['email' => 'nobody'], ['tax_number' => '123'], ['tax_number' => '01.234.567.8-901.00X'], ['country' => 'IDN'],
        ] as $wrong) {
            $this->assertRefused('', static fn(Connection $db) => Company::update($db, $wrong), json_encode($wrong));
        }
        Tx::run(static fn(Connection $db) => Company::update($db, ['tax_number' => '01.234.567.8-901.000']));
        Tx::run(static fn(Connection $db) => Company::update($db, ['tax_number' => '0012345678901000']));
        $this->assertSame('0012345678901000', Company::current()['tax_number']);
    }

    public function testSetupRunsOnceAndEveryPresetWorks(): void
    {
        foreach (array_keys(Setup::presets()) as $preset) {
            (new Module())->uninstall($this->db());
            (new Module())->install($this->db());
            $run = static fn(Connection $db) => Setup::run($db, $preset, ['legal_name' => 'PT Maju', 'fiscal_start_month' => 1], 2026);
            Tx::run($run);
            $this->assertRefused('already been set up', $run);
            $this->assertSame(12, (int) (new Model('erp_periods'))->totalRows(), $preset);
            $this->assertGreaterThan(5, (int) (new Model('erp_units'))->totalRows(), $preset);
        }
        $this->assertSame('IDR', Company::current()['currency_code'], 'indonesia is the last preset');
    }

    // -- Approvals ---------------------------------------------------------------

    public function testApprovalNeedsARuleAndASecondPerson(): void
    {
        $this->declareOrders();
        $needed = fn(string $amount): bool => Approvals::isNeeded($this->db(), 'order', $amount);
        $this->assertFalse($needed('999999999'), 'no rule, no approval');
        Tx::run(static fn(Connection $db) => Approvals::setRule($db, 'order', '5000000', false));
        $this->assertFalse($needed('4999999.9999'));
        $this->assertTrue($needed('5000000'));

        $id = $this->requestApproval();
        $this->assertRefused('already been requested', fn(Connection $db) => Approvals::request($db, 'order', ['document_id' => self::ORDER, 'title' => 'x', 'url' => '/x'], self::ALICE));
        $this->assertCount(1, Approvals::pending(static fn(): bool => true));
        $this->assertSame([], Approvals::pending(static fn(): bool => false));

        $decide = static fn(bool $approve, string $who, bool $may = true, string $note = '') => static fn(Connection $db): array
            => Approvals::decide($db, $id, $approve, $note, $who, static fn(string $p): bool => $may && $p === 'orders.approve');
        $this->assertRefused('not allowed', $decide(true, self::BOB, false));
        $this->assertRefused('Someone other', $decide(true, self::ALICE));
        $this->assertRefused('Say why', $decide(false, self::BOB));
        $this->assertSame([], self::$decided);

        Tx::run($decide(true, self::BOB));
        $this->assertSame([[self::ORDER, true]], self::$decided);
        $this->assertRefused('in the meantime', $decide(true, self::BOB));
        $this->assertCount(1, self::$decided, 'the second click did nothing');
    }

    public function testADecisionIsUndoneWhenTheDocumentCannotFollow(): void
    {
        $this->declareOrders();
        $id           = $this->requestApproval();
        self::$refuse = 'The period is closed.';
        $this->assertRefused('The period is closed.', static fn(Connection $db) => Approvals::decide($db, $id, true, '', self::BOB, static fn(): bool => true));
        $this->assertSame('pending', (new Model('erp_approvals'))->where('id', $id)->get(1)['status']);

        Tx::run(static fn(Connection $db) => Approvals::withdraw($db, 'order', self::ORDER));
        $this->assertSame([], Approvals::pending(static fn(): bool => true));
    }

    // -- Module ------------------------------------------------------------------

    public function testItStaysInstalledOnceNumbersWereIssued(): void
    {
        $this->assertNull((new Module())->canUninstall($this->db()));
        Sequence::register($this->db(), 'order', 'Orders', 'SO-{SEQ}', 'never');
        Tx::run(static fn(Connection $db): string => Sequence::next($db, 'order', '2026-01-01'));
        $this->assertStringContainsString('cannot be uninstalled', (string) (new Module())->canUninstall($this->db()));
    }

    public function testTrashKeepsWhatIsStillInUse(): void
    {
        $this->setUpIndonesia();
        FixtureModule::load('Catalog', 'ErpCore');
        $db = $this->db();
        $db->query('CREATE TABLE erp_test_lines (unit_id UUID REFERENCES erp_units(id) ON DELETE RESTRICT)');
        $db->execute();
        try {
            $used = $this->id('erp_units', 'KG');
            $db->query("INSERT INTO erp_test_lines VALUES ('{$used}')");
            $db->execute();
            (new Model('erp_units'))->whereIn(['code' => ['KG', 'BOX']])->update(['deleted_at' => date('Y-m-d H:i:s')]);
            $type = Trash::types()['erp_units'];

            $this->assertSame(1, Trash::purgeAll($type), 'only the unused one is deleted');
            $this->assertSame(['KG'], array_column((new Model('erp_units'))->whereNotNull('deleted_at')->get(), 'code'));
            $this->expectExceptionMessage('still used by other records');
            Trash::purge($type, $used);
        } finally {
            $db->query('DROP TABLE erp_test_lines');
            $db->execute();
        }
    }

    // -- Helpers -----------------------------------------------------------------

    /** Handler of the pretend document type. */
    public static function decided(Connection $db, array $approval, bool $approved): void
    {
        if (self::$refuse !== null) {
            throw new \DomainException(self::$refuse);
        }
        self::$decided[] = [$approval['document_id'], $approved];
    }

    private function declareOrders(): void
    {
        class_exists('App\Modules\Fixture\Approve', false) || class_alias(self::class, 'App\Modules\Fixture\Approve');
        FixtureModule::enable(['approvals' => ['order' => ['label' => 'Orders', 'permission' => 'orders.approve', 'decided' => 'Approve::decided']]]);
    }

    private function requestApproval(): string
    {
        return Tx::run(static fn(Connection $db): string => Approvals::request($db, 'order',
            ['document_id' => self::ORDER, 'title' => 'PO-1', 'url' => '/admin/erp', 'amount' => '6000000'], self::ALICE));
    }

    private function setUpIndonesia(): void
    {
        Tx::run(static fn(Connection $db) => Setup::run($db, 'indonesia', ['legal_name' => 'PT Maju', 'fiscal_start_month' => 1], 2026));
    }

    private function assertRefused(string $message, callable $work, string $label = ''): void
    {
        try {
            Tx::run($work);
        } catch (\DomainException $e) {
            $this->assertStringContainsString($message, $e->getMessage(), $label);
            return;
        }
        $this->fail("Not refused: {$message} {$label}");
    }

    private function db(): Connection
    {
        // Kept, because a connection goes back to the pool together with its Model
        static $orm;

        return ($orm ??= new Model('settings'))->db;
    }

    private function id(string $table, string $code): string
    {
        return (string) (new Model($table))->where('code', $code)->get(1)['id'];
    }

    /** @return list<string> What each process printed */
    private function parallel(string $code, array $arguments): array
    {
        return $this->finish($this->start($code, $arguments, $pipes), $pipes);
    }

    private function start(string $code, array $arguments, ?array &$pipes): array
    {
        $processes = $pipes = [];
        foreach ($arguments as $i => $args) {
            $processes[$i] = proc_open([PHP_BINARY, '-r', $code, '--', dirname(__DIR__, 3) . '/bootstrap.php', ...$args],
                [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes[$i], dirname(__DIR__, 4));
        }

        return $processes;
    }

    private function finish(array $processes, array $pipes): array
    {
        $outputs = [];
        foreach ($processes as $i => $process) {
            $outputs[$i] = (string) stream_get_contents($pipes[$i][1]);
            $this->assertSame(0, proc_close($process), $outputs[$i]);
        }

        return $outputs;
    }
}
