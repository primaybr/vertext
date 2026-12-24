<?php

declare(strict_types=1);

namespace Tests\App\CMS;

use App\CMS\Hooks;
use App\CMS\Jobs;
use App\CMS\ModuleLoader;
use App\CMS\Scheduler;
use App\Modules\Fixture\Work;
use Core\Model;
use Tests\App\Support\DatabaseTestCase;
use Tests\App\Support\FixtureModule;

require_once dirname(__DIR__) . '/Support/FixtureModule.php';

final class JobsTest extends DatabaseTestCase
{
    private const MANIFEST = [
        'jobs'      => ['work' => 'Work::handle', 'missing' => 'Work::nope'],
        'schedule'  => [['name' => 'tick', 'handler' => 'Work::handle', 'every_minutes' => 1]],
        'events'    => ['thing.happened' => 'Thing Happened'],
        'listeners' => ['thing.happened' => ['Work::handle'], '*' => 'Work::handle'],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->truncate(['jobs', 'scheduler_tasks']);
        FixtureModule::enable(self::MANIFEST);
    }

    protected function tearDown(): void
    {
        ModuleLoader::refresh();
        Hooks::reset();
        parent::tearDown();
    }

    public function testAJobRunsOnceWithItsPayload(): void
    {
        $id = Jobs::push('fixture.work', ['name' => "O'Brien", 'n' => 2]);

        $this->assertSame(['done' => 1, 'failed' => 0], Jobs::work(5));
        $this->assertSame(['done' => 0, 'failed' => 0], Jobs::work(5));
        $this->assertSame([['name' => "O'Brien", 'n' => 2]], Work::$calls);
        $this->assertSame('done', $this->job($id)['status']);
        $this->assertNotNull($this->job($id)['finished_at']);
    }

    public function testAFailedJobWaitsLongerEachTimeAndThenGivesUp(): void
    {
        Work::$failWith = 'boom';
        $id = Jobs::push('fixture.work', [], maxAttempts: 3);

        foreach ([60, 300] as $pause) {
            $before = time();
            $this->assertSame(['done' => 0, 'failed' => 1], Jobs::work(5));
            $job = $this->job($id);
            $this->assertSame(['pending', 'boom', null], [$job['status'], $job['last_error'], $job['finished_at']]);
            $this->assertEqualsWithDelta($before + $pause, strtotime($job['run_at'] . ' UTC'), 3);
            $this->makeDue($id);
        }

        Jobs::work(5);
        $this->assertSame(['failed', 3], [$this->job($id)['status'], (int) $this->job($id)['attempts']]);
        $this->assertSame(['done' => 0, 'failed' => 0], Jobs::work(5));

        Work::$failWith = null;
        $this->assertTrue(Jobs::retry($id));
        $this->assertFalse(Jobs::retry($id), 'only failed jobs can be retried');
        $this->assertSame(['done' => 1, 'failed' => 0], Jobs::work(5));
    }

    public function testDelayedJobsAndJobsOfDisabledModulesWait(): void
    {
        Jobs::push('fixture.work', [], delay: 60);
        Jobs::push('otherwise.work');

        $this->assertSame(['done' => 0, 'failed' => 0], Jobs::work(5));
        $this->assertSame(2, (int) (new Model('jobs'))->select('COUNT(*) AS n')->where('status', 'pending')->get(1)['n']);
    }

    public function testAHandlerThatDoesNotExistIsAFailure(): void
    {
        $id = Jobs::push('fixture.missing', [], maxAttempts: 1);
        Jobs::work(5);

        $this->assertSame('failed', $this->job($id)['status']);
        $this->assertStringContainsString('no handler', $this->job($id)['last_error']);
    }

    public function testUniqueKeyBlocksASecondOpenJobOnly(): void
    {
        $first = Jobs::push('fixture.work', [], maxAttempts: 1, uniqueKey: 'k');
        $this->assertNull(Jobs::push('fixture.work', [], uniqueKey: 'k'));

        Work::$failWith = 'boom';
        Jobs::work(5);
        $this->assertNotNull(Jobs::push('fixture.work', [], uniqueKey: 'k'));
        $this->assertFalse(Jobs::retry($first), 'the same work is queued again already');
    }

    public function testAJobQueuedInATransactionDisappearsWithIt(): void
    {
        $model = new Model('settings');
        $model->db->beginTransaction();
        $id = Jobs::push('fixture.work', on: $model->db);
        $model->db->cancelTransaction();

        $this->assertNotNull($id);
        $this->assertFalse($this->job($id));
    }

    public function testJobsOfDeadWorkersAreTakenOver(): void
    {
        $again = Jobs::push('fixture.work');
        $spent = Jobs::push('fixture.work', maxAttempts: 1);
        $fresh = Jobs::push('fixture.work');
        foreach ([[$again, -1000], [$spent, -1000], [$fresh, -10]] as [$id, $age]) {
            (new Model('jobs'))->where('id', $id)->update(['status' => 'running', 'attempts' => 1, 'reserved_at' => Jobs::utc($age)]);
        }

        $this->assertSame(['done' => 1, 'failed' => 0], Jobs::work(5));
        $this->assertSame(['done', 'failed', 'running'], [
            $this->job($again)['status'], $this->job($spent)['status'], $this->job($fresh)['status'],
        ]);
    }

