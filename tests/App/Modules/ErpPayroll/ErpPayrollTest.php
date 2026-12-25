<?php

declare(strict_types=1);

namespace Tests\App\Modules\ErpPayroll;

use App\Models\SettingModel;
use App\Modules\ErpAccounting\Accounts;
use App\Modules\ErpAccounting\Module as AccountingModule;
use App\Modules\ErpContacts\Module as ContactsModule;
use App\Modules\ErpCore\Approvals;
use App\Modules\ErpCore\Company;
use App\Modules\ErpCore\Module as CoreModule;
use App\Modules\ErpCore\Money;
use App\Modules\ErpCore\Period;
use App\Modules\ErpCore\Setup;
use App\Modules\ErpCore\Tx;
use App\Modules\ErpHr\Attendance;
use App\Modules\ErpHr\Contracts;
use App\Modules\ErpHr\Employees;
use App\Modules\ErpHr\Leaves;
use App\Modules\ErpHr\Module as HrModule;
use App\Modules\ErpPayroll\Module;
use App\Modules\ErpPayroll\PayData;
use App\Modules\ErpPayroll\PaySetup;
use App\Modules\ErpPayroll\Runs;
use App\Modules\ErpPayroll\WageTax;
use Core\Database\Connection;
use Core\Model;
use Tests\App\Support\DatabaseTestCase;
use Tests\App\Support\FixtureModule;

/** June 2025 has 21 working days, July 23, and January 23. The preset's figures are used throughout. */
final class ErpPayrollTest extends DatabaseTestCase
{
    private const ALICE = '11111111-1111-4111-8111-111111111111';
    private const BOB   = '22222222-2222-4222-8222-222222222222';
    private const MODULES = ['erp-hr' => 'ErpHr', 'erp-payroll' => 'ErpPayroll'];

    private string $budi;

    protected function setUp(): void
    {
        parent::setUp();
        $db = $this->db();
        $modules = [new CoreModule(), new ContactsModule(), new AccountingModule(), new HrModule(), new Module()];
        // A table may be missing after another test class, so first complete, then start afresh from the top down
        foreach ([...$modules, ...array_reverse($modules), ...$modules] as $i => $module) {
            $i >= 5 && $i < 10 ? $module->uninstall($db) : $module->install($db);
        }
        (new SettingModel())->clearAllCache();
        Company::forget();
        Tx::run(static fn(Connection $db) => Setup::run($db, 'indonesia', ['legal_name' => 'PT Maju', 'fiscal_start_month' => 1], 2025));
        Company::forget();
        Tx::run(static function (Connection $db): void {
            Accounts::loadChart($db, 'indonesia');
            PaySetup::loadPreset($db, 'indonesia', '0.24');
        });
        FixtureModule::set(array_map(static fn(string $dir): array => json_decode((string) file_get_contents(ROOT . "App/Modules/{$dir}/module.json"), true), self::MODULES), self::MODULES);
        $this->budi = $this->employee('Budi', '10000000');
    }

    protected function tearDown(): void
    {
        $db = $this->db();
        foreach ([new Module(), new HrModule(), new AccountingModule()] as $module) {
            $module->uninstall($db);
        }
        Company::forget();
        parent::tearDown();
    }

    // -- Income tax: the worked examples in the annex of PMK 168/2023 -----------------

    public function testOfficialExamplesOfTheMonthlyRate(): void
    {
        $table = PaySetup::preset('indonesia')['tax']['data'];
        foreach ([
            ['K/0', '30080000', '3910400'], ['K/0', '35080000', '4911200'], ['K/0', '50080000', '9014400'], ['TK/0', '15500000', '1085000'], ['TK/0', '17500000', '1400000'],
            ['TK/0', '22500000', '2025000'], ['K/3', '30000000', '3300000'], ['TK/0', '65605059', '13777062'],
            ['TK/0', '5400000', '0'], ['TK/0', '5400001', '13500'], ['K/1', '6200000', '0'], ['TK/0', '1400000001', '476000000'],
        ] as [$status, $gross, $tax]) {
            $this->assertSame("{$tax}.0000", WageTax::monthly($table, $status, $gross), "{$status} {$gross}");
        }
        $this->assertSame([44, 40, 41], array_map('count', array_values($table['monthly'])));
    }

