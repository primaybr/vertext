<?php

declare(strict_types=1);

namespace Tests\App\CMS;

use App\CMS\BackupManager;
use Core\Model;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use Tests\App\Support\DatabaseTestCase;

#[RequiresPhpExtension('zip')]
final class BackupManagerTest extends DatabaseTestCase
{
    private const DB = [
        'host' => TEST_DB_HOST, 'port' => TEST_DB_PORT, 'database' => TEST_DB_NAME,
        'username' => TEST_DB_USER, 'password' => TEST_DB_PASS,
    ];

    private string $archive;

    protected function setUp(): void
    {
        parent::setUp();
        (new \App\Modules\Navigation\Module())->install((new Model('settings'))->db);
        $this->truncate(['nav_menus']);
        $this->archive = sys_get_temp_dir() . DS . 'vtx-test-' . bin2hex(random_bytes(6)) . '.zip';
    }

    protected function tearDown(): void
    {
        @unlink($this->archive);
        (new Model('settings'))->clearAllCache();
        parent::tearDown();
    }

    public function testRestoreKeepsSecretsThatTheBackupLeftOut(): void
    {
        $this->setting('mail_password', 'before');
        $this->setting('other_token', 'only-in-backup');
        $this->backup();

        $this->setting('mail_password', 'current');
        (new Model('settings'))->where('key', 'other_token')->delete();
        $result = BackupManager::restore($this->archive, self::DB);

        $this->assertTrue($result['success'], $result['message']);
        $this->assertSame('current', $this->value('mail_password'));
        $this->assertSame('', $this->value('other_token'));
        $this->assertStringContainsString('other_token', $result['message']);
        $this->assertStringNotContainsString('mail_password', $result['message']);
    }

    public function testNestedMenusSurviveARoundTripInAnyRowOrder(): void
    {
        (new Model('nav_menus'))->save(['name' => 'Main', 'slug' => 'test-main']);
        $menu = (string) (new Model('nav_menus'))->where('slug', 'test-main')->get(1)['id'];
        foreach (['child', 'parent'] as $label) {
            (new Model('nav_items'))->save(['menu_id' => $menu, 'label' => $label, 'url' => '/']);
        }
        $parent = (string) (new Model('nav_items'))->where('label', 'parent')->get(1)['id'];
        (new Model('nav_items'))->where('label', 'child')->update(['parent_id' => $parent]);
        // Rewrite the parent so it is stored after its child
        (new Model('nav_items'))->where('label', 'parent')->update(['url' => '/moved']);

        $this->backup();
        (new Model('nav_items'))->where('label', 'child')->delete();
        $result = BackupManager::restore($this->archive, self::DB);

        $this->assertTrue($result['success'], $result['message']);
        (new Model('settings'))->clearAllCache();
        $this->assertSame($parent, (new Model('nav_items'))->where('label', 'child')->get(1)['parent_id']);

        $pdo = $this->pdo();
        $this->assertSame(0, (int) $pdo->query("SELECT COUNT(*) FROM pg_constraint WHERE contype = 'f' AND condeferrable")->fetchColumn(),
            'foreign keys are immediate again');
    }

    public function testEncryptionKeyIsOnlyInABackupWithSecrets(): void
    {
        $file = \App\CMS\Vault::keyFile();
        if (is_file($file)) {
            $this->markTestSkipped('This folder has a real key, which is left alone.');
        }
        file_put_contents($file, 'test key');
        try {
            foreach ([false, true] as $withSecrets) {
                $this->assertTrue(BackupManager::backup(self::DB, $withSecrets, $this->archive)['success']);
                $zip = new \ZipArchive();
                $zip->open($this->archive);
                $this->assertSame($withSecrets ? 'test key' : false, $zip->getFromName('storage/encryption.key'));
                $zip->close();
            }
        } finally {
            unlink($file);
        }
    }

    public function testRestoreChangesNothingWhenATableIsMissing(): void
    {
        $pdo = $this->pdo();
        $pdo->exec('CREATE TABLE IF NOT EXISTS extra_module_rows (id INT)');
        $pdo->exec('INSERT INTO extra_module_rows VALUES (1)');
        $this->setting('backup_probe', 'old');
        $this->backup();
        $pdo->exec('DROP TABLE extra_module_rows');
        $this->setting('backup_probe', 'new');

        $result = BackupManager::restore($this->archive, self::DB);

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('extra_module_rows', $result['message']);
        $this->assertSame('new', $this->value('backup_probe'));
    }

    public function testFailedWriteIsReported(): void
    {
        $result = BackupManager::backup(self::DB, false, sys_get_temp_dir() . DS . 'vtx-no-such-dir' . DS . 'b.zip');

        $this->assertFalse($result['success']);
    }

    private function backup(): void
    {
        $result = BackupManager::backup(self::DB, false, $this->archive);
        $this->assertTrue($result['success'], $result['message'] ?? '');
    }

    private function setting(string $key, string $value): void
    {
        $this->pdo()->prepare('INSERT INTO settings (key, value) VALUES (?, ?) ON CONFLICT (key) DO UPDATE SET value = EXCLUDED.value')
            ->execute([$key, $value]);
    }

    private function value(string $key): ?string
    {
        $stmt = $this->pdo()->prepare('SELECT value FROM settings WHERE key = ?');
        $stmt->execute([$key]);

        return $stmt->fetchColumn() ?: '';
    }

    private function pdo(): \PDO
    {
        return new \PDO(
            'pgsql:host=' . TEST_DB_HOST . ';port=' . TEST_DB_PORT . ';dbname=' . TEST_DB_NAME,
            TEST_DB_USER,
            TEST_DB_PASS,
            [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]
        );
    }
}