    public function testAJobLockedByAnotherWorkerIsSkipped(): void
    {
        $locked = Jobs::push('fixture.work', ['n' => 1]);
        $free   = Jobs::push('fixture.work', ['n' => 2]);
        $pdo    = new \PDO('pgsql:host=' . TEST_DB_HOST . ';port=' . TEST_DB_PORT . ';dbname=' . TEST_DB_NAME, TEST_DB_USER, TEST_DB_PASS);
        $pdo->beginTransaction();
        $pdo->query("SELECT 1 FROM jobs WHERE id = '{$locked}' FOR UPDATE");

        $this->assertSame(['done' => 1, 'failed' => 0], Jobs::work(5));
        $pdo->rollBack();
        $this->assertSame(['pending', 'done'], [$this->job($locked)['status'], $this->job($free)['status']]);
    }

    public function testPruneKeepsRecentAndOpenJobs(): void
    {
        $ids = [];
        foreach ([['done', -8], ['done', -6], ['failed', -8], ['failed', -31], ['pending', -40]] as [$status, $days]) {
            $ids[] = $id = Jobs::push('fixture.work');
            (new Model('jobs'))->where('id', $id)->update(['status' => $status, 'finished_at' => Jobs::utc($days * 86400)]);
        }
        Jobs::prune();

        $this->assertSame([false, true, true, false, true], array_map(fn ($id) => (bool) $this->job($id), $ids));
    }

    public function testUninstallingAModuleForgetsItsWork(): void
    {
        Jobs::push('fixture.work');
        $kept = Jobs::push('fixture-two.work');
        Scheduler::runDueTasks();
        Jobs::forgetModule('fixture');

        $this->assertSame([$kept], array_column((new Model('jobs'))->get(), 'id'));
        $this->assertNotContains('fixture.tick', array_column((new Model('scheduler_tasks'))->get(), 'name'));
    }

    public function testScheduledTasksRunWhenDueAndReportFailures(): void
    {
        Work::$failWith = 'broken task';
        $this->assertSame(2, Scheduler::runDueTasks(), 'fixture.tick and core.prune-jobs');
        $this->assertSame(0, Scheduler::runDueTasks());

        $task = $this->task('fixture.tick');
        $this->assertSame(['failed', 'broken task'], [$task['last_status'], $task['last_error']]);

        // Cron came a second early: still the next minute's run
        (new Model('scheduler_tasks'))->withoutTimestamps()->where('name', 'fixture.tick')->update(['last_run_at' => Jobs::utc(-59)]);
        Work::$failWith = null;
        $this->assertSame(1, Scheduler::runDueTasks());
        $this->assertSame(['ok', null], [$this->task('fixture.tick')['last_status'], $this->task('fixture.tick')['last_error']]);
    }

    public function testARunningTaskIsNotStartedTwiceUnlessItsProcessDied(): void
    {
        Scheduler::runDueTasks();
        foreach ([[-120, 0], [-1000, 1]] as [$age, $expected]) {
            (new Model('scheduler_tasks'))->withoutTimestamps()->where('name', 'fixture.tick')
                ->update(['last_status' => 'running', 'last_run_at' => Jobs::utc($age)]);
            $this->assertSame($expected, Scheduler::runDueTasks());
        }
    }

    public function testCronHeartbeat(): void
    {
        $this->assertFalse(Scheduler::cronIsRunning());
        Jobs::push('fixture.work');
        $this->assertSame(['tasks' => 2, 'done' => 1, 'failed' => 0], Scheduler::run(5));
        $this->assertTrue(Scheduler::cronIsRunning());

        (new Model('scheduler_tasks'))->withoutTimestamps()->where('name', 'cron')->update(['last_run_at' => Jobs::utc(-301)]);
        $this->assertFalse(Scheduler::cronIsRunning());
    }

    public function testEventsReachEveryListenerEvenAfterAFailure(): void
    {
        $heard = [];
        Hooks::listen('thing.happened', static function (): void { throw new \TypeError('bad listener'); });
        Hooks::listen('*', static function (array $payload, string $event) use (&$heard): void { $heard[] = [$event, $payload]; });

        $log = ini_set('error_log', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null');
        Hooks::dispatch('thing.happened', ['id' => 'x']);
        ini_set('error_log', (string) $log);

        $this->assertSame([['thing.happened', ['id' => 'x']]], $heard);
        $this->assertCount(2, Work::$calls, 'named and "*" listener from module.json');
        $this->assertSame(['thing.happened' => 'Thing Happened'], Hooks::events());
    }

    public function testManifestsCanOnlyNameTheirOwnCode(): void
    {
        $this->assertIsCallable(ModuleLoader::handler('fixture', 'Work::handle'));
        foreach (['\\App\\CMS\\Jobs::prune', '..\\Blog\\PostEvents::publishDue', 'Work', 'phpinfo', ''] as $spec) {
            try {
                ModuleLoader::handler('fixture', $spec);
                $this->fail("accepted {$spec}");
            } catch (\RuntimeException $e) {
                $this->assertStringContainsString('no handler', $e->getMessage());
            }
        }
    }

    private function job(string $id): array|false
    {
        return (new Model('jobs'))->where('id', $id)->get(1);
    }

    private function task(string $name): array|false
    {
        return (new Model('scheduler_tasks'))->where('name', $name)->get(1);
    }

    private function makeDue(string $id): void
    {
        (new Model('jobs'))->where('id', $id)->update(['run_at' => Jobs::utc()]);
    }
}
