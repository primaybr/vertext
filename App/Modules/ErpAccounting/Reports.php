<?php

declare(strict_types=1);

namespace App\Modules\ErpAccounting;

use App\Modules\ErpCore\Company;
use App\Modules\ErpCore\Money;
use Core\Database\Connection;
use Core\Model;

/**
 * Figures from the posted journals. Balances are debit minus credit unless stated otherwise.
 *
 * No closing journal is needed at the end of a year: income and expenses start again
 * at zero, and what earlier years left is shown as its own line under equity.
 */
final class Reports
{
    /** Columns of the ageing report */
    public const BUCKETS = ['current' => 'Not due', 'd30' => '1-30 days', 'd60' => '31-60 days', 'd90' => '61-90 days', 'older' => 'Over 90 days', 'unmatched' => 'Not matched'];

    /** First day of the fiscal year a date belongs to. */
    public static function yearStart(string $date): string
    {
        $month = (int) Company::current()['fiscal_start_month'];
        $year  = (int) substr($date, 0, 4) - ((int) substr($date, 5, 2) < $month ? 1 : 0);

        return sprintf('%04d-%02d-01', $year, $month);
    }

    /**
     * Opening balance, movements and closing balance of every account that has any.
     *
     * @return array{rows: list<array>, debit: string, credit: string, opening: string, closing: string}
     */
    public static function trialBalance(Connection $db, string $from, string $to): array
    {
        $year   = self::yearStart($from);
        $before = self::balances($db, null, self::dayBefore($from));
        $result = self::balances($db, null, self::dayBefore($year));
        $moved  = self::movements($db, $from, $to);

        $rows = [];
        $past = '0.0000';
        foreach (self::accounts($db) as $id => $account) {
            $opening = $before[$id] ?? '0.0000';
            if (in_array(Accounts::type($account['category']), ['income', 'expense'], true)) {
                $opening = Money::sub($opening, $result[$id] ?? '0');
                $past    = Money::add($past, $result[$id] ?? '0');
            }
            $rows[] = self::trialRow($account, $opening, $moved[$id]['debit'] ?? '0.0000', $moved[$id]['credit'] ?? '0.0000');
        }
        $rows[] = self::trialRow(['id' => null, 'code' => '', 'name' => 'Result of earlier years', 'category' => 'equity'], $past, '0.0000', '0.0000');
        $rows   = array_values(array_filter($rows, static fn(array $r): bool => !Money::isZero($r['opening']) || !Money::isZero($r['debit']) || !Money::isZero($r['credit'])));

        return ['rows' => $rows] + array_map(static fn(string $column): string => Money::add('0', ...array_column($rows, $column)), ['debit' => 'debit', 'credit' => 'credit', 'opening' => 'opening', 'closing' => 'closing']);
    }