    public function testOfficialExamplesOfTheYear(): void
    {
        $table = PaySetup::preset('indonesia')['tax']['data'];
        foreach ([
            'A, a whole year' => ['K/0', ['gross' => '450960000', 'contributions' => '3600000', 'withheld' => '50120000', 'months' => 12], '382860000', '64715000', '14595000'],
            'B, from September' => ['TK/0', ['gross' => '62000000', 'contributions' => '400000', 'withheld' => '3255000', 'months' => 4], '5600000', '280000', '-2975000'],
            'C, resident from September' => ['TK/0', ['gross' => '62000000', 'contributions' => '3100000', 'withheld' => '3255000', 'months' => 4, 'annualise' => true], '116700000', '3835000', '580000'],
            'D, until August' => ['TK/0', ['gross' => '140000000', 'contributions' => '800000', 'withheld' => '9800000', 'months' => 8], '81200000', '6180000', '-3620000'],
            'D, next employer' => ['TK/0', ['gross' => '90000000', 'contributions' => '400000', 'withheld' => '6075000', 'months' => 4], '33600000', '1680000', '-4395000'],
            'D, with the earlier income' => ['TK/0', ['gross' => '90000000', 'contributions' => '400000', 'withheld' => '6075000', 'months' => 4, 'prior_net' => '135200000', 'prior_tax' => '6180000'], '168800000', '19320000', '7065000'],
            'E, leaves the country' => ['TK/0', ['gross' => '140000000', 'contributions' => '0', 'withheld' => '9800000', 'months' => 8, 'annualise' => true], '150000000', '11000000', '1200000'],
        ] as $name => [$status, $year, $taxable, $tax, $due]) {
            $steps = WageTax::yearly($table, $status, $year);
            $this->assertSame(["{$taxable}.0000", "{$tax}.0000", "{$due}.0000"], [$steps['taxable'], $steps['tax'], $steps['due']], $name);
        }
        // 3,000,000 + 28,500,000 + 62,500,000 + 1,350,000,000 + 350,000,000
        $this->assertSame('1794000000.0000', WageTax::progressive($table, '6000000000'));
        $this->assertSame('0', WageTax::progressive($table, '-5'));
    }

    // -- One payroll ------------------------------------------------------------------

    public function testAMonthIsCalculatedApprovedBookedAndPaid(): void
    {
        $meal = $this->component('MEAL', 'present');
        $fix  = $this->component('POST', 'prorated', ['in_wage' => 1]);
        $loan = $this->component('LOAN', 'month', ['kind' => 'deduction', 'affects_tax' => 0, 'account_id' => $this->account('1404')]);
        $this->assign($meal, '25000');
        $this->assign($fix, '1000000');
        $this->assign($loan, '200000');
        $this->attend($this->budi, '2025-06-01', '2025-06-30');
        $run  = $this->payroll('2025-06');
        $slip = $this->slip($run);

        // 21 days at work. Wage 11,000,000: JHT 3.7/2, JP 2/1 of at most 10,547,400, JKK 0.24, JKM 0.3, health 4/1.
        // Taxed are 11,525,000 and what the company pays for JKK, JKM and health, 499,400, at 4%
        $this->assertSame(['Basic salary' => '10000000', 'MEAL' => '525000', 'POST' => '1000000', 'LOAN' => '200000', 'BPJS JHT (old age)' => '220000', 'BPJS JKK (work accidents)' => '0', 'BPJS JKM (death)' => '0',
            'BPJS JP (pension)' => '105474', 'BPJS Kesehatan (health)' => '110000', 'Income tax' => '480976'], $this->lines($slip));
        $this->assertSame(['11525000', '12024400', '325474', '435474', '1117348', '10408550'], $this->amounts($slip, 'gross', 'taxable', 'contributions', 'social_employee', 'social_employer', 'net'));

        Tx::run(static fn(Connection $db) => Runs::submit($db, $run, self::ALICE));
        $this->assertRefused('Someone other than', fn(Connection $db) => $this->decide($db, $run, true, self::ALICE));
        $this->decideOn($run);
        $row = $this->runRow($run);
        $this->assertSame(['posted', 'PAY/2025/0001'], [$row['status'], $row['number']]);
        $this->assertSame(['1404' => '-200000', '2104' => '-480976', '2105' => '-10408550', '2106' => '-1552822', '6101' => '11525000', '6102' => '1117348'], $this->journal($row['journal_id']));
        $this->assertStringContainsString('cannot be uninstalled', (string) (new Module())->canUninstall($this->db()));

        $this->assertRefused('cannot be dated before', fn(Connection $db) => Runs::pay($db, $run, '2025-06-29', $this->account('1102')));
        $this->assertRefused('Choose the cash', fn(Connection $db) => Runs::pay($db, $run, '2025-07-01', $this->account('6101')));
        $payment = Tx::run(fn(Connection $db): string => Runs::pay($db, $run, '2025-07-01', $this->account('1102')));
        $this->assertRefused('already paid', fn(Connection $db) => Runs::pay($db, $run, '2025-07-01', $this->account('1102')));
        $this->assertSame(['1102' => '-10408550', '2105' => '10408550'], $this->journal((new Model('erp_pay_payments'))->where('id', $payment)->get(1)['journal_id']));

        $this->assertRefused('Reverse the payment first', static fn(Connection $db) => Runs::reverse($db, $run, '2025-07-02', 'Wrong'));
        Tx::run(static fn(Connection $db) => Runs::reversePayment($db, $payment, '2025-07-02', 'Wrong account'));
        Tx::run(fn(Connection $db): string => Runs::pay($db, $run, '2025-07-03', $this->account('1101')));
        $this->assertSame('10408550', $this->plain(Runs::payment($this->db(), $run)['amount']));
    }

