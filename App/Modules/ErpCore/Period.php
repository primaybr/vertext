<?php

declare(strict_types=1);

namespace App\Modules\ErpCore;

use Core\Database\Connection;
use Core\Model;

/** Accounting periods: the months in which documents may be posted. */
final class Period
{
    /** The next fiscal year is added this long before the last one ends */
    private const DAYS_AHEAD = 60;

    /**
     * Make sure a document dated $date may be posted. The period stays locked until the
     * transaction ends, so nobody can close it between this check and the posting.
     *
     * @throws \DomainException The message is meant for the user
     */
    public static function assertOpen(Connection $db, string $date): array
    {
        Tx::require($db);
        self::checkDate($date);
        $db->query('SELECT * FROM erp_periods WHERE :date BETWEEN starts_on AND ends_on FOR SHARE');
        $db->arrayBind([':date' => $date]);
        $period = $db->single();
        if (!$period) {
            throw new \DomainException("There is no accounting period for {$date}. Add the fiscal year under ERP > Accounting Periods.");
        }
        if ($period['status'] !== 'open') {
            throw new \DomainException("The accounting period {$period['name']} is closed.");
        }

        return $period;
    }

    /**
     * Add the twelve months of the fiscal year that starts in $year.
     *
     * @throws \DomainException The message is meant for the user
     */
    public static function createYear(Connection $db, int $year): void
    {
        Tx::require($db);
        if ($year < 2000 || $year > 2100) {
            throw new \DomainException('Enter a year between 2000 and 2100.');
        }
        $db->query('SELECT fiscal_start_month FROM erp_company FOR UPDATE'); // one at a time
        $start = new \DateTimeImmutable(sprintf('%d-%02d-01', $year, (int) $db->single()['fiscal_start_month']));

        // Years follow each other without a gap, before the first or after the last
        $db->query('SELECT MIN(fiscal_year) AS first, MAX(fiscal_year) AS last FROM erp_periods');
        ['first' => $first, 'last' => $last] = $db->single();
        if ($first !== null && $year >= (int) $first && $year <= (int) $last) {
            throw new \DomainException("The fiscal year {$year} already exists.");
        }
        if ($first !== null && $year !== (int) $first - 1 && $year !== (int) $last + 1) {
            throw new \DomainException('Add fiscal years one after the other: next is ' . ((int) $last + 1) . '.');
        }
        if ($first !== null && $year < (int) $first && Model::on($db, 'erp_periods')->select('id')->where('status', 'closed')->get(1)) {
            throw new \DomainException('An earlier year cannot be added once a period is closed.');
        }

        for ($month = 0; $month < 12; $month++) {
            $from = $start->modify("+{$month} months");
            Model::on($db, 'erp_periods')->save([
                'fiscal_year' => $year, 'name' => $from->format('M Y'),
                'starts_on' => $from->format('Y-m-d'), 'ends_on' => $from->format('Y-m-t'), 'status' => 'open',
            ]);
        }
    }

    /** Scheduled task: add the next fiscal year in time, so that posting does not stop on its first day. */
    public static function addUpcoming(?string $today = null): void
    {
        $until = self::checkDate($today ?? date('Y-m-d'))->modify('+' . self::DAYS_AHEAD . ' days')->format('Y-m-d');
        Tx::run(static function (Connection $db) use ($until): void {
            $db->query('SELECT id FROM erp_company FOR UPDATE'); // nobody adds the same year by hand meanwhile
            $db->execute();
            do {
                $last = Model::on($db, 'erp_periods')->orderBy('ends_on', 'DESC')->get(1);
                if (!$last || $last['ends_on'] > $until) {
                    return; // before the setup there is no year to follow
                }
                self::createYear($db, (int) $last['fiscal_year'] + 1);
            } while (true);
        });
    }

    /** Close a period. Earlier ones have to be closed first. @return string Its name */
    public static function close(Connection $db, string $id, ?string $userId): string
    {
        return self::change($db, $id, 'open', 'closed', $userId);
    }

    /** Open a closed period again. Later ones have to be opened first. @return string Its name */
    public static function reopen(Connection $db, string $id): string
    {
        return self::change($db, $id, 'closed', 'open', null);
    }

    /** @throws \DomainException When it is not a real date written as Y-m-d */
    public static function checkDate(string $date): \DateTimeImmutable
    {
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
            throw new \DomainException("\"{$date}\" is not a valid date.");
        }

        return $parsed;
    }

    private static function change(Connection $db, string $id, string $from, string $to, ?string $userId): string
    {
        Tx::require($db);
        $db->query('SELECT * FROM erp_periods ORDER BY starts_on FOR UPDATE');
        $periods = $db->resultSet() ?: [];
        $period  = array_column($periods, null, 'id')[$id] ?? throw new \DomainException('This period no longer exists.');

        foreach ($periods as $other) {
            $blocks = $to === 'closed' ? $other['starts_on'] < $period['starts_on'] : $other['starts_on'] > $period['starts_on'];
            if ($blocks && $other['status'] === $from) {
                throw new \DomainException($to === 'closed' ? "Close {$other['name']} first." : 'Reopen the later periods first.');
            }
        }

        Tx::advance($db, 'erp_periods', $id, $from, $to, [
            'closed_at' => $to === 'closed' ? date('Y-m-d H:i:s') : null, 'closed_by' => $userId,
        ]);

        return (string) $period['name'];
    }
}
