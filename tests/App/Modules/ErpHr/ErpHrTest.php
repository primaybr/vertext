<?php

declare(strict_types=1);

namespace Tests\App\Modules\ErpHr;

use App\Models\SettingModel;
use App\Modules\ErpCore\Approvals;
use App\Modules\ErpCore\Company;
use App\Modules\ErpCore\Module as CoreModule;
use App\Modules\ErpCore\Setup;
use App\Modules\ErpCore\Tx;
use App\Modules\ErpHr\Attendance;
use App\Modules\ErpHr\Contracts;
use App\Modules\ErpHr\Employees;
use App\Modules\ErpHr\Leaves;
use App\Modules\ErpHr\Module;
use App\Modules\ErpHr\WorkDays;
use Core\Database\Connection;
use Core\Model;
use Tests\App\Support\DatabaseTestCase;
use Tests\App\Support\FixtureModule;

/** June 2025 starts on a Sunday, so 2025-06-02 is a Monday. */
final class ErpHrTest extends DatabaseTestCase
{
    private const ALICE = '11111111-1111-4111-8111-111111111111';
    private const BOB   = '22222222-2222-4222-8222-222222222222';

    private string $budi;
    /** @var array<string, string> Id by code */
    private array $types;

    protected function setUp(): void
    {
        parent::setUp();
        putenv('ENCRYPTION_KEY=' . str_repeat('k', 32));
        $db = $this->db();
        foreach ([[new CoreModule(), 'install'], [new Module(), 'install'], [new Module(), 'uninstall'], [new CoreModule(), 'uninstall'], [new CoreModule(), 'install'], [new Module(), 'install']] as [$module, $step]) {
            $module->$step($db);
        }
        (new SettingModel())->clearAllCache();
        Company::forget();
        Tx::run(static fn(Connection $db) => Setup::run($db, 'indonesia', ['legal_name' => 'PT Maju', 'fiscal_start_month' => 1], 2025));
        FixtureModule::set(['erp-hr' => json_decode((string) file_get_contents(ROOT . 'App/Modules/ErpHr/module.json'), true)], ['erp-hr' => 'ErpHr']);
        $this->budi  = $this->employee('Budi');
        $this->types = array_column((new Model('erp_leave_types'))->get(), 'id', 'code');
    }

    protected function tearDown(): void
    {
        putenv('ENCRYPTION_KEY');
        (new Module())->uninstall($this->db());
        Company::forget();
        parent::tearDown();
    }

    // -- Employees -----------------------------------------------------------------

    public function testEmployeesAndWhomTheyReportTo(): void
    {
        $ani = $this->employee('Ani', ['manager_id' => $this->budi]);
        $citra = $this->employee('Citra', ['manager_id' => $ani]);
        $this->assertSame(['E0001', 'E0002', 'E0003'], [$this->row($this->budi)['number'], $this->row($ani)['number'], $this->row($citra)['number']]);
        $this->assertRefused('own manager', fn(Connection $db) => Employees::save($db, $this->budi, ['manager_id' => $citra] + $this->data('Budi')));
        $this->assertRefused('own manager', fn(Connection $db) => Employees::save($db, $this->budi, ['manager_id' => $this->budi] + $this->data('Budi')));
        $this->assertRefused('name is required', fn(Connection $db) => Employees::save($db, null, $this->data('')));
        $this->assertRefused('not a valid date', fn(Connection $db) => Employees::save($db, null, ['joined_on' => '2025-02-30'] + $this->data('X')));
        $this->assertRefused('account no longer', fn(Connection $db) => Employees::save($db, null, ['user_id' => self::ALICE] + $this->data('X')));

        $user = (string) (new Model('users'))->save(['name' => 'Budi', 'email' => 'hr-' . bin2hex(random_bytes(4)) . '@example.test', 'password' => 'x', 'status' => 'active']);
        Tx::run(fn(Connection $db) => Employees::save($db, $this->budi, ['user_id' => $user] + $this->data('Budi')));
        $this->assertSame('Budi', Employees::ofUser($user)['name']);
        $this->assertRefused('already belongs to "Budi"', fn(Connection $db) => Employees::save($db, $ani, ['user_id' => $user] + $this->data('Ani')));
        $this->assertSame(['Ani'], array_column(Employees::query('', 'ANI')->get(), 'name'));

        Tx::run(static fn(Connection $db) => Employees::delete($db, $citra, null));
        $this->contract(['starts_on' => '2025-01-01']);
        $this->assertRefused('have to be kept', fn(Connection $db) => Employees::delete($db, $this->budi, null));
        $this->assertStringContainsString('cannot be uninstalled', (string) (new Module())->canUninstall($this->db()));
        (new Model('users'))->where('id', $user)->delete();
        $this->assertNull($this->row($this->budi)['user_id']);
    }

