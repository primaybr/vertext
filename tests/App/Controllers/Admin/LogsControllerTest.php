<?php

declare(strict_types=1);

namespace Tests\App\Controllers\Admin;

use App\Controllers\Admin\LogsController;
use Core\Folder\Path;
use PHPUnit\Framework\TestCase;

final class LogsControllerTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = Path::LOGS . 'phpunit-logs';
        @mkdir($this->dir, 0755, true);
        file_put_contents($this->dir . DS . 'sample.log', "[2026-01-02 03:04:05] (index.php) Warning (2): boom\nplain line\n");
    }

    protected function tearDown(): void
    {
        @unlink($this->dir . DS . 'sample.log');
        @rmdir($this->dir);
    }

    public function testLogsInSubfoldersAreListedByRelativeName(): void
    {
        $this->assertContains('phpunit-logs/sample.log', array_column($this->call('listLogFiles'), 'name'));
    }

    public function testNamesOutsideTheLogFolderNeverResolve(): void
    {
        $files = $this->call('listLogFiles');

        $this->assertSame($files[0], $this->call('resolveSelectedFile', '../composer.json', $files));
    }

    public function testEntriesAreNewestFirstWithSeverity(): void
    {
        [$entries, $total] = $this->call('readEntries', $this->dir . DS . 'sample.log', '', 1);

        $this->assertSame(2, $total);
        $this->assertSame('plain line', $entries[0]['message']);
        $this->assertSame('warning', $entries[1]['severity']);
        $this->assertSame('2026-01-02 03:04:05', $entries[1]['timestamp']);
    }

    private function call(string $method, mixed ...$args): mixed
    {
        // The constructor redirects (exits) without a logged-in admin
        $controller = (new \ReflectionClass(LogsController::class))->newInstanceWithoutConstructor();

        return (new \ReflectionMethod($controller, $method))->invoke($controller, ...$args);
    }
}
