<?php

declare(strict_types=1);

namespace Tests\App\Migrations;

use Core\Model;
use Tests\App\Support\DatabaseTestCase;

/** Migrations 004-007 against a database that still has the older shape. */
final class UpgradeMigrationsTest extends DatabaseTestCase
{
    private \PDO $pdo;

    protected function setUp(): void
    {
        parent::setUp();
        (new \App\Modules\Members\Module())->install((new Model('settings'))->db);
        $this->truncate(['posts', 'site_users']);

        $this->pdo = new \PDO(
            'pgsql:host=' . TEST_DB_HOST . ';port=' . TEST_DB_PORT . ';dbname=' . TEST_DB_NAME,
            TEST_DB_USER,
            TEST_DB_PASS,
            [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]
        );

        foreach (['004_locale_settings_group', '005_soft_delete_aware_unique_indexes', '006_http_sessions', '007_patch_018a'] as $file) {
            require_once ROOT . 'Migrations' . DS . $file . '.php';
        }
    }

    public function testLocaleSettingsMoveAndBlankedValuesAreRestored(): void
    {
        $this->pdo->exec("DELETE FROM settings WHERE key IN ('timezone', 'date_format')");
        $this->pdo->exec("INSERT INTO settings (key, value, type, grp) VALUES
            ('timezone', '', 'string', 'general'), ('date_format', 'd/m/Y', 'string', 'general')");

        (new \Migration_004_LocaleSettingsGroup($this->pdo))->up();

        $rows = $this->pdo->query("SELECT key, value, grp FROM settings WHERE key IN ('timezone', 'date_format') ORDER BY key")
            ->fetchAll(\PDO::FETCH_ASSOC);
        $this->assertSame([
            ['key' => 'date_format', 'value' => 'd/m/Y', 'grp' => 'locale'],
            ['key' => 'timezone', 'value' => 'UTC', 'grp' => 'locale'],
        ], $rows);
    }

    public function testDeletedRowsNoLongerReserveSlugsAndEmails(): void
    {
        $this->pdo->exec('DROP INDEX IF EXISTS posts_slug_active_uidx');
        $this->pdo->exec('DROP INDEX IF EXISTS site_users_email_active_uidx');
        $this->pdo->exec('ALTER TABLE posts ADD CONSTRAINT posts_slug_key UNIQUE (slug)');
        $this->pdo->exec('ALTER TABLE site_users ADD CONSTRAINT site_users_email_key UNIQUE (email)');

        $migration = new \Migration_005_SoftDeleteAwareUniqueIndexes($this->pdo);
        $migration->up();
        $migration->up(); // safe to repeat

        $post   = "INSERT INTO posts (title, slug, body, status, deleted_at) VALUES ('T', 'same', 'x', 'draft', %s)";
        $member = "INSERT INTO site_users (name, email, password, status, deleted_at) VALUES ('M', 'm@example.test', 'x', 'pending', %s)";
        foreach ([$post, $member] as $sql) {
            $this->pdo->exec(sprintf($sql, 'NOW()'));
            $this->pdo->exec(sprintf($sql, 'NULL'));

            try {
                $this->pdo->exec(sprintf($sql, 'NULL'));
                $this->fail('Two live rows must still conflict.');
            } catch (\PDOException $e) {
                $this->assertSame('23505', $e->getCode());
            }
        }
    }

    public function testPatch018aAddsMissingColumnsAndTheAuditPermission(): void
    {
        $this->pdo->exec('DROP TABLE IF EXISTS contact_submissions, webhook_logs CASCADE');
        $this->pdo->exec('CREATE TABLE contact_submissions (id UUID, status VARCHAR(20))');
        $this->pdo->exec("DELETE FROM permissions WHERE slug = 'audit.view'");

        $migration = new \Migration_007_Patch018a($this->pdo); // webhook_logs is not installed
        $migration->up();
        $migration->up(); // safe to repeat

        $this->pdo->exec('UPDATE contact_submissions SET updated_at = NOW()');
        $this->assertSame(['administrator'], $this->pdo->query(
            "SELECT r.slug FROM role_permissions rp JOIN roles r ON r.id = rp.role_id
             JOIN permissions p ON p.id = rp.permission_id WHERE p.slug = 'audit.view'"
        )->fetchAll(\PDO::FETCH_COLUMN));
        $this->pdo->exec('DROP TABLE contact_submissions');
    }

    public function testDatabaseSessionStoreHasATableToWriteTo(): void
    {
        $this->pdo->exec('DROP TABLE IF EXISTS http_sessions');
        (new \Migration_006_HttpSessions($this->pdo))->up();

        $store = new \Core\Http\PostgresSessionStore($this->pdo);
        $store->write('phpunit-session', "binary\0payload", 60);

        $this->assertSame("binary\0payload", $store->read('phpunit-session'));
    }
}