    public function testPrivateDataIsEncrypted(): void
    {
        $data = ['birth_date' => '1990-05-17', 'address' => 'Jl. Merdeka 1', 'emergency_contact' => '', 'national_id' => '3174010101900001', 'tax_number' => '', 'bank_name' => 'BCA', 'bank_holder' => 'Budi', 'bank_account' => '12-34'];
        $save = fn(array $change = []) => Tx::run(fn(Connection $db) => Employees::savePrivate($db, $this->budi, $change + $data));
        $save();
        $row = $this->row($this->budi);
        $this->assertStringStartsWith('v1:', $row['national_id']);
        $this->assertStringNotContainsString('12-34', json_encode($row));
        $this->assertSame('', $row['tax_number']);
        $this->assertEquals($data, Employees::openPrivate($row));
        $this->assertRefused('16 digits', fn(Connection $db) => Employees::savePrivate($db, $this->budi, ['national_id' => '123'] + $data));
        $this->assertRefused('in the past', fn(Connection $db) => Employees::savePrivate($db, $this->budi, ['birth_date' => '2999-01-01'] + $data));

        // A site without the key shows nothing, and saving its empty field destroys nothing
        putenv('ENCRYPTION_KEY=' . str_repeat('x', 32));
        $this->assertNull(Employees::openPrivate($row)['national_id']);
        $save(['national_id' => '', 'bank_account' => '99']);
        putenv('ENCRYPTION_KEY=' . str_repeat('k', 32));
        $this->assertSame('3174010101900001', Employees::openPrivate($this->row($this->budi))['national_id']);
        $save(['national_id' => '']);
        $this->assertSame('', $this->row($this->budi)['national_id']);
    }

    public function testContractsFollowEachOther(): void
    {
        $this->assertFalse($this->contract(['type' => 'probation', 'starts_on' => '2025-01-01', 'ends_on' => '2025-03-31', 'salary' => '5000000', 'salary_per' => 'month']));
        $this->assertFalse($this->contract(['starts_on' => '2025-04-01', 'salary' => '6000000', 'salary_per' => 'month']));
        $this->assertTrue($this->contract(['starts_on' => '2025-07-01']));
        $rows = (new Model('erp_contracts'))->orderBy('starts_on', 'ASC')->get();
        $this->assertSame(['2025-03-31', '2025-06-30', null], array_column($rows, 'ends_on'));
        $this->assertSame(['5000000.0000', '6000000.0000', null], array_column($rows, 'salary'));

        foreach (['overlaps' => ['starts_on' => '2025-03-01', 'ends_on' => '2025-04-01'], 'needs an end' => ['type' => 'fixed', 'starts_on' => '2026-01-01'], 'before it starts' => ['starts_on' => '2026-01-02', 'ends_on' => '2026-01-01'],
            'started on 2025-01-01' => ['starts_on' => '2024-12-31'], 'type of contract' => ['type' => 'x', 'starts_on' => '2026-01-01'], 'negative' => ['starts_on' => '2026-01-01', 'salary' => '-1']] as $message => $data) {
            $this->assertRefused($message, fn(Connection $db) => Contracts::save($db, $this->budi, null, $data + ['type' => 'permanent', 'ends_on' => null, 'note' => '']));
        }
        $this->assertSame(3, (int) (new Model('erp_contracts'))->totalRows(), 'a refused contract ends nothing');
        $this->assertRefused('overlaps', fn(Connection $db) => Contracts::save($db, $this->budi, $rows[0]['id'], ['type' => 'permanent', 'starts_on' => '2025-01-01', 'ends_on' => null, 'note' => '']));
        Tx::run(fn(Connection $db) => Contracts::save($db, $this->budi, $rows[0]['id'], ['type' => 'probation', 'starts_on' => '2025-01-01', 'ends_on' => '2025-02-28', 'note' => 'x']));
        $this->assertSame('5000000.0000', (new Model('erp_contracts'))->where('id', $rows[0]['id'])->get(1)['salary'], 'left alone when not given');
    }

