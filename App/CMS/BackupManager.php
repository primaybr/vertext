<?php

declare(strict_types=1);

namespace App\CMS;

/**
 * Creates and restores a single-archive backup of the database (data only,
 * no shell dependency - streamed as JSON-lines via PDO) plus Public/uploads/
 * and the Storage/ config files.
 *
 * This is a data-only DB backup: restore assumes the target database already
 * has the right schema (a fresh install that has run `vertext migrate up`, or
 * the same Vertext version that made the backup) - it does not attempt to
 * recreate table structure. See docs/backup-restore.md.
 */
final class BackupManager
{
    /** Settings/config keys treated as secrets and redacted unless explicitly included. */
    private const SECRET_SUFFIXES = ['_password', '_secret', '_token'];

    /**
     * Never backed up: login sessions are credentials and useless after a restore,
     * and restored jobs would send their emails and webhooks a second time.
     */
    private const EXCLUDED_TABLES = ['http_sessions', 'jobs', 'scheduler_tasks'];

    /** Stands in for a secret in a backup made without --include-secrets. */
    private const REDACTED = '__REDACTED__';

    public static function backup(array $dbConfig, bool $includeSecrets, ?string $outputPath = null): array
    {
        $dir = ROOT . 'Storage' . DS . 'backups' . DS;
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            return ['success' => false, 'message' => "Could not create directory: {$dir}"];
        }

        $outputPath = $outputPath ?: $dir . 'vertext-backup-' . date('Y-m-d_His') . '.zip';

        $zip = new \ZipArchive();
        if ($zip->open($outputPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            return ['success' => false, 'message' => "Could not create archive at {$outputPath}"];
        }

        $tmpFiles = [];

        try {
            $pdo = self::connect($dbConfig);
            // One snapshot for all tables, so rows written during the backup
            // cannot leave it with references to missing rows
            $pdo->exec('BEGIN ISOLATION LEVEL REPEATABLE READ READ ONLY');

            foreach (self::listTables($pdo) as $table) {
                if (in_array($table, self::EXCLUDED_TABLES, true)) {
                    continue;
                }
                $tmp = tempnam(sys_get_temp_dir(), 'vtxbkp_');
                $tmpFiles[] = $tmp;
                self::dumpTable($pdo, $table, $tmp, $includeSecrets);
                $zip->addFile($tmp, "db/{$table}.jsonl");
            }
            $pdo->exec('COMMIT');

            self::addDirectoryToZip($zip, ROOT . 'Public' . DS . 'uploads', 'uploads');

            $zip->addFromString('storage/db.php', self::exportConfigPhp(self::loadConfigFile('db.php'), $includeSecrets));
            $zip->addFromString('storage/app.php', self::exportConfigPhp(self::loadConfigFile('app.php'), $includeSecrets));

            if ($includeSecrets && is_file(Vault::keyFile())) {
                $zip->addFile(Vault::keyFile(), 'storage/encryption.key');
            }

            $zip->addFromString('manifest.json', json_encode([
                'vertext_version'  => Version::APP,
                'php_version'      => PHP_VERSION,
                'created_at'       => date('c'),
                'secrets_included' => $includeSecrets,
            ], JSON_PRETTY_PRINT));

            // The archive is only written here: a full disk or unreadable upload shows up now
            $written = @$zip->close();
            $zip     = null;
            if (!$written) {
                throw new \RuntimeException("Could not write the archive at {$outputPath}. Check free disk space and that every file in Public/uploads is readable.");
            }

            return ['success' => true, 'path' => $outputPath];
        } catch (\Throwable $e) {
            $zip?->unchangeAll();
            if ($zip !== null) {
                @$zip->close();
            }
            if (file_exists($outputPath)) {
                unlink($outputPath);
            }
            return ['success' => false, 'message' => $e->getMessage()];
        } finally {
            foreach ($tmpFiles as $tmp) {
                if (file_exists($tmp)) {
                    unlink($tmp);
                }
            }
        }
    }

