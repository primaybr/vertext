<?php

declare(strict_types=1);

namespace Tests\App\Modules\Webhooks;

use App\CMS\Hooks;
use App\CMS\Jobs;
use App\CMS\ModuleLoader;
use App\Modules\Webhooks\Module;
use Core\Model;
use Tests\App\Support\DatabaseTestCase;
use Tests\App\Support\FixtureModule;

require_once dirname(__DIR__, 2) . '/Support/FixtureModule.php';

final class WebhookDeliveryTest extends DatabaseTestCase
{
    private static mixed $server = null;
    private static string $dir;
    private static int $port;

    public static function setUpBeforeClass(): void
    {
        self::$dir = sys_get_temp_dir() . DS . 'vtx-hook-' . bin2hex(random_bytes(4));
        mkdir(self::$dir);
        // Records each request; the file "status" holds the HTTP status to answer with
        file_put_contents(self::$dir . DS . 'r.php', '<?php http_response_code((int) file_get_contents("status"));
            file_put_contents("log", json_encode([$_SERVER["HTTP_X_VERTEXT_SIGNATURE"], file_get_contents("php://input")]) . "\n", FILE_APPEND);');

        $socket     = stream_socket_server('tcp://127.0.0.1:0');
        self::$port = (int) substr(strrchr(stream_socket_get_name($socket, false), ':'), 1);
        fclose($socket);

        $null         = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
        self::$server = proc_open([PHP_BINARY, '-S', '127.0.0.1:' . self::$port, 'r.php'], [1 => ['file', $null, 'w'], 2 => ['file', $null, 'w']], $pipes, self::$dir);
        for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', self::$port); $i++) {
            usleep(100000);
        }
    }

    public static function tearDownAfterClass(): void
    {
        proc_terminate(self::$server);
        proc_close(self::$server);
        array_map('unlink', glob(self::$dir . DS . '*'));
        rmdir(self::$dir);
    }

    protected function setUp(): void
    {
        parent::setUp();
        (new Module())->install((new Model('settings'))->db);
        $this->truncate(['jobs', 'webhook_endpoints']);
        $manifest = json_decode(file_get_contents(ROOT . 'App/Modules/Webhooks/module.json'), true);
        FixtureModule::set(['webhooks' => $manifest], ['webhooks' => 'Webhooks']);
        file_put_contents(self::$dir . DS . 'log', '');
        $this->answerWith(200);
    }

    protected function tearDown(): void
    {
        ModuleLoader::refresh();
        parent::tearDown();
    }

    public function testAnEventIsSignedAndSentToItsSubscribersOnly(): void
    {
        $this->endpoint(['post.published']);
        $this->endpoint(['page.published']);
        $this->endpoint(['post.published'], enabled: false);

        Hooks::dispatch('post.published', ['title' => 'Hello']);
        $this->assertSame([], $this->requests(), 'nothing is sent while the visitor waits');
        $this->assertSame(['done' => 1, 'failed' => 0], Jobs::work(10));

        [[$signature, $body]] = $this->requests();
        $this->assertSame('sha256=' . hash_hmac('sha256', $body, 's3cret'), $signature);
        $this->assertSame(['title' => 'Hello'], json_decode($body, true)['data']);
        $this->assertSame(1, count((new Model('webhook_logs'))->get()));
    }

    public function testAFailedDeliveryIsRepeatedUnderTheSameId(): void
    {
        $this->endpoint(['post.published']);
        Hooks::dispatch('post.published');

        $this->answerWith(503);
        $this->assertSame(['done' => 0, 'failed' => 1], Jobs::work(10));
        $this->assertStringContainsString('HTTP 503', (new Model('jobs'))->get(1)['last_error']);

        $this->answerWith(204);
        (new Model('jobs'))->where('status', 'pending')->update(['run_at' => Jobs::utc()]);
        $this->assertSame(['done' => 1, 'failed' => 0], Jobs::work(10));

        $ids = array_map(static fn ($request) => json_decode($request[1], true)['delivery_id'], $this->requests());
        $this->assertCount(2, $ids);
        $this->assertSame($ids[0], $ids[1]);
    }

    public function testDeletedEndpointsAreNotRetried(): void
    {
        $id = $this->endpoint(['post.published']);
        Hooks::dispatch('post.published');
        (new Model('webhook_endpoints'))->where('id', $id)->delete();

        $this->assertSame(['done' => 1, 'failed' => 0], Jobs::work(10));
        $this->assertSame([], $this->requests());
    }

    private function endpoint(array $events, bool $enabled = true): string
    {
        return (string) (new Model('webhook_endpoints'))->save([
            'name' => 'Test', 'url' => 'http://127.0.0.1:' . self::$port . '/', 'secret' => 's3cret',
            'events' => json_encode($events), 'enabled' => $enabled,
        ]);
    }

    private function answerWith(int $status): void
    {
        file_put_contents(self::$dir . DS . 'status', (string) $status);
    }

    private function requests(): array
    {
        return array_map(static fn ($line) => json_decode($line, true), file(self::$dir . DS . 'log', FILE_IGNORE_NEW_LINES));
    }
}