    public function testLeavingTheCompany(): void
    {
        $this->contract(['starts_on' => '2025-01-01']);
        $this->attend('2025-06-10', ['status' => 'present']);
        $leave = $this->ask('ANNUAL', '2025-06-16', '2025-06-17');
        $go    = fn(string $day) => Tx::run(fn(Connection $db) => Employees::leave($db, $this->budi, $day, 'New job'));
        $this->assertRefused('before the first', fn(Connection $db) => Employees::leave($db, $this->budi, '2024-12-31', ''));
        $this->assertRefused('attendance after', fn(Connection $db) => Employees::leave($db, $this->budi, '2025-06-09', ''));
        $this->assertRefused('leave after', fn(Connection $db) => Employees::leave($db, $this->budi, '2025-06-13', ''));
        Tx::run(static fn(Connection $db) => Leaves::cancel($db, $leave));
        $go('2025-06-13');
        $this->assertSame('2025-06-13', (new Model('erp_contracts'))->get(1)['ends_on']);
        $this->assertSame([[], ['Budi']], [array_column(Employees::query()->get() ?: [], 'name'), array_column(Employees::query('left')->get(), 'name')]);
        $this->assertRefused('left on', fn(Connection $db) => Attendance::save($db, $this->budi, '2025-06-16', $this->times('08:00', '17:00')));
        $this->assertRefused('left on', fn(Connection $db) => Leaves::request($db, $this->budi, $this->leave('SICK', '2025-06-16'), null));
        Tx::run(fn(Connection $db) => Employees::stay($db, $this->budi));
        $this->attend('2025-06-16', ['status' => 'present']);
        $this->assertRefused('first day cannot be later', fn(Connection $db) => Employees::save($db, $this->budi, ['joined_on' => '2025-02-01'] + $this->data('Budi')));
    }

    // -- Attendance ----------------------------------------------------------------

    public function testHoursOfADay(): void
    {
        $minutes = function (string $in, string $out, int $break = 0): ?int {
            $this->attend('2025-06-02', $this->times($in, $out, $break));
            return ($m = (new Model('erp_attendance'))->get(1)['minutes']) === null ? null : (int) $m;
        };
        $this->assertSame(480, $minutes('08:00', '17:00', 60));
        $this->assertSame(480, $minutes('22:00', '06:00'), 'over midnight');
        $this->assertNull($minutes('08:00', ''));
        $this->assertNull($minutes('', ''));
        $this->assertSame(1, (int) (new Model('erp_attendance'))->totalRows(), 'one record per day');
        $this->assertSame(['7:05', '0:00', ''], [Attendance::hours(425), Attendance::hours(0), Attendance::hours(null)]);

        foreach (['when the work started' => $this->times('', '17:00'), 'as long as the work' => $this->times('08:00', '09:00', 60), 'not a time' => $this->times('25:00', ''), 'cannot be negative' => $this->times('08:00', '17:00', -5), 'present or absent' => ['status' => 'x'] + $this->times('', '')] as $message => $data) {
            $this->assertRefused($message, fn(Connection $db) => Attendance::save($db, $this->budi, '2025-06-02', $data));
        }
        $this->assertRefused('not come yet', fn(Connection $db) => Attendance::save($db, $this->budi, date('Y-m-d', strtotime('+1 day')), $this->times('', '')));
        $this->assertRefused('started on', fn(Connection $db) => Attendance::save($db, $this->budi, '2024-06-03', $this->times('', '')));
    }

    public function testClockingInAndOut(): void
    {
        $clock = fn(): string => Tx::run(fn(Connection $db): string => Attendance::clock($db, $this->budi));
        $this->assertSame('in', $clock());
        $this->assertRefused('only just', fn(Connection $db) => Attendance::clock($db, $this->budi));
        $started = date('Y-m-d H:i:s', strtotime(date('Y-m-d H:i:00')) - 600);
        (new Model('erp_attendance'))->where('employee_id', $this->budi)->update(['clock_in' => $started]);
        $this->assertSame('out', $clock());
        $this->assertSame(10, (int) (new Model('erp_attendance'))->get(1)['minutes']);
        $this->assertRefused('already recorded', fn(Connection $db) => Attendance::clock($db, $this->budi));
        // Forgotten yesterday: that shift stays open, and a new day begins
        (new Model('erp_attendance'))->where('employee_id', $this->budi)->update(['work_date' => date('Y-m-d', strtotime('-1 day')), 'clock_in' => date('Y-m-d H:i:s', time() - 20 * 3600), 'clock_out' => null, 'minutes' => null]);
        $this->assertSame('in', $clock());
    }