    public static function restore(string $archivePath, array $dbConfig): array
    {
        if (!file_exists($archivePath)) {
            return ['success' => false, 'message' => "Archive not found: {$archivePath}"];
        }

        $zip = new \ZipArchive();
        if ($zip->open($archivePath) !== true) {
            return ['success' => false, 'message' => "Could not open archive: {$archivePath}"];
        }

        $manifestJson = $zip->getFromName('manifest.json');
        $manifest = $manifestJson !== false ? json_decode($manifestJson, true) : null;
        if (!is_array($manifest)) {
            $zip->close();
            return ['success' => false, 'message' => 'Archive is missing manifest.json - not a valid Vertext backup.'];
        }

        $tmpDir = sys_get_temp_dir() . DS . 'vtx-restore-' . bin2hex(random_bytes(6));
        mkdir($tmpDir, 0755, true);

        try {
            $extracted = $zip->extractTo($tmpDir);
            $zip->close();
            if (!$extracted) {
                throw new \RuntimeException('The archive could not be extracted. Nothing was changed.');
            }

            $pdo = self::connect($dbConfig);

            $blankSecrets = self::restoreAllTables($pdo, glob($tmpDir . DS . 'db' . DS . '*.jsonl') ?: []);

            $uploadsSrc = $tmpDir . DS . 'uploads';
            if (is_dir($uploadsSrc)) {
                self::copyDirectory($uploadsSrc, ROOT . 'Public' . DS . 'uploads');
            }

            $message = 'Restore complete.';
            if (empty($manifest['secrets_included'])) {
                $message .= ' Config was redacted in this backup; your current Storage/db.php and Storage/app.php were left unchanged.';
            } else {
                foreach (['db.php', 'app.php', 'encryption.key'] as $configFile) {
                    $src = $tmpDir . DS . 'storage' . DS . $configFile;
                    if (file_exists($src)) {
                        copy($src, ROOT . 'Storage' . DS . $configFile);
                    }
                }
            }

            if ($blankSecrets !== []) {
                $message .= ' Enter these settings again, they were not in the backup: ' . implode(', ', $blankSecrets) . '.';
            }

            return ['success' => true, 'message' => $message];
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        } finally {
            self::removeDirectory($tmpDir);
        }
    }

    // -- DB dump/restore ---------------------------------------------------

    private static function connect(array $dbConfig): \PDO
    {
        return new \PDO(
            "pgsql:host={$dbConfig['host']};port={$dbConfig['port']};dbname={$dbConfig['database']}",
            $dbConfig['username'],
            $dbConfig['password'],
            [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION, \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC]
        );
    }

