<?php

declare(strict_types=1);

namespace App\Modules\ErpAccounting\Controllers\Admin;

use App\CMS\Auth;
use App\Modules\ErpAccounting\Ledger;
use App\Modules\ErpCore\Company;
use App\Modules\ErpCore\Controllers\Admin\ErpController;
use App\Modules\ErpCore\Money;
use Core\Database\Connection;
use Core\Model;

class JournalsController extends ErpController
{
    protected string $module = 'erp-accounting';

    private const PER_PAGE = 30;

    /** Journals entered here can be reversed here; others are corrected in the document they come from. */
    private const OWN_SOURCES = ['manual', 'cash'];

    private const LINE_FIELDS = ['account_id', 'contact_id', 'note', 'debit', 'credit', 'due_on'];

    public function index(): void
    {
        $this->requirePermission('erp.accounting.view');
        $status = in_array($this->query('status'), ['draft', 'posted'], true) ? $this->query('status') : '';
        $search = $this->query('search');
        $query  = function () use ($status, $search): Model {
            $query = $this->db('erp_journals');
            if ($status !== '') {
                $query->where('status', $status);
            }

            return $search === '' ? $query : $query->whereRaw("CONCAT_WS(' ', number, description, reference) ILIKE :search", [':search' => '%' . addcslashes($search, '%_\\') . '%']);
        };
        $total = (int) $query()->totalRows();
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page  = min($pages, max(1, (int) $this->query('page')));

        $this->adminRender('modules/erp-accounting/admin/journals', [
            'journals' => $query()->orderBy('entry_date', 'DESC')->orderBy('created_at', 'DESC')->limitOffset(self::PER_PAGE, ($page - 1) * self::PER_PAGE)->get() ?: [],
            'counts'   => ['' => (int) $this->db('erp_journals')->totalRows(), 'draft' => (int) $this->db('erp_journals')->where('status', 'draft')->totalRows(),
                'posted' => (int) $this->db('erp_journals')->where('status', 'posted')->totalRows()],
            'hasAccounts' => (bool) $this->db('erp_accounts')->select('id')->get(1),
            'status' => $status, 'search' => $search, 'total' => $total, 'page' => $page, 'pages' => $pages,
        ], 'Journals', 'erp-accounting.dashboard');
    }

    public function show(string $id): void
    {
        $this->requirePermission('erp.accounting.view');
        $orm     = new Model('erp_journals');
        $journal = $orm->select('erp_journals.*, users.name AS posted_by_name')->join('users', 'users.id = erp_journals.posted_by', 'LEFT')->where('erp_journals.id', $id)->get(1);
        if (!$journal) {
            $this->flash('error', 'This journal no longer exists.');
            $this->redirect($this->baseUrl . '/admin/erp/accounting');
        }

        $this->adminRender('modules/erp-accounting/admin/journal', [
            'journal'    => $journal,
            'lines'      => $this->lines($id),
            'reversal'   => Ledger::reversalOf($orm->db, $id),
            'original'   => $journal['reversal_of'] === null ? null : $this->db('erp_journals')->where('id', $journal['reversal_of'])->get(1),
            'canReverse' => $journal['status'] === 'posted' && $journal['reversal_of'] === null && in_array($journal['source_type'], self::OWN_SOURCES, true),
        ], $journal['number'] ?? 'Draft journal', 'erp-accounting.dashboard');
    }

    public function form(string $id = ''): void
    {
        $this->requirePermission('erp.accounting.draft');
        $this->renderPartial('modules/erp-accounting/admin/_journal_form', [
            'journal' => $id === '' ? ['entry_date' => date('Y-m-d')] : $this->find('erp_journals', $id),
            'lines'   => $id === '' ? [] : $this->lines($id),
            'company' => Company::current(),
            'canSearchContacts' => Auth::can('erp.contacts.view'),
            'action'  => $this->baseUrl . '/admin/erp/accounting/journals/' . ($id === '' ? 'store' : "{$id}/update"),
        ]);
    }