    public function testPaidTimeCannotChangeUntilThePayrollIsReversed(): void
    {
        $type = array_column((new Model('erp_leave_types'))->get(), 'id', 'code')['UNPAID'];
        $leave = Tx::run(function (Connection $db) use ($type): string {
            $id = Leaves::request($db, $this->budi, ['type_id' => $type, 'starts_on' => '2025-06-24', 'ends_on' => '2025-07-04', 'is_half' => false, 'reason' => ''], null)['id'];
            $approval = (string) Model::on($db, 'erp_approvals')->where('document_id', $id)->get(1)['id'];
            Approvals::decide($db, $approval, true, '', self::BOB, static fn(): bool => true);
            return $id;
        });
        $run = $this->payroll('2025-06', ['days_to' => '2025-06-25']);
        $this->assertSame('-952381', $this->lines($this->slip($run))['Unpaid days']); // two of 21 days
        $this->book($run);

        $contract = (new Model('erp_contracts'))->where('employee_id', $this->budi)->get(1);
        $change   = fn(array $data): callable => fn(Connection $db) => Contracts::save($db, $this->budi, $contract['id'], $data + ['type' => 'permanent', 'starts_on' => '2025-01-01', 'ends_on' => null, 'note' => '', 'salary' => '10000000', 'salary_per' => 'month']);
        $day      = ['status' => 'present', 'clock_in' => '', 'clock_out' => '', 'break_minutes' => 0, 'note' => ''];
        $refused  = [
            fn(Connection $db) => Attendance::save($db, $this->budi, '2025-06-25', $day), fn(Connection $db) => Attendance::clear($db, $this->budi, '2025-06-02'), $change(['salary' => '11000000']), $change(['ends_on' => '2025-06-29']),
            fn(Connection $db) => Contracts::delete($db, $this->budi, $contract['id']), fn(Connection $db) => Employees::leave($db, $this->budi, '2025-06-29', ''),
            fn(Connection $db) => Contracts::save($db, $this->budi, null, ['type' => 'permanent', 'starts_on' => '2025-06-30', 'ends_on' => null, 'note' => '', 'salary' => '1', 'salary_per' => 'month']),
        ];
        foreach ($refused as $work) {
            $this->assertRefused('already paid', $work);
        }
        Tx::run($change(['note' => 'Better note']));
        $this->assertSame(0, Tx::run(static fn(Connection $db): int => Attendance::fill($db, '2025-06-20', '', $day)));
        // Of the leave, only what is not paid yet can be cancelled
        $this->assertSame('2025-06-25', Tx::run(static fn(Connection $db): ?string => Leaves::cancel($db, $leave)));
        $this->assertSame(['2025-06-25', '2.0', 'approved'], array_values(array_intersect_key((new Model('erp_leaves'))->select('ends_on, days, status')->where('id', $leave)->get(1), ['ends_on' => 1, 'days' => 1, 'status' => 1])));
        $this->assertRefused('already paid', static fn(Connection $db) => Leaves::cancel($db, $leave));
        Tx::run(fn(Connection $db) => Attendance::save($db, $this->budi, '2025-06-26', $day));

        // The next payroll goes on where the last one stopped
        $suggested = Runs::suggest($this->db());
        $this->assertSame(['2025-07', '2025-07-31', '2025-06-26', '2025-07-31', true], array_values($suggested));
        $july = $this->payroll('2025-07', ['days_from' => '2025-07-01']);
        $this->assertSame('2025-06-26', $this->runRow($july)['days_from']);
        Tx::run(static fn(Connection $db) => Runs::delete($db, $july));

        Tx::run(static fn(Connection $db) => Runs::reverse($db, $run, '2025-06-30', 'Wrong days'));
        $this->assertSame([null, null], [$this->employeeRow($this->budi)['paid_until'], $this->employeeRow($this->budi)['closed_until']]);
        Tx::run($change(['salary' => '11000000']));
        $again = $this->payroll('2025-06');
        $this->assertSame('11000000', $this->lines($this->slip($again))['Basic salary']);
    }

