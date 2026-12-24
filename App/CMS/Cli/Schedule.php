<?php

declare(strict_types=1);

namespace App\CMS\Cli;

use App\CMS\Installer;
use App\CMS\Scheduler;

/**
 * php vertext schedule:run - run due tasks and background jobs. Call it from cron
 * every minute; it stops by itself after about 50 seconds. Prints only when there
 * was something to do, so cron does not send an email every minute.
 */
final class Schedule
{
    public static function run(): never
    {
        try {
            if (!Installer::isInstalled()) {
                throw new \RuntimeException('Vertext is not installed yet.');
            }
            \Core\Bootstrap\TimezoneResolver::apply((new \Core\Config())->timezone ?? 'UTC');
            $result = Scheduler::run();
        } catch (\Throwable $e) {
            fwrite(STDERR, "\033[31mError:\033[0m {$e->getMessage()}\n");
            exit(1);
        }

        if (array_sum($result) > 0) {
            echo date('Y-m-d H:i:s') . " - tasks: {$result['tasks']}, jobs done: {$result['done']}, jobs failed: {$result['failed']}\n";
        }
        exit(0);
    }
}