    private static function listTables(\PDO $pdo): array
    {
        return $pdo->query("
            SELECT table_name FROM information_schema.tables
            WHERE table_schema = 'public' AND table_type = 'BASE TABLE'
            ORDER BY table_name
        ")->fetchAll(\PDO::FETCH_COLUMN);
    }

    private static function tableExists(\PDO $pdo, string $table): bool
    {
        $stmt = $pdo->prepare("SELECT 1 FROM information_schema.tables WHERE table_schema = 'public' AND table_name = ?");
        $stmt->execute([$table]);
        return (bool) $stmt->fetchColumn();
    }

    /** Streams a table's rows to a JSON-lines file, one row at a time (never holds the whole table in memory). */
    private static function dumpTable(\PDO $pdo, string $table, string $destPath, bool $includeSecrets): void
    {
        $fh = fopen($destPath, 'w');
        $stmt = $pdo->query('SELECT * FROM "' . $table . '"');
        while ($row = $stmt->fetch(\PDO::FETCH_ASSOC)) {
            if (!$includeSecrets && $table === 'settings' && (string) $row['value'] !== '' && self::isSecretKey((string) ($row['key'] ?? ''))) {
                $row['value'] = self::REDACTED;
            }
            if (fwrite($fh, json_encode($row, JSON_THROW_ON_ERROR) . "\n") === false) {
                throw new \RuntimeException("Could not write the temporary dump of table {$table}.");
            }
        }
        fclose($fh);
    }

    /**
     * Restores every table's rows inside one transaction: truncate all tables
     * first (before any inserts, so a later truncate can never wipe out data
     * already inserted into a table it cascades to), then insert row data.
     * Foreign keys are checked once at the end, so neither the table order nor
     * tables that reference themselves (nested menus) matter, and no
     * superuser-only setting like session_replication_role is needed.
     *
     * @return string[] Keys of redacted settings this database had no value for
     */
    private static function restoreAllTables(\PDO $pdo, array $files): array
    {
        $tableFiles = [];
        $missing    = [];
        foreach ($files as $file) {
            $table = basename($file, '.jsonl');
            if (self::tableExists($pdo, $table)) {
                $tableFiles[$table] = $file;
            } elseif (filesize($file) > 0) {
                $missing[] = $table;
            }
        }

        if ($missing !== []) {
            throw new \RuntimeException(self::missingTablesMessage($pdo, $missing, $tableFiles['modules'] ?? null));
        }
        if ($tableFiles === []) {
            return [];
        }

        $currentSettings = isset($tableFiles['settings'])
            ? $pdo->query('SELECT key, value FROM settings')->fetchAll(\PDO::FETCH_KEY_PAIR)
            : [];
        $blankSecrets = [];

        $pdo->beginTransaction();
        try {
            // Modules may protect records with triggers, such as posted journals; those let a restore through
            $pdo->exec("SET LOCAL vertext.restoring = 'on'");
            $foreignKeys = $pdo->query("
                SELECT conrelid::regclass AS tbl, quote_ident(conname) AS name
                FROM   pg_constraint
                WHERE  contype = 'f' AND NOT condeferrable AND connamespace = 'public'::regnamespace
            ")->fetchAll(\PDO::FETCH_ASSOC);
            foreach ($foreignKeys as $fk) {
                $pdo->exec("ALTER TABLE {$fk['tbl']} ALTER CONSTRAINT {$fk['name']} DEFERRABLE INITIALLY DEFERRED");
            }

            foreach (array_keys($tableFiles) as $table) {
                $pdo->exec('TRUNCATE TABLE "' . $table . '" CASCADE');
            }

            foreach ($tableFiles as $table => $file) {
                $prepareRow = null;
                if ($table === 'settings') {
                    // A redacted secret keeps the value this site already has
                    $prepareRow = static function (array $row) use ($currentSettings, &$blankSecrets): array {
                        if ($row['value'] === self::REDACTED) {
                            $row['value'] = $currentSettings[$row['key']] ?? '';
                            if ($row['value'] === '' || $row['value'] === self::REDACTED) {
                                $row['value']   = '';
                                $blankSecrets[] = $row['key'];
                            }
                        }
                        return $row;
                    };
                }
                self::insertRowsFromFile($pdo, $table, $file, $prepareRow);
            }

            $pdo->exec('SET CONSTRAINTS ALL IMMEDIATE'); // runs the postponed checks
            foreach ($foreignKeys as $fk) {
                $pdo->exec("ALTER TABLE {$fk['tbl']} ALTER CONSTRAINT {$fk['name']} NOT DEFERRABLE");
            }

            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }

        return $blankSecrets;
    }

    private static function missingTablesMessage(\PDO $pdo, array $tables, ?string $modulesFile): string
    {
        $message = 'Nothing was changed: the backup holds data for tables this site does not have ('
            . implode(', ', $tables) . ').';

        $inBackup = array_map(
            static fn(string $line) => json_decode($line, true)['slug'] ?? null,
            $modulesFile ? file($modulesFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : []
        );
        $absent = array_diff(array_filter($inBackup), $pdo->query('SELECT slug FROM modules')->fetchAll(\PDO::FETCH_COLUMN));

        return $message . ($absent === []
            ? ' Run "php vertext migrate up", then restore again.'
            : ' Install these modules first, then restore again: ' . implode(', ', $absent) . '.');
    }

    /** Streams rows from a JSON-lines file into an already-truncated table. */
    private static function insertRowsFromFile(\PDO $pdo, string $table, string $jsonlFile, ?callable $prepareRow = null): void
    {
        $fh = fopen($jsonlFile, 'r');
        $insertStmt = null;
        $columns = null;

        while (($line = fgets($fh)) !== false) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $row = json_decode($line, true);
            if ($prepareRow !== null) {
                $row = $prepareRow($row);
            }

            if ($columns === null) {
                $columns = array_keys($row);
                $colList = implode(',', array_map(static fn($c) => '"' . $c . '"', $columns));
                $placeholders = implode(',', array_map(static fn($c) => ':' . $c, $columns));
                $insertStmt = $pdo->prepare("INSERT INTO \"{$table}\" ({$colList}) VALUES ({$placeholders})");
            }

            // PDO_pgsql stringifies PHP bool false to '' when bound via execute(array),
            // which Postgres rejects for real boolean columns - send 't'/'f' literals instead.
            foreach ($row as $col => $value) {
                if (is_bool($value)) {
                    $row[$col] = $value ? 't' : 'f';
                }
            }

            $insertStmt->execute($row);
        }
        fclose($fh);
    }

    // -- Config files -------------------------------------------------------

    private static function loadConfigFile(string $filename): array
    {
        $path = ROOT . 'Storage' . DS . $filename;
        return file_exists($path) ? (require $path) : [];
    }

    private static function exportConfigPhp(array $config, bool $includeSecrets): string
    {
        if (!$includeSecrets) {
            $config = self::redactSecrets($config);
        }
        return "<?php\n// Vertext backup archive\nreturn " . var_export($config, true) . ";\n";
    }

    private static function redactSecrets(array $config): array
    {
        foreach ($config as $key => $value) {
            if (is_array($value)) {
                $config[$key] = self::redactSecrets($value);
            } elseif (is_string($key) && self::isSecretKey($key)) {
                $config[$key] = self::REDACTED;
            }
        }
        return $config;
    }

    private static function isSecretKey(string $key): bool
    {
        if ($key === 'password') {
            return true;
        }
        foreach (self::SECRET_SUFFIXES as $suffix) {
            if (str_ends_with($key, $suffix)) {
                return true;
            }
        }
        return false;
    }

    // -- Filesystem helpers ---------------------------------------------------

    private static function addDirectoryToZip(\ZipArchive $zip, string $srcDir, string $archivePrefix): void
    {
        if (!is_dir($srcDir)) {
            return;
        }
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($srcDir, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            if ($file->isDir()) {
                continue;
            }
            $relative = $archivePrefix . '/' . str_replace('\\', '/', substr($file->getPathname(), strlen($srcDir) + 1));
            $zip->addFile($file->getPathname(), $relative);
        }
    }

    private static function copyDirectory(string $src, string $dst): void
    {
        if (!is_dir($dst)) {
            mkdir($dst, 0755, true);
        }
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($src, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($iterator as $item) {
            $target = $dst . DS . substr($item->getPathname(), strlen($src) + 1);
            if ($item->isDir()) {
                if (!is_dir($target)) {
                    mkdir($target, 0755, true);
                }
            } else {
                copy($item->getPathname(), $target);
            }
        }
    }

    private static function removeDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($dir);
    }
}