    public function testFillingInADay(): void
    {
        $sales = (string) (new Model('erp_departments'))->save(['code' => 'S', 'name' => 'Sales']);
        $ani   = $this->employee('Ani', ['department_id' => $sales]);
        $this->employee('Sunday worker', ['work_days' => '67']);
        $this->employee('Later', ['joined_on' => '2025-07-01']);
        $this->grant($this->ask('SICK', '2025-06-03', '2025-06-03', $ani));
        $fill = fn(string $date, string $department = ''): int => Tx::run(fn(Connection $db): int => Attendance::fill($db, $date, $department, $this->times('08:00', '16:00')));
        $this->assertSame(1, $fill('2025-06-02', $sales));
        $this->assertSame(1, $fill('2025-06-02'));
        $this->assertSame(0, $fill('2025-06-02'));
        $this->assertSame(1, $fill('2025-06-03'), 'not for people on leave');
        $this->assertSame(1, $fill('2025-06-01'), 'only the Sunday worker');
        (new Model('erp_holidays'))->save(['holiday_on' => '2025-06-06', 'name' => 'Eid']);
        $this->assertSame(0, $fill('2025-06-06'));
    }

    public function testMonthAddsUp(): void
    {
        (new Model('erp_holidays'))->save(['holiday_on' => '2025-06-06', 'name' => 'Eid']);
        foreach (['2025-06-02', '2025-06-03', '2025-06-07'] as $date) { // the last is a Saturday
            $this->attend($date, $this->times('08:00', '16:00'));
        }
        $this->attend('2025-06-04', ['status' => 'absent'] + $this->times('', ''));
        $this->attend('2025-06-05', $this->times('08:00', '12:00'));
        $this->grant($this->ask('ANNUAL', '2025-06-05', '2025-06-05', null, true));
        $this->grant($this->ask('ANNUAL', '2025-06-07', '2025-06-10'));
        $this->grant($this->ask('UNPAID', '2025-06-11', '2025-06-11'));
        $sum = Tx::run(static fn(Connection $db): array => Attendance::summary($db, '2025-06-01', '2025-06-15'))[0];
        $this->assertSame(['work_days' => 9, 'present' => 3.5, 'absent' => 1.0, 'paid_leave' => 2.5, 'unpaid_leave' => 1.0, 'missing' => 2.0, 'minutes' => 1680], array_slice($sum, 3));
        $half = Tx::run(static fn(Connection $db): array => Attendance::summary($db, '2024-12-01', '2025-01-03'))[0];
        $this->assertSame(3, $half['work_days'], 'counted from the first day');
    }

    // -- Leave ---------------------------------------------------------------------

    public function testLeaveIsApprovedAndCounted(): void
    {
        (new Model('erp_holidays'))->save(['holiday_on' => '2025-06-06', 'name' => 'Eid']);
        $leave = $this->ask('ANNUAL', '2025-06-05', '2025-06-10');
        $this->assertSame(['3.0', 'pending'], [$this->leaveRow($leave)['days'], $this->leaveRow($leave)['status']]);
        $approval = (new Model('erp_approvals'))->get(1);
        $this->assertSame('Annual leave: Budi, 2025-06-05 to 2025-06-10, 3 days', $approval['title']);
        $this->assertSame(['12.0', '0', '3.0', '9.0'], $this->quota('ANNUAL'));
        $this->assertRefused('Someone other', fn(Connection $db) => $this->decide($db, $approval['id'], true, self::ALICE));
        $this->grant($leave);
        $this->assertSame(['12.0', '3.0', '0', '9.0'], $this->quota('ANNUAL'));
        $this->assertRefused('on leave that day', fn(Connection $db) => Attendance::save($db, $this->budi, '2025-06-05', $this->times('', '')));

        $second = $this->ask('ANNUAL', '2025-07-01', '2025-07-02');
        Tx::run(fn(Connection $db) => $this->decide($db, $this->openApproval($second), false, self::BOB));
        $this->assertSame('rejected', $this->leaveRow($second)['status']);
        Tx::run(static fn(Connection $db) => Leaves::cancel($db, $leave));
        $this->assertSame(['12.0', '0', '0', '12.0'], $this->quota('ANNUAL'));
        $this->assertRefused('already cancelled', static fn(Connection $db) => Leaves::cancel($db, $leave));

        (new Model('erp_leave_types'))->where('id', $this->types['SICK'])->update(['needs_approval' => 0]);
        $this->assertSame('approved', $this->leaveRow($this->ask('SICK', '2025-08-01', '2025-08-01'))['status']);
    }