    public function testPartsOfAMonthAndOtherWages(): void
    {
        $meal = $this->component('MEAL', 'present');
        $post = $this->component('POST', 'prorated');
        $ani  = $this->employee('Ani', '10500000', ['joined_on' => '2025-06-16']);
        $this->assign($post, '2100000', $ani, '2025-06-16');
        $this->attend($ani, '2025-06-16', '2025-06-30');
        $this->mark($ani, '2025-06-18', 'absent');
        $citra = $this->employee('Citra', '200000', ['type' => 'casual', 'salary_per' => 'day']);
        $this->attend($citra, '2025-06-02', '2025-06-04');
        $this->assign($meal, '25000', $citra);
        $dedi = $this->employee('Dedi', '50000', ['type' => 'intern', 'salary_per' => 'hour']);
        Tx::run(static fn(Connection $db) => Attendance::save($db, $dedi, '2025-06-02', ['status' => 'present', 'clock_in' => '08:00', 'clock_out' => '16:00', 'break_minutes' => 30, 'note' => '']));
        $eka = $this->employee('Eka', '6300000');
        Tx::run(static fn(Connection $db) => Contracts::save($db, $eka, null, ['type' => 'permanent', 'starts_on' => '2025-06-16', 'ends_on' => null, 'note' => '', 'salary' => '8400000', 'salary_per' => 'month']));
        foreach ([$ani, $citra, $dedi, $eka] as $id) {
            $this->noSchemes($id);
        }
        $run = $this->payroll('2025-06');

        // 11 of 21 days, one of them unpaid. 6,000,000 is taxed at 0.75%
        $this->assertSame(['Basic salary' => '5500000', 'Unpaid days' => '-500000', 'POST' => '1000000', 'Income tax' => '45000'], $this->lines($this->slip($run, $ani)));
        $this->assertSame(['Wages' => '600000', 'MEAL' => '75000'], $this->lines($this->slip($run, $citra)));
        $this->assertSame(['Wages' => '375000', 'Income tax' => '18750'], $this->lines($this->slip($run, $dedi)));
        // 10 days of the old contract, 11 of the new one
        $this->assertSame(['3000000', '4400000'], $this->amounts($this->slipLines($this->slip($run, $eka)), 0, 1));
        $issues = implode(' ', array_column(json_decode($this->runRow($run)['issues'], true), 'text'));
        $this->assertStringContainsString('42 working days have neither', $issues); // Budi 21 and Eka 21
        $this->book($run);
        $this->assertSame('2025-06-30', $this->employeeRow($citra)['closed_until']);
    }

    // -- The year ---------------------------------------------------------------------

