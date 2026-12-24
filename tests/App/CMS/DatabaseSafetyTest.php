<?php

declare(strict_types=1);

namespace Tests\App\CMS;

use Core\Model;
use Tests\App\Support\DatabaseTestCase;

/** Framework guarantees the CMS relies on when it writes data. */
final class DatabaseSafetyTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        (new Model('settings'))->where('grp', 'safety')->delete();
    }

    public function testAnErrorInsideATransactionRollsItBack(): void
    {
        $model = new Model('settings');
        try {
            $model->transaction(static function (Model $m): void {
                $m->save(['key' => 'safety_a', 'value' => '1', 'grp' => 'safety']);
                throw new \TypeError('not an \Exception');
            });
            $this->fail('The error must reach the caller.');
        } catch (\TypeError) {
        }

        $this->assertFalse($model->db->inTransaction());
        $this->assertSame(0, (int) (new Model('settings'))->where('grp', 'safety')->totalRows());
    }

    public function testRowsCanBeSavedToATableWithoutAnIdColumn(): void
    {
        $userId = $this->seedAdminUser('join-table@example.test');
        $rows   = static fn (): int => (int) (new Model('user_roles'))->withoutTimestamps()->where('user_id', $userId)->totalRows();
        $this->assertSame(1, $rows());

        // Saving a duplicate inside a transaction must not abort it
        $role = (new Model('user_roles'))->withoutTimestamps()->where('user_id', $userId)->get(1);
        (new Model('user_roles'))->transaction(function (Model $m) use ($role): void {
            $this->assertTrue($m->withoutTimestamps()->ignoreDuplicate()->save($role));
            Model::on($m->db, 'settings')->save(['key' => 'safety_d', 'value' => '1', 'grp' => 'safety']);
        });
        $this->assertSame(1, $rows());
        $this->assertSame(1, (int) (new Model('settings'))->where('key', 'safety_d')->totalRows());
        (new Model('users'))->where('id', $userId)->delete();
    }

    public function testSavedValuesAreNotWrittenToTheErrorLog(): void
    {
        $log      = tempnam(sys_get_temp_dir(), 'vtxlog');
        $previous = ini_set('error_log', $log);
        try {
            (new Model('settings'))->save(['key' => 'safety_b', 'value' => 'top-secret-value', 'grp' => 'safety']);
        } finally {
            ini_set('error_log', (string) $previous);
        }

        $this->assertStringNotContainsString('top-secret-value', (string) file_get_contents($log));
        unlink($log);
    }

    public function testReadsWithBoundValuesAreNeverStale(): void
    {
        (new Model('settings'))->save(['key' => 'safety_c', 'value' => 'old', 'grp' => 'safety']);
        $read = static fn (): string => (new Model('settings'))->where('key', 'safety_c')->get(1)['value'];
        $this->assertSame('old', $read());

        $pdo = new \PDO('pgsql:host=' . TEST_DB_HOST . ';port=' . TEST_DB_PORT . ';dbname=' . TEST_DB_NAME, TEST_DB_USER, TEST_DB_PASS);
        $pdo->exec("UPDATE settings SET value = 'new' WHERE key = 'safety_c'"); // another process
        $this->assertSame('new', $read());
    }
}