    public function testLeaveThatIsRefused(): void
    {
        $this->attend('2025-06-02', $this->times('08:00', ''));
        $this->ask('ANNUAL', '2025-06-03', '2025-06-04');
        foreach ([
            'already leave' => $this->leave('SICK', '2025-06-04', '2025-06-05'), 'no working day' => $this->leave('SICK', '2025-06-07', '2025-06-08'), 'before it starts' => $this->leave('SICK', '2025-06-10', '2025-06-09'),
            'present on 2025-06-02' => $this->leave('SICK', '2025-06-01', '2025-06-02'), 'same date' => $this->leave('SICK', '2025-06-09', '2025-06-10', true), 'each year on their own' => $this->leave('ANNUAL', '2025-12-30', '2026-01-02'),
            'Only 10 days' => $this->leave('ANNUAL', '2025-07-01', '2025-07-31'), 'one year at a time' => $this->leave('SICK', '2025-07-01', '2027-07-31'), 'started on' => $this->leave('SICK', '2024-12-31'),
        ] as $message => $data) {
            $this->assertRefused($message, fn(Connection $db) => Leaves::request($db, $this->budi, $data, null));
        }
        // Present since the request was made
        $leave = $this->ask('SICK', '2025-06-09', '2025-06-09');
        $this->attend('2025-06-09', $this->times('', ''));
        $this->assertRefused('present on', fn(Connection $db) => $this->decide($db, $this->openApproval($leave), true, self::BOB));
    }

    public function testQuotaCanBeAdjusted(): void
    {
        $adjust = fn(string $days, string $reason = 'Carried over', int $year = 2025) => fn(Connection $db) => Leaves::adjust($db, $this->budi, $this->types['ANNUAL'], $year, $days, $reason);
        Tx::run($adjust('2,5'));
        $this->assertSame('14.5', $this->quota('ANNUAL')[0]);
        $this->ask('ANNUAL', '2025-07-01', '2025-07-18'); // 14 days
        $this->assertRefused('already taken', $adjust('-1'));
        Tx::run($adjust('-0.5'));
        $this->assertSame('0.0', $this->quota('ANNUAL')[3]);
        foreach (['0', '1.3', 'x', '1000'] as $days) {
            $this->assertRefused('whole or half', $adjust($days));
        }
        $this->assertRefused('Say why', $adjust('1', ''));
        $this->assertRefused('with a quota', fn(Connection $db) => Leaves::adjust($db, $this->budi, $this->types['SICK'], 2025, '1', 'x'));
    }

    public function testEmployeesCancelOnlyTheirOwnFutureLeave(): void
    {
        $ani    = $this->employee('Ani');
        $monday = date('Y-m-d', strtotime('monday +2 weeks'));
        $this->grant($future = $this->ask('SICK', $monday, $monday));
        $this->grant($past = $this->ask('SICK', '2025-06-02', '2025-06-02'));
        $this->assertRefused('no longer exists', static fn(Connection $db) => Leaves::cancel($db, $future, $ani));
        $this->assertRefused('already started', fn(Connection $db) => Leaves::cancel($db, $past, $this->budi));
        Tx::run(fn(Connection $db) => Leaves::cancel($db, $future, $this->budi));
        $pending = $this->ask('SICK', $monday, $monday);
        Tx::run(fn(Connection $db) => Leaves::cancel($db, $pending, $this->budi));
        $this->assertFalse((bool) (new Model('erp_approvals'))->where('status', 'pending')->get(1));
    }