    /** Example B of the regulation, run as four payrolls. */
    public function testDecemberSettlesTheYear(): void
    {
        $pension = $this->component('PENSION', 'month', ['kind' => 'deduction', 'account_id' => $this->account('2106')]);
        $tono    = $this->employee('Tono', '15500000', ['joined_on' => '2025-09-01', 'status' => 'TK/0']);
        $this->noSchemes($tono);
        $this->assign($pension, '100000', $tono, '2025-09-01');
        $this->leaves($this->budi, '2025-08-31');
        foreach (['2025-09', '2025-10', '2025-11'] as $month) {
            $run = $this->payroll($month);
            $this->assertSame(['1085000', '14315000'], $this->amounts($this->slip($run, $tono), 'tax', 'net'));
            $this->book($run);
        }
        $run  = $this->payroll('2025-12');
        $slip = $this->slip($run, $tono);
        $this->assertSame(['-2975000', '18375000'], $this->amounts($slip, 'tax', 'net'));
        $steps = json_decode($slip['tax_steps'], true);
        $this->assertSame(['yearly', '5600000', '280000'], [$steps['method'], $this->plain($steps['taxable']), $this->plain($steps['tax'])]);
        $this->book($run);
        $this->assertSame('2975000', $this->journal($this->runRow($run)['journal_id'])['2104']);

        // Paid in December after the settlement: the year is settled again
        $extra = $this->payroll('2025-12', ['kind' => 'extra']);
        Tx::run(fn(Connection $db) => Runs::addExtra($db, $extra, $tono, $this->componentId('BONUS'), '10000000', 'Year'));
        $this->assertSame(['500000'], $this->amounts($this->slip($extra, $tono), 'tax')); // 5% of all of it, because the job expenses are at their limit
    }

    public function testLeavingSettlesTheYear(): void
    {
        $dina = $this->employee('Dina', '17500000', ['joined_on' => '2025-06-01', 'status' => 'TK/0', 'prior_net' => '84500000', 'prior_tax' => '7000000']);
        $this->noSchemes($dina);
        $first = $this->payroll('2025-06');
        $this->assertSame(['1400000'], $this->amounts($this->slip($first, $dina), 'tax'));
        $this->book($first);
        $this->leaves($dina, '2025-07-31');
        $this->leaves($this->budi, '2025-07-31');
        // Net 84,500,000 + 35,000,000 - 1,000,000, less 54,000,000: 64,500,000 taxed with 3,675,000
        $july = $this->payroll('2025-07');
        $this->assertSame(['-4725000'], $this->amounts($this->slip($july, $dina), 'tax'));
        // Dina's income from before is known. Budi was here from January, and nobody entered it
        $this->assertSame(['Budi'], array_column(array_filter(json_decode($this->runRow($july)['issues'], true), static fn(array $issue): bool => str_starts_with($issue['text'], 'Works here longer')), 'name'));
    }

    public function testExtraPaymentsAreTaxedTogetherWithTheMonth(): void
    {
        $this->noSchemes($this->budi);
        $early = $this->payroll('2025-06', ['kind' => 'extra', 'booked_on' => '2025-06-10']);
        $bonus = $this->componentId('BONUS');
        Tx::run(fn(Connection $db) => Runs::addExtra($db, $early, $this->budi, $bonus, '5000000', 'Half-year'));
        $this->assertSame(['0'], $this->amounts($this->slip($early), 'tax'));
        $this->book($early);
        $this->assertNull($this->employeeRow($this->budi)['paid_until']);

        $regular = $this->payroll('2025-06');
        $this->assertSame(['900000'], $this->amounts($this->slip($regular), 'tax')); // 6% of 15,000,000
        $this->book($regular);
        $late = $this->payroll('2025-06', ['kind' => 'extra']);
        Tx::run(fn(Connection $db) => Runs::addExtra($db, $late, $this->budi, $bonus, '1000000', ''));
        $this->assertSame(['220000'], $this->amounts($this->slip($late), 'tax')); // 7% of 16,000,000 less 900,000
        $this->book($late);
        $this->assertRefused('Later payrolls build on this', static fn(Connection $db) => Runs::reverse($db, $regular, '2025-06-30', 'x'));
        Tx::run(static fn(Connection $db) => Runs::reverse($db, $late, '2025-06-30', 'x'));
        Tx::run(static fn(Connection $db) => Runs::reverse($db, $regular, '2025-06-30', 'x'));
        $this->assertNull($this->employeeRow($this->budi)['paid_until']);
    }

    // -- What is refused --------------------------------------------------------------

