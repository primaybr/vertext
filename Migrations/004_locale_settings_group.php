<?php

declare(strict_types=1);

/**
 * The language, timezone and date/time format settings were seeded into the
 * 'general' group, but Admin > Settings only renders its Locale panel for the
 * 'locale' group - so the panel never appeared, and saving the General tab
 * blanked all four values. Moves them and restores blanked defaults.
 */
class Migration_004_LocaleSettingsGroup
{
    private \PDO $pdo;

    public function __construct(\PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function up(): void
    {
        $this->pdo->exec(
            "UPDATE settings SET grp = 'locale'
             WHERE key IN ('default_language', 'timezone', 'date_format', 'time_format') AND grp = 'general'"
        );

        $stmt = $this->pdo->prepare("UPDATE settings SET value = :value WHERE key = :key AND (value IS NULL OR value = '')");
        foreach (['default_language' => 'en', 'timezone' => 'UTC', 'date_format' => 'Y-m-d', 'time_format' => 'H:i'] as $key => $value) {
            $stmt->execute([':key' => $key, ':value' => $value]);
        }
    }
}
