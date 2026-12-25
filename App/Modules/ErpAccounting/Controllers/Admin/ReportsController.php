<?php

declare(strict_types=1);

namespace App\Modules\ErpAccounting\Controllers\Admin;

use App\Modules\ErpAccounting\Accounts;
use App\Modules\ErpAccounting\Reports;
use App\Modules\ErpCore\Company;
use App\Modules\ErpCore\Controllers\Admin\ErpController;
use App\Modules\ErpCore\Money;
use App\Modules\ErpCore\Period;
use Core\Database\Connection;
use Core\Model;

class ReportsController extends ErpController
{
    protected string $module = 'erp-accounting';

    public const REPORTS = ['trial-balance' => 'Trial Balance', 'ledger' => 'General Ledger', 'profit-and-loss' => 'Profit and Loss', 'balance-sheet' => 'Balance Sheet'];

    private const PER_PAGE   = 100;
    private const EXPORT_MAX = 100000;

    public function index(): void
    {
        $this->show('trial-balance');
    }

    public function show(string $report): void
    {
        $this->requirePermission('erp.accounting.view');
        $to   = $this->date('to', date('Y-m-d'));
        $from = $this->date('from', Reports::yearStart($to));
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }
        $db   = (new Model('erp_accounts'))->db;
        $data = match ($report) {
            'trial-balance'   => $this->trialBalance($db, $from, $to),
            'ledger'          => $this->ledger($db, $from, $to),
            'profit-and-loss' => $this->profitAndLoss($db, $from, $to),
            'balance-sheet'   => $this->balanceSheet($db, $to),
        };

        $this->adminRender('modules/erp-accounting/admin/report_' . strtr($report, '-', '_'), $data + [
            'report' => $report, 'reports' => self::REPORTS, 'from' => $from, 'to' => $to, 'company' => Company::current(),
        ], self::REPORTS[$report], 'erp-accounting.reports');
    }

    private function trialBalance(Connection $db, string $from, string $to): array
    {
        $data = Reports::trialBalance($db, $from, $to);
        if ($this->isExport()) {
            $this->csv("trial-balance-{$from}-{$to}", ['Code', 'Account', 'Opening', 'Debit', 'Credit', 'Closing'],
                array_map(static fn(array $r): array => [$r['code'], $r['name'], $r['opening'], $r['debit'], $r['credit'], $r['closing']], $data['rows']));
        }

        return $data;
    }

    private function ledger(Connection $db, string $from, string $to): array
    {
        $id      = $this->query('account');
        $account = preg_match('/^[a-f0-9\-]{36}$/D', $id) === 1 ? Model::on($db, 'erp_accounts')->where('id', $id)->get(1) : null;
        if (!$account) {
            return ['account' => null];
        }
        if ($this->isExport()) {
            $data = Reports::generalLedger($db, $account, $from, $to, self::EXPORT_MAX);
            $this->csv("ledger-{$account['code']}-{$from}-{$to}", ['Date', 'Number', 'Description', 'Reference', 'Contact', 'Debit', 'Credit', 'Balance'], [
                [$from, '', 'Opening balance', '', '', '', '', $data['opening']],
                ...array_map(static fn(array $l): array => [$l['entry_date'], $l['number'], $l['description'] ?: $l['journal_description'], $l['reference'], (string) $l['contact_name'], $l['debit'], $l['credit'], $l['balance']], $data['lines']),
            ]);
        }
        $page = max(1, (int) $this->query('page'));
        $data = Reports::generalLedger($db, $account, $from, $to, self::PER_PAGE, ($page - 1) * self::PER_PAGE);

        return ['account' => $account, 'page' => $page, 'pages' => max(1, (int) ceil($data['total'] / self::PER_PAGE))] + $data;
    }

    private function profitAndLoss(Connection $db, string $from, string $to): array
    {
        $data = Reports::profitAndLoss($db, $from, $to);
        if ($this->isExport()) {
            $this->csv("profit-and-loss-{$from}-{$to}", ['Section', 'Code', 'Account', 'Amount'], [...self::sectionRows($data['sections']), ['Net result', '', '', $data['net']]]);
        }

        return $data;
    }

    private function balanceSheet(Connection $db, string $date): array
    {
        $data = Reports::balanceSheet($db, $date);
        if ($this->isExport()) {
            $this->csv("balance-sheet-{$date}", ['Section', 'Code', 'Account', 'Amount'], self::sectionRows($data['sections']));
        }

        return $data + ['groups' => [
            'Assets' => [Accounts::categoriesOf('asset'), $data['assets']],
            'Liabilities and equity' => [Accounts::categoriesOf('liability', 'equity'), Money::add($data['liabilities'], $data['equity'])],
        ]];
    }

    private static function sectionRows(array $sections): array
    {
        $rows = [];
        foreach ($sections as $section) {
            foreach ($section['rows'] as $row) {
                $rows[] = [$section['label'], $row['code'], $row['name'], $row['amount']];
            }
        }

        return $rows;
    }

    private function isExport(): bool
    {
        return $this->query('export') === 'csv';
    }

    private function date(string $name, string $default): string
    {
        try {
            return Period::checkDate($this->query($name))->format('Y-m-d');
        } catch (\DomainException) {
            return $default;
        }
    }
}