    public function testPayrollsFollowEachOther(): void
    {
        Tx::run(static fn(Connection $db) => (int) date('Y') === 2025 ?: Period::createYear($db, (int) date('Y')));
        $this->assertRefused('up to yesterday', fn(Connection $db) => Runs::create($db, $this->runData(date('Y-m'), ['days_to' => date('Y-m-d'), 'booked_on' => date('Y-m-d')])));
        $this->assertRefused('in the month', fn(Connection $db) => Runs::create($db, $this->runData('2025-06', ['booked_on' => '2025-07-01'])));
        $this->assertRefused('from the first', fn(Connection $db) => Runs::create($db, $this->runData('2025-06', ['days_from' => '2025-06-02'])));
        $this->assertRefused('from the first', fn(Connection $db) => Runs::create($db, $this->runData('2025-06', ['days_from' => '2025-04-30'])));
        $this->assertRefused('Count days up to', fn(Connection $db) => Runs::create($db, $this->runData('2025-06', ['days_to' => '2025-07-01'])));
        $june = $this->payroll('2025-06', ['days_from' => '2025-05-26', 'days_to' => '2025-06-25']);
        $this->assertRefused('not finished yet', fn(Connection $db) => Runs::create($db, $this->runData('2025-06', ['kind' => 'extra'])));
        $this->book($june);
        $this->assertRefused('already booked', fn(Connection $db) => Runs::create($db, $this->runData('2025-06')));
        $this->assertRefused('later month', fn(Connection $db) => Runs::create($db, $this->runData('2025-05')));
        $this->book($this->payroll('2025-07'));
        $this->assertRefused('Later payrolls', static fn(Connection $db) => Runs::reverse($db, $june, '2025-06-30', 'x'));
    }

    public function testOnlyWhatWasCheckedIsBooked(): void
    {
        $run  = $this->payroll('2025-06');
        $fati = $this->employee('Fati', '8000000', ['status' => '']);
        $this->assertRefused('Press Recalculate', static fn(Connection $db) => Runs::submit($db, $run, null));
        Tx::run(static fn(Connection $db) => Runs::refresh($db, $run));
        $this->assertRefused('Fati: Enter the tax status', static fn(Connection $db) => Runs::submit($db, $run, null));
        $this->tax($fati, ['status' => 'TK/0']);
        $loan = $this->component('LOAN', 'month', ['kind' => 'deduction', 'account_id' => $this->account('1404')]);
        $this->assign($loan, '9000000', $fati);
        Tx::run(static fn(Connection $db) => Runs::refresh($db, $run));
        $this->assertRefused('deductions are higher', static fn(Connection $db) => Runs::submit($db, $run, null));
        $this->assign($loan, '100000', $fati, '2025-01-01', (new Model('erp_pay_assignments'))->where('employee_id', $fati)->get(1)['id']);
        Tx::run(static function (Connection $db) use ($run): void {
            Runs::refresh($db, $run);
            Runs::submit($db, $run, self::ALICE);
        });

        // Changed while it waits: it cannot be approved, only rejected
        $this->mark($this->budi, '2025-06-03', 'absent');
        $this->assertRefused('changed since this was submitted', fn(Connection $db) => $this->decide($db, $run, true, self::BOB));
        $this->assertRefused('Someone else has changed', static fn(Connection $db) => Runs::refresh($db, $run));
        $this->decideOn($run, false);
        $this->assertSame('draft', $this->runRow($run)['status']);
        Tx::run(static fn(Connection $db) => Runs::refresh($db, $run));
        $this->assertSame('-476190', $this->lines($this->slip($run))['Unpaid days']);
        Tx::run(static fn(Connection $db) => Runs::submit($db, $run, self::ALICE));
        Tx::run(static fn(Connection $db) => Runs::withdraw($db, $run));
        $this->assertNull((new Model('erp_approvals'))->where('document_id', $run)->where('status', 'pending')->get(1) ?: null);
        $this->book($run);
    }