    public function store(string $id = ''): void
    {
        $this->act('erp.accounting.draft', $id === '' ? 'erp.journal.create' : 'erp.journal.update', function (Connection $db) use ($id): array {
            $entry = ['date' => $this->text('date'), 'description' => $this->text('description'), 'reference' => $this->text('reference', 100)];
            $id    = Ledger::saveDraft($db, $id === '' ? null : $id, $entry, $this->postedLines());

            return ['message' => 'Draft saved. It counts once it is posted.', 'id' => $id, 'details' => $entry, 'redirect' => "/admin/erp/accounting/journals/{$id}"];
        });
    }

    public function post(string $id): void
    {
        $this->act('erp.accounting.post', 'erp.journal.post', static function (Connection $db) use ($id): array {
            $number = Ledger::postDraft($db, $id);

            return ['message' => "Posted as {$number}.", 'id' => $id, 'details' => ['number' => $number]];
        });
    }

    public function delete(string $id): void
    {
        $this->act('erp.accounting.draft', 'erp.journal.delete', static function (Connection $db) use ($id): array {
            Ledger::deleteDraft($db, $id);

            return ['message' => 'Draft deleted.', 'id' => $id, 'redirect' => '/admin/erp/accounting'];
        });
    }

    public function reverseForm(string $id): void
    {
        $this->requirePermission('erp.accounting.post');
        $journal = $this->find('erp_journals', $id);
        $this->renderPartial('modules/erp-accounting/admin/_reverse_form', [
            'journal' => $journal, 'date' => max($journal['entry_date'], date('Y-m-d')), 'action' => $this->baseUrl . "/admin/erp/accounting/journals/{$id}/reverse",
        ]);
    }

    public function reverse(string $id): void
    {
        $this->act('erp.accounting.post', 'erp.journal.reverse', function (Connection $db) use ($id): array {
            $journal = Model::on($db, 'erp_journals')->where('id', $id)->get(1);
            if ($journal && !in_array($journal['source_type'], self::OWN_SOURCES, true)) {
                throw new \DomainException('This journal belongs to a document. Correct the document instead.');
            }
            $reason   = $this->text('reason', 150);
            $reversal = Ledger::reverse($db, $id, $this->text('date'), $reason);

            return ['message' => 'The journal is reversed.', 'id' => $id, 'details' => ['reason' => $reason], 'redirect' => "/admin/erp/accounting/journals/{$reversal}"];
        });
    }

    private function lines(string $journalId): array
    {
        return $this->db('erp_journal_lines')
            ->select('erp_journal_lines.*, erp_accounts.code AS account_code, erp_accounts.name AS account_name, erp_contacts.name AS contact_name')
            ->join('erp_accounts', 'erp_accounts.id = erp_journal_lines.account_id', 'INNER')
            ->join('erp_contacts', 'erp_contacts.id = erp_journal_lines.contact_id', 'LEFT')
            ->where('erp_journal_lines.journal_id', $journalId)->orderBy('erp_journal_lines.position', 'ASC')->get() ?: [];
    }

    /** One list per column arrives; turn them into rows and read the amounts. */
    private function postedLines(): array
    {
        $columns = [];
        foreach (self::LINE_FIELDS as $field) {
            $columns[$field] = array_values((array) $this->input->post($field, false));
        }
        $lines = [];
        foreach (array_keys($columns['account_id']) as $i) {
            $line = array_map(static fn(array $column): string => is_string($column[$i] ?? null) ? trim($column[$i]) : '', $columns);
            foreach (['debit', 'credit'] as $side) {
                $line[$side] = $line[$side] === '' ? '0' : Money::parse($line[$side]);
            }
            // Not "description": a field of that name exists for the whole journal
            $lines[] = ['description' => $line['note']] + $line;
        }

        return $lines;
    }
}
