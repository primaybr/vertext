<?php

declare(strict_types=1);

namespace Tests\App\Modules\Events;

use App\Modules\Events\Registrations;
use Core\Model;
use Tests\App\Support\DatabaseTestCase;

final class RegistrationsTest extends DatabaseTestCase
{
    private const SITE = 'https://site.test';

    protected function setUp(): void
    {
        parent::setUp();
        (new \App\Modules\Events\Module())->install((new Model('settings'))->db);
        $this->truncate(['events', 'jobs']);
    }

    public function testTheLastSpotIsGivenOutOnce(): void
    {
        $event = $this->event(1);
        $this->assertSame('confirmed', $this->register($event, 'a')['status']);
        $this->assertSame('waitlist', $this->register($event, 'b')['status']);
        $this->assertSame(['status' => 'waitlist', 'already' => true], $this->register($event, 'b'));

        $this->assertSame(1, (int) (new Model('events'))->where('id', $event)->get(1)['rsvp_count']);
        $this->assertSame(['confirmed', 'waitlist'], $this->emails());
    }

    public function testPeopleRegisteringAtTheSameMomentCannotOverbook(): void
    {
        $event = $this->event(1);

        // Hold the event until all three processes are waiting for it
        $connect = static fn(): \PDO => new \PDO('pgsql:host=' . TEST_DB_HOST . ';port=' . TEST_DB_PORT . ';dbname=' . TEST_DB_NAME, TEST_DB_USER, TEST_DB_PASS);
        [$holder, $monitor] = [$connect(), $connect()];
        $holder->beginTransaction();
        $holder->query('SELECT 1 FROM events FOR UPDATE');

        $children = [];
        foreach (['a', 'b', 'c'] as $name) {
            $code = 'require $argv[1]; App\Modules\Events\Registrations::register($argv[2],'
                . ' ["name" => $argv[3], "email" => $argv[3] . "@example.test", "ticket" => null, "site_user_id" => null], "");';
            $children[] = proc_open(
                [PHP_BINARY, '-r', $code, '--', dirname(__DIR__, 3) . '/bootstrap.php', $event, $name],
                [1 => ['pipe', 'w'], 2 => ['redirect', 1]],
                $pipes[],
                dirname(__DIR__, 4)
            );
        }
        for ($i = 0, $waiting = 0; $i < 100 && $waiting < 3; $i++) {
            usleep(100_000);
            $waiting = (int) $monitor->query("SELECT COUNT(*) FROM pg_stat_activity WHERE datname = current_database() AND wait_event_type = 'Lock'")->fetchColumn();
        }
        $holder->rollBack();

        foreach ($children as $i => $child) {
            $output = stream_get_contents($pipes[$i][1]);
            $this->assertSame(0, proc_close($child), $output);
        }
        $this->assertSame(3, $waiting, 'every registration waited for the event');
        $this->assertSame(1, $this->attendees($event, 'confirmed'));
        $this->assertSame(2, $this->attendees($event, 'waitlist'));
    }

    public function testCancellingPromotesTheFirstInLineAndTellsThem(): void
    {
        $event = $this->event(1);
        foreach (['a', 'b', 'c'] as $name) {
            $this->register($event, $name);
        }
        (new Model('event_rsvps'))->where('email', 'b@example.test')->update(['registered_at' => '2020-01-01 00:00:00']);
        $this->truncate(['jobs']);

        $result = Registrations::setStatus($event, $this->rsvp('a'), 'cancelled', self::SITE);

        $this->assertSame(['changed' => true, 'promoted' => ['b']], $result);
        $this->assertSame(['promoted'], $this->emails());
        $job = json_decode((new Model('jobs'))->get(1)['payload'], true);
        $this->assertSame($this->rsvp('b'), $job['rsvp_id']);
        $this->assertSame(self::SITE, $job['site_url']);

        // A repeated click must not hand out another spot
        $this->assertFalse(Registrations::setStatus($event, $this->rsvp('a'), 'cancelled', self::SITE)['changed']);
        $this->assertSame(1, $this->attendees($event, 'waitlist'));
    }

    public function testAFullEventRefusesAnotherConfirmation(): void
    {
        $event = $this->event(1);
        $this->register($event, 'a');
        $this->register($event, 'b');

        $this->expectException(\DomainException::class);
        Registrations::setStatus($event, $this->rsvp('b'), 'confirmed', self::SITE);
    }

    public function testRaisingTheLimitFillsTheNewSpots(): void
    {
        $event = $this->event(1);
        foreach (['a', 'b', 'c'] as $name) {
            $this->register($event, $name);
        }
        (new Model('events'))->where('id', $event)->update(['max_attendees' => 2]);

        $this->assertSame(['b'], Registrations::promoteWaiting($event, self::SITE));
        $this->assertSame(2, $this->attendees($event, 'confirmed'));
    }

    public function testSomeoneWhoCancelledCanRegisterAgain(): void
    {
        $event = $this->event(5);
        $this->register($event, 'a');
        Registrations::setStatus($event, $this->rsvp('a'), 'cancelled', self::SITE);

        $this->assertSame(['status' => 'confirmed', 'already' => false], $this->register($event, 'a'));
        $this->assertSame(1, (new Model('event_rsvps'))->totalRows());
    }

    private function event(int $max): string
    {
        return (string) (new Model('events'))->save([
            'title' => 'Meetup', 'slug' => 'meetup', 'start_at' => date('Y-m-d H:i:s', time() + 86400), 'status' => 'published', 'max_attendees' => $max,
        ]);
    }

    private function register(string $event, string $name): ?array
    {
        return Registrations::register(
            $event, ['name' => $name, 'email' => "{$name}@example.test", 'ticket' => null, 'site_user_id' => null], self::SITE
        );
    }

    private function rsvp(string $name): string
    {
        return (string) (new Model('event_rsvps'))->where('name', $name)->get(1)['id'];
    }

    private function attendees(string $event, string $status): int
    {
        return (int) (new Model('event_rsvps'))->where('event_id', $event)->where('status', $status)->totalRows();
    }

    /** @return list<string> What the queued emails are about */
    private function emails(): array
    {
        $jobs = (new Model('jobs'))->where('type', 'events.notify')->get() ?: [];
        $about = array_map(static fn(array $job): string => json_decode($job['payload'], true)['about'], $jobs);
        sort($about);

        return $about;
    }
}