    public function testSetupAndPayDataAreChecked(): void
    {
        $data = ['code' => 'X', 'name' => 'X', 'kind' => 'deduction', 'basis' => 'month', 'affects_tax' => 0, 'in_wage' => 1, 'account_id' => null];
        $this->assertRefused('Choose the account', static fn(Connection $db) => PaySetup::saveComponent($db, null, $data));
        $this->assertRefused('need a contact', fn(Connection $db) => PaySetup::saveComponent($db, null, ['account_id' => $this->account('2101')] + $data));
        $meal = $this->component('MEAL', 'month');
        $this->assign($meal, '100000');
        $this->assertRefused('in use', static fn(Connection $db) => PaySetup::saveComponent($db, $meal, ['kind' => 'earning', 'basis' => 'present'] + $data));
        $this->assertRefused('still have', static fn(Connection $db) => PaySetup::checkComponentUnused($db, $meal));

        // A new amount ends the old one; two at the same time are refused
        $this->assign($meal, '150000', null, '2025-07-01');
        $rows = (new Model('erp_pay_assignments'))->where('employee_id', $this->budi)->orderBy('starts_on', 'ASC')->get();
        $this->assertSame(['2025-06-30', null], array_column($rows, 'ends_on'));
        $this->assertRefused('already paid from', fn(Connection $db) => PayData::saveComponent($db, $this->budi, null, ['component_id' => $meal, 'amount' => '1', 'starts_on' => '2025-05-01', 'ends_on' => null]));
        $this->assertRefused('from the list', fn(Connection $db) => PayData::saveTax($db, $this->budi, 2025, ['status' => 'X/9', 'treatment' => '', 'annualise' => 0, 'prior_net' => '0', 'prior_tax' => '0']));

        $this->assertRefused('already, also in the trash', static fn(Connection $db) => PaySetup::loadPreset($db, 'indonesia', '0.24'));
        $table = PaySetup::preset('indonesia')['tax']['data'];
        $save  = static fn(array $table): callable => static fn(Connection $db) => PaySetup::saveTaxTable($db, null, '2027-01-01', '', $table);
        $this->assertRefused('ends with one row', $save(['brackets' => [['5', '5']]] + $table));
        $this->assertRefused('have to rise', $save(['brackets' => [['5', '5'], ['5', '6'], [null, '7']]] + $table));
        $this->assertRefused('which is empty', $save(['monthly' => ['A' => $table['monthly']['A']]] + $table));

        // The pension wage limit changes on 2026-03-01
        $limit = fn(string $date): string => $this->plain(array_column(PaySetup::schemesOn($this->db(), $date), 'wage_max', 'code')['JP']);
        $this->assertSame(['10547400', '11086300'], [$limit('2026-02-01'), $limit('2026-03-01')]);
        $this->assertArrayNotHasKey('JP', array_column(PaySetup::schemesOn($this->db(), '2025-02-01'), 'code', 'code'));
        $this->assertNull(PaySetup::taxTableOn($this->db(), '2023-12-01'));
    }

    // -- Helpers ----------------------------------------------------------------------

    private function employee(string $name, string $salary, array $more = []): string
    {
        $id = Tx::run(static function (Connection $db) use ($name, $salary, $more): string {
            $joined = $more['joined_on'] ?? '2025-01-01';
            $id     = Employees::save($db, null, ['name' => $name, 'user_id' => null, 'department_id' => null, 'manager_id' => null, 'job_title' => '', 'email' => '', 'phone' => '', 'work_days' => '', 'joined_on' => $joined, 'notes' => '']);
            Contracts::save($db, $id, null, ['type' => $more['type'] ?? 'permanent', 'starts_on' => $joined, 'ends_on' => null, 'note' => '', 'salary' => $salary, 'salary_per' => $more['salary_per'] ?? 'month']);
            return $id;
        });
        $this->tax($id, ['status' => $more['status'] ?? 'K/0', 'prior_net' => $more['prior_net'] ?? '0', 'prior_tax' => $more['prior_tax'] ?? '0']);

        return $id;
    }

    private function tax(string $id, array $data): void
    {
        Tx::run(static fn(Connection $db) => PayData::saveTax($db, $id, 2025, $data + ['treatment' => '', 'annualise' => 0, 'prior_net' => '0', 'prior_tax' => '0']));
    }

    private function noSchemes(string $id): void
    {
        Tx::run(static fn(Connection $db) => PayData::saveSchemes($db, $id, []));
    }

    private function leaves(string $id, string $last): void
    {
        Tx::run(static fn(Connection $db) => Employees::leave($db, $id, $last, ''));
    }

    private function component(string $code, string $basis, array $more = []): string
    {
        return Tx::run(static fn(Connection $db): string => PaySetup::saveComponent($db, null, $more + ['code' => $code, 'name' => $code, 'kind' => 'earning', 'basis' => $basis, 'affects_tax' => 1, 'in_wage' => 0, 'account_id' => null]));
    }