    /**
     * Entries of one account, oldest first, with the balance after each.
     *
     * @return array{opening: string, closing: string, total: int, lines: list<array>}
     */
    public static function generalLedger(Connection $db, array $account, string $from, string $to, int $limit, int $offset = 0): array
    {
        $isResult = in_array(Accounts::type($account['category']), ['income', 'expense'], true);
        $opening  = self::balances($db, $isResult ? self::yearStart($from) : null, self::dayBefore($from), $account['id'])[$account['id']] ?? '0.0000';

        $db->query("SELECT l.debit, l.credit, l.description, l.contact_id, c.name AS contact_name, j.id AS journal_id, j.number, j.entry_date, j.description AS journal_description, j.reference,
                        SUM(l.debit - l.credit) OVER (ORDER BY j.entry_date, j.posted_at, j.number, l.position) AS running
                    FROM erp_journal_lines l JOIN erp_journals j ON j.id = l.journal_id LEFT JOIN erp_contacts c ON c.id = l.contact_id
                    WHERE l.account_id = :account AND j.status = 'posted' AND j.entry_date BETWEEN :from AND :to
                    ORDER BY j.entry_date, j.posted_at, j.number, l.position LIMIT " . $limit . ' OFFSET ' . $offset);
        $db->arrayBind([':account' => $account['id'], ':from' => $from, ':to' => $to]);
        $lines = array_map(static fn(array $line): array => ['balance' => Money::add($opening, $line['running'])] + $line, $db->resultSet() ?: []);
        $moved = self::movements($db, $from, $to, $account['id'])[$account['id']] ?? ['debit' => '0', 'credit' => '0', 'lines' => 0];

        return [
            'opening' => $opening, 'closing' => Money::sub(Money::add($opening, $moved['debit']), $moved['credit']),
            'total' => (int) $moved['lines'], 'lines' => $lines,
        ];
    }

    /**
     * Income minus expenses. Amounts are positive in their normal direction.
     *
     * @return array{sections: array<string, array{label: string, rows: list<array>, total: string}>, gross: string, operating: string, net: string}
     */
    public static function profitAndLoss(Connection $db, string $from, string $to): array
    {
        $sections  = self::sections($db, self::balances($db, $from, $to), Accounts::categoriesOf('income', 'expense'));
        $total     = array_map(static fn(array $section): string => $section['total'], $sections);
        $gross     = Money::sub($total['income'], $total['cogs']);
        $operating = Money::sub($gross, $total['expense']);

        return ['sections' => $sections, 'gross' => $gross, 'operating' => $operating, 'net' => Money::sub(Money::add($operating, $total['other_income']), $total['other_expense'])];
    }

    /**
     * What the company owns and owes at the end of a day.
     *
     * @return array{sections: array<string, array{label: string, rows: list<array>, total: string}>, assets: string, liabilities: string, equity: string}
     */
    public static function balanceSheet(Connection $db, string $date): array
    {
        $year     = self::yearStart($date);
        $sections = self::sections($db, self::balances($db, null, $date), Accounts::categoriesOf('asset', 'liability', 'equity'));
        foreach (['Result of earlier years' => [null, self::dayBefore($year)], 'Result of this year' => [$year, $date]] as $name => [$from, $to]) {
            $amount = self::profitAndLoss($db, $from ?? '0001-01-01', $to)['net'];
            if (!Money::isZero($amount)) {
                $sections['equity']['rows'][] = ['id' => null, 'code' => '', 'name' => $name, 'amount' => $amount];
                $sections['equity']['total']  = Money::add($sections['equity']['total'], $amount);
            }
        }
        $sum = static fn(string $type): string => Money::add('0', ...array_map(static fn(string $category): string => $sections[$category]['total'], Accounts::categoriesOf($type)));

        return ['sections' => $sections, 'assets' => $sum('asset'), 'liabilities' => $sum('liability'), 'equity' => $sum('equity')];
    }

    /**
     * What each contact owes (receivable) or is owed (payable), by days overdue. "Not matched"
     * holds payments and credits that are not matched with an invoice yet, as negative amounts.
     *
     * @return array{rows: list<array>, totals: array<string, string>}
     */
    public static function ageing(Connection $db, string $category, string $date): array
    {
        $rows  = [];
        $empty = array_fill_keys([...array_keys(self::BUCKETS), 'total'], '0.0000');
        $total = $empty;
        foreach (self::openItems($db, $category, $date) as $item) {
            $days   = $item['days_overdue'];
            $bucket = match (true) {
                Money::cmp($item['open'], '0') < 0 => 'unmatched',
                $days <= 0  => 'current',
                $days <= 30 => 'd30',
                $days <= 60 => 'd60',
                $days <= 90 => 'd90',
                default     => 'older',
            };
            $id          = $item['contact_id'];
            $rows[$id] ??= ['contact_id' => $id, 'contact_name' => $item['contact_name']] + $empty;
            foreach ([$bucket, 'total'] as $column) {
                $rows[$id][$column] = Money::add($rows[$id][$column], $item['open']);
                $total[$column]     = Money::add($total[$column], $item['open']);
            }
        }
        usort($rows, static fn(array $a, array $b): int => strcasecmp($a['contact_name'], $b['contact_name']));

        return ['rows' => $rows, 'totals' => $total];
    }

    /**
     * Lines on receivable or payable accounts that are not fully settled, the longest due first.
     * "open" is positive for what is owed, negative for payments and credits.
     *
     * @param ?string $date As things stood at the end of this day; null for everything there is
     */
    public static function openItems(Connection $db, string $category, ?string $date = null, ?string $contactId = null): array
    {
        $side  = $category === 'payable' ? '-1' : '1';
        $binds = [':category' => $category, ':today' => $date ?? date('Y-m-d')];
        $line  = '';
        $match = 's.ended_on IS NULL';
        if ($date !== null) {
            $line   = 'AND j.entry_date <= :date';
            $match  = 's.settled_on <= :date1 AND (s.ended_on IS NULL OR s.ended_on > :date2)';
            $binds += [':date' => $date, ':date1' => $date, ':date2' => $date];
        }
        if ($contactId !== null) {
            $line .= ' AND l.contact_id = :contact';
            $binds[':contact'] = $contactId;
        }
        $db->query("SELECT * FROM (
                SELECT l.id, l.account_id, l.contact_id, c.name AS contact_name, l.debit, l.credit, COALESCE(NULLIF(l.description, ''), j.description) AS description, j.id AS journal_id, j.number, j.reference,
                    j.entry_date, COALESCE(l.due_on, j.entry_date) AS due_on, CAST(:today AS DATE) - COALESCE(l.due_on, j.entry_date) AS days_overdue,
                    {$side} * SIGN(l.debit - l.credit) * (l.debit + l.credit - COALESCE((SELECT SUM(s.amount) FROM erp_settlements s
                        WHERE (s.debit_line_id = l.id OR s.credit_line_id = l.id) AND {$match}), 0)) AS open
                FROM erp_journal_lines l JOIN erp_journals j ON j.id = l.journal_id JOIN erp_accounts a ON a.id = l.account_id JOIN erp_contacts c ON c.id = l.contact_id
                WHERE j.status = 'posted' AND a.category = :category {$line}
            ) items WHERE open <> 0 ORDER BY due_on, entry_date, number, id");
        $db->arrayBind($binds);

        return array_map(static fn(array $item): array => ['open' => Money::add($item['open'])] + $item, $db->resultSet() ?: []);
    }

    /** @return array<string, string> Account id => debit minus credit */
    public static function balances(Connection $db, ?string $from, string $to, ?string $accountId = null): array
    {
        return array_map(static fn(array $row): string => Money::sub($row['debit'], $row['credit']), self::movements($db, $from, $to, $accountId));
    }

    /** @return array<string, array{debit: string, credit: string, lines: int}> Account id => sums */
    private static function movements(Connection $db, ?string $from, string $to, ?string $accountId = null): array
    {
        $binds = [':to' => $to];
        $where = '';
        if ($from !== null) {
            $where .= ' AND j.entry_date >= :from';
            $binds[':from'] = $from;
        }
        if ($accountId !== null) {
            $where .= ' AND l.account_id = :account';
            $binds[':account'] = $accountId;
        }
        $db->query("SELECT l.account_id, SUM(l.debit) AS debit, SUM(l.credit) AS credit, COUNT(*) AS lines FROM erp_journal_lines l JOIN erp_journals j ON j.id = l.journal_id
                    WHERE j.status = 'posted' AND j.entry_date <= :to{$where} GROUP BY l.account_id");
        $db->arrayBind($binds);

        return array_column($db->resultSet() ?: [], null, 'account_id');
    }

    /** @return array<string, array> Id => account, by code */
    private static function accounts(Connection $db): array
    {
        return array_column(Model::on($db, 'erp_accounts')->orderBy('code', 'ASC')->get() ?: [], null, 'id');
    }

    private static function sections(Connection $db, array $balances, array $categories): array
    {
        $sections = [];
        foreach ($categories as $category) {
            $sections[$category] = ['label' => Accounts::CATEGORIES[$category][0], 'rows' => [], 'total' => '0.0000'];
        }
        foreach (self::accounts($db) as $id => $account) {
            $category = $account['category'];
            if (!isset($sections[$category]) || Money::isZero($balances[$id] ?? '0')) {
                continue;
            }
            $amount = Accounts::isDebit($category) ? $balances[$id] : Money::sub('0', $balances[$id]);
            $sections[$category]['rows'][] = ['id' => $id, 'code' => $account['code'], 'name' => $account['name'], 'amount' => $amount];
            $sections[$category]['total']  = Money::add($sections[$category]['total'], $amount);
        }

        return $sections;
    }

    private static function trialRow(array $account, string $opening, string $debit, string $credit): array
    {
        return [
            'id' => $account['id'], 'code' => $account['code'], 'name' => $account['name'], 'category' => $account['category'], 'opening' => $opening,
            'debit' => $debit, 'credit' => $credit, 'closing' => Money::sub(Money::add($opening, $debit), $credit),
        ];
    }

    private static function dayBefore(string $date): string
    {
        return (new \DateTimeImmutable($date))->modify('-1 day')->format('Y-m-d');
    }
}