    public function testParallelRequestsCannotOverdrawTheQuota(): void
    {
        $code = 'require $argv[1]; use App\Modules\ErpCore\Tx; use App\Modules\ErpHr\Leaves;
            for ($day = 1; $day < 29; $day++) try {
                Tx::run(fn($db) => Leaves::request($db, $argv[2], ["type_id" => $argv[3], "starts_on" => $d = sprintf("2025-%02d-%02d", $argv[4], $day), "ends_on" => $d, "is_half" => false, "reason" => ""], null)); echo "x";
            } catch (\DomainException) {}';
        $running = $pipes = [];
        foreach ([3, 4, 5] as $i => $month) {
            $running[$i] = proc_open([PHP_BINARY, '-r', $code, ROOT . 'tests/bootstrap.php', $this->budi, $this->types['ANNUAL'], (string) $month], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes[$i], ROOT);
        }
        $output = implode('', array_map(static fn(array $p): string => stream_get_contents($p[1]) . stream_get_contents($p[2]), $pipes));
        array_map(proc_close(...), $running);
        $this->assertSame(str_repeat('x', 12), $output);
        $this->assertSame('0.0', $this->quota('ANNUAL')[3]);
    }

    public function testWorkingDays(): void
    {
        $this->assertSame('135', WorkDays::parse(['5', '1', '3', '3', 'x', '9', ['1']]));
        $this->assertSame('Mon, Sat', WorkDays::describe('16'));
        $this->assertSame(['2025-06-07', '2025-06-08'], WorkDays::between('2025-06-02', '2025-06-08', '67', []));
        (new SettingModel())->setValue(WorkDays::SETTING, '6');
        $this->assertSame(['2025-06-07'], WorkDays::between('2025-06-02', '2025-06-08', '', []));
    }

    // -- Helpers -------------------------------------------------------------------

    private function data(string $name): array
    {
        return ['name' => $name, 'joined_on' => '2025-01-01', 'job_title' => '', 'department_id' => null, 'email' => '', 'phone' => '', 'manager_id' => null, 'user_id' => null, 'work_days' => '', 'notes' => ''];
    }

    private function employee(string $name, array $data = []): string
    {
        return Tx::run(fn(Connection $db): string => Employees::save($db, null, $data + $this->data($name)));
    }

    private function contract(array $data): bool
    {
        return Tx::run(fn(Connection $db): bool => Contracts::save($db, $this->budi, null, $data + ['type' => 'permanent', 'ends_on' => null, 'note' => '']));
    }

    private function times(string $in, string $out, int $break = 0): array
    {
        return ['status' => 'present', 'clock_in' => $in, 'clock_out' => $out, 'break_minutes' => $break, 'note' => ''];
    }

    private function attend(string $date, array $data): void
    {
        Tx::run(fn(Connection $db) => Attendance::save($db, $this->budi, $date, $data + $this->times('', '')));
    }

    private function leave(string $type, string $from, ?string $to = null, bool $half = false): array
    {
        return ['type_id' => $this->types[$type], 'starts_on' => $from, 'ends_on' => $to ?? $from, 'is_half' => $half, 'reason' => ''];
    }

    private function ask(string $type, string $from, string $to, ?string $employee = null, bool $half = false): string
    {
        return Tx::run(fn(Connection $db): array => Leaves::request($db, $employee ?? $this->budi, $this->leave($type, $from, $to, $half), self::ALICE))['id'];
    }

    private function openApproval(string $leave): string
    {
        return (new Model('erp_approvals'))->where('document_id', $leave)->where('status', 'pending')->get(1)['id'];
    }

    private function decide(Connection $db, string $approval, bool $approve, string $user): array
    {
        return Approvals::decide($db, $approval, $approve, 'x', $user, static fn(string $p): bool => $p === 'erp.hr.leave_approve');
    }

    private function grant(string $leave): void
    {
        Tx::run(fn(Connection $db) => $this->decide($db, $this->openApproval($leave), true, self::BOB));
    }

    /** Quota, taken, asked for, left */
    private function quota(string $type): array
    {
        return array_values(array_slice(Leaves::quotas($this->db(), $this->budi, 2025)[$this->types[$type]], 1));
    }

    private function row(string $id): array
    {
        return (new Model('erp_employees'))->where('id', $id)->get(1);
    }

    private function leaveRow(string $id): array
    {
        return (new Model('erp_leaves'))->where('id', $id)->get(1);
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