    private function componentId(string $code): string
    {
        return (new Model('erp_pay_components'))->where('code', $code)->get(1)['id'];
    }

    private function assign(string $component, string $amount, ?string $employee = null, string $from = '2025-01-01', ?string $id = null): void
    {
        Tx::run(fn(Connection $db) => PayData::saveComponent($db, $employee ?? $this->budi, $id, ['component_id' => $component, 'amount' => $amount, 'starts_on' => $from, 'ends_on' => null]));
    }

    private function mark(string $id, string $date, string $status): void
    {
        Tx::run(static fn(Connection $db) => Attendance::save($db, $id, $date, ['status' => $status, 'clock_in' => '', 'clock_out' => '', 'break_minutes' => 0, 'note' => '']));
    }

    /** At work on every weekday */
    private function attend(string $id, string $from, string $to): void
    {
        for ($day = new \DateTimeImmutable($from); $day <= new \DateTimeImmutable($to); $day = $day->modify('+1 day')) {
            if ((int) $day->format('N') < 6) {
                $this->mark($id, $day->format('Y-m-d'), 'present');
            }
        }
    }

    private function runData(string $period, array $more = []): array
    {
        $end = date('Y-m-t', (int) strtotime("{$period}-01"));

        return $more + ['kind' => 'regular', 'period' => $period, 'booked_on' => $end, 'days_from' => "{$period}-01", 'days_to' => $end, 'note' => ''];
    }

    private function payroll(string $period, array $more = []): string
    {
        return Tx::run(fn(Connection $db): string => Runs::create($db, $this->runData($period, $more)));
    }

    private function book(string $run): void
    {
        Tx::run(static fn(Connection $db) => Runs::submit($db, $run, self::ALICE));
        $this->decideOn($run);
    }

    private function decide(Connection $db, string $run, bool $approve, string $user): array
    {
        $approval = Model::on($db, 'erp_approvals')->where('document_id', $run)->where('status', 'pending')->get(1)['id'];

        return Approvals::decide($db, $approval, $approve, 'x', $user, static fn(string $p): bool => $p === 'erp.payroll.approve');
    }

    private function decideOn(string $run, bool $approve = true): void
    {
        Tx::run(fn(Connection $db): array => $this->decide($db, $run, $approve, self::BOB));
    }

    private function runRow(string $id): array
    {
        return (new Model('erp_pay_runs'))->where('id', $id)->get(1);
    }

    private function employeeRow(string $id): array
    {
        return (new Model('erp_employees'))->where('id', $id)->get(1);
    }

    private function slip(string $run, ?string $employee = null): array
    {
        return (new Model('erp_pay_slips'))->where('run_id', $run)->where('employee_id', $employee ?? $this->budi)->get(1) ?: [];
    }

    private function slipLines(array $slip): array
    {
        return array_column((new Model('erp_pay_slip_lines'))->where('slip_id', $slip['id'])->orderBy('position', 'ASC')->get(), 'amount');
    }

    private function lines(array $slip): array
    {
        return array_map($this->plain(...), array_column((new Model('erp_pay_slip_lines'))->where('slip_id', $slip['id'])->orderBy('position', 'ASC')->get(), 'amount', 'label'));
    }

    private function amounts(array $row, string|int ...$columns): array
    {
        return array_map(fn(string|int $column): string => $this->plain($row[$column]), $columns);
    }

    /** Signed amount by account code: credits are negative */
    private function journal(string $id): array
    {
        $sums = [];
        foreach ((new Model('erp_journal_lines'))->select('erp_journal_lines.debit, erp_journal_lines.credit, a.code')->join('erp_accounts a', 'a.id = erp_journal_lines.account_id', 'INNER')->where('erp_journal_lines.journal_id', $id)->get() as $line) {
            $sums[$line['code']] = Money::add($sums[$line['code']] ?? '0', $line['debit'], "-{$line['credit']}");
        }
        ksort($sums);

        return array_combine(array_map('strval', array_keys($sums)), array_map($this->plain(...), $sums));
    }

    private function account(string $code): string
    {
        return (new Model('erp_accounts'))->where('code', $code)->get(1)['id'];
    }

    private function plain(string $amount): string
    {
        return bcadd($amount, '0', 0);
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
