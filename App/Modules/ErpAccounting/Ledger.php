<?php

declare(strict_types=1);

namespace App\Modules\ErpAccounting;

use App\CMS\Auth;
use App\CMS\Hooks;
use App\Modules\ErpCore\Company;
use App\Modules\ErpCore\Money;
use App\Modules\ErpCore\Period;
use App\Modules\ErpCore\Sequence;
use App\Modules\ErpCore\Tx;
use Core\Database\Connection;
use Core\Model;

/**
 * The only way into the books.
 *
 * A journal is a draft until it is posted. A posted one never changes, which the
 * database enforces too; a mistake is corrected with reverse(). Lines on receivable
 * and payable accounts are open items: settle() matches a payment with an invoice.
 */
final class Ledger
{
    public const SEQUENCE = 'journal';

    /** Journals people write themselves. The others belong to a document of a module, which checks its contact on its own. */
    public const OWN_SOURCES = ['manual', 'cash'];

    private const MAX_LINES = 500;

    /**
     * Write a journal and post it, in the transaction of the document it belongs to.
     *
     * @param array{date: string, description: string, reference?: string, source_type?: string, source_id?: string, kind?: string, source_url?: string} $entry
     *        One source and kind can be posted once, so a document cannot be booked twice.
     * @param list<array{account_id: string, debit?: string, credit?: string, description?: string, contact_id?: ?string, due_on?: ?string}> $lines
     *        Lines without an amount are left out.
     * @return string The journal's id
     * @throws \DomainException The message is meant for the user
     */
    public static function post(Connection $db, array $entry, array $lines): string
    {
        $id = self::saveDraft($db, null, $entry, $lines);
        self::postDraft($db, $id);

        return $id;
    }

    /** Create a draft, or replace the content of one. It does not have to balance yet. */
    public static function saveDraft(Connection $db, ?string $id, array $entry, array $lines): string
    {
        Tx::require($db);
        Period::checkDate($entry['date']);
        if (trim($entry['description']) === '') {
            throw new \DomainException('The description is required.');
        }
        $lines = self::checkLines($db, $lines, isset($entry['reversal_of']), in_array($entry['source_type'] ?? 'manual', self::OWN_SOURCES, true));
        $data  = [
            'entry_date' => $entry['date'], 'description' => mb_substr($entry['description'], 0, 255), 'reference' => mb_substr($entry['reference'] ?? '', 0, 100),
            'total' => Money::add(...array_column($lines, 'debit')),
        ];

        if ($id === null) {
            $id = (string) Model::on($db, 'erp_journals')->save($data + [
                'status' => 'draft', 'source_type' => $entry['source_type'] ?? 'manual', 'source_id' => $entry['source_id'] ?? null,
                'kind' => $entry['kind'] ?? 'entry', 'source_url' => $entry['source_url'] ?? '', 'reversal_of' => $entry['reversal_of'] ?? null,
            ]);
        } else {
            self::lockDraft($db, $id);
            Model::on($db, 'erp_journals')->where('id', $id)->update($data);
            Model::on($db, 'erp_journal_lines')->where('journal_id', $id)->delete();
        }
        foreach ($lines as $position => $line) {
            Model::on($db, 'erp_journal_lines')->save($line + ['journal_id' => $id, 'position' => $position + 1]);
        }

        return $id;
    }

    /** Post a draft: from now on it counts and cannot change. @return string Its number */
    public static function postDraft(Connection $db, string $id): string
    {
        Tx::require($db);
        $journal = self::lockDraft($db, $id);
        $lines   = Model::on($db, 'erp_journal_lines')->where('journal_id', $id)->get() ?: [];
        $debit   = Money::add(...array_column($lines, 'debit'));
        $credit  = Money::add(...array_column($lines, 'credit'));
        if (count($lines) < 2) {
            throw new \DomainException('A journal needs at least two lines with an amount.');
        }
        if (Money::cmp($debit, $credit) !== 0) {
            throw new \DomainException('Debit and credit differ by ' . Money::withSymbol(ltrim(Money::sub($debit, $credit), '-')) . '.');
        }
        self::checkLines($db, $lines, $journal['reversal_of'] !== null, in_array($journal['source_type'], self::OWN_SOURCES, true)); // an account may have been deactivated since

        Period::assertOpen($db, $journal['entry_date']);
        Company::lockCurrency($db);
        $number = Sequence::next($db, self::SEQUENCE, $journal['entry_date']);
        Tx::advance($db, 'erp_journals', $id, 'draft', 'posted', [
            'number' => $number, 'total' => $debit, 'posted_at' => date('Y-m-d H:i:s'), 'posted_by' => Auth::id(),
        ]);

        return $number;
    }

    public static function deleteDraft(Connection $db, string $id): void
    {
        Tx::require($db);
        self::lockDraft($db, $id);
        Model::on($db, 'erp_journals')->where('id', $id)->delete();
    }

    /**
     * Undo a posted journal with an opposite one. Open items it had settled are open again.
     *
     * @return string Id of the new journal
     * @throws \DomainException The message is meant for the user
     */
    public static function reverse(Connection $db, string $id, string $date, string $reason): string
    {
        Tx::require($db);
        $journal = self::lock($db, $id);
        $error   = match (true) {
            $journal['status'] !== 'posted'   => 'Only a posted journal can be reversed. Delete the draft instead.',
            $journal['reversal_of'] !== null  => 'This is a reversal itself. Enter a new journal instead.',
            self::reversalOf($db, $id) !== null => 'This journal has already been reversed.',
            trim($reason) === ''              => 'Say why the journal is reversed.',
            default => null,
        };
        if ($error !== null) {
            throw new \DomainException($error);
        }
        Period::checkDate($date);
        if ($date < $journal['entry_date']) {
            throw new \DomainException('The reversal cannot be dated before the journal.');
        }

        $db->query('SELECT l.*, a.category FROM erp_journal_lines l JOIN erp_accounts a ON a.id = l.account_id WHERE l.journal_id = :id ORDER BY l.id FOR UPDATE OF l');
        $db->arrayBind([':id' => $id]);
        $lines = array_column($db->resultSet(), null, 'position');
        ksort($lines);
        $new = self::saveDraft($db, null, [
            'date' => $date, 'description' => "Reversal of {$journal['number']}: {$reason}", 'reference' => $journal['reference'], 'reversal_of' => $id,
            'source_type' => $journal['source_type'], 'source_id' => $journal['source_id'], 'kind' => $journal['kind'] . '-reversal', 'source_url' => $journal['source_url'],
        ], array_values(array_map(static fn(array $line): array => ['debit' => $line['credit'], 'credit' => $line['debit']] + $line, $lines)));
        self::postDraft($db, $new);

        $opposite = array_column(Model::on($db, 'erp_journal_lines')->where('journal_id', $new)->get(), 'id', 'position');
        foreach ($lines as $position => $line) {
            if (!in_array($line['category'], Accounts::CONTROL, true)) {
                continue;
            }
            // What it had settled counts until the reversal, never afterwards
            $db->query('UPDATE erp_settlements SET ended_on = GREATEST(settled_on, :date), updated_at = :now WHERE ended_on IS NULL AND (debit_line_id = :d OR credit_line_id = :c)');
            $db->arrayBind([':date' => $date, ':now' => date('Y-m-d H:i:s'), ':d' => $line['id'], ':c' => $line['id']]);
            $db->execute();
            $isDebit = Money::cmp($line['debit'], '0') > 0;
            self::settle($db, $isDebit ? $line['id'] : $opposite[$position], $isDebit ? $opposite[$position] : $line['id']);
        }

        return $new;
    }

    /** The journal that reversed this one, or null. */
    public static function reversalOf(Connection $db, string $id): ?array
    {
        return Model::on($db, 'erp_journals')->where('reversal_of', $id)->get(1) ?: null;
    }

    // -- Open items --------------------------------------------------------------

    /**
     * Match a debit line with a credit line of the same account and contact, such as an
     * invoice with its payment. Without an amount, as much as both have left.
     *
     * @throws \DomainException The message is meant for the user
     */
    public static function settle(Connection $db, string $debitLineId, string $creditLineId, ?string $amount = null): void
    {
        Tx::require($db);
        $db->query("SELECT l.*, j.entry_date, j.status, a.category FROM erp_journal_lines l
                    JOIN erp_journals j ON j.id = l.journal_id JOIN erp_accounts a ON a.id = l.account_id
                    WHERE l.id IN (:debit, :credit) ORDER BY l.id FOR UPDATE OF l"); // always in this order, so two people cannot block each other
        $db->arrayBind([':debit' => $debitLineId, ':credit' => $creditLineId]);
        $lines  = array_column($db->resultSet() ?: [], null, 'id');
        $debit  = $lines[$debitLineId] ?? null;
        $credit = $lines[$creditLineId] ?? null;
        if (!$debit || !$credit || $debit['status'] !== 'posted' || $credit['status'] !== 'posted' || !in_array($debit['category'], Accounts::CONTROL, true)
            || Money::isZero($debit['debit']) || Money::isZero($credit['credit'])) {
            throw new \DomainException('These two items cannot be matched.');
        }
        if ($debit['account_id'] !== $credit['account_id'] || $debit['contact_id'] !== $credit['contact_id']) {
            throw new \DomainException('Only items of the same contact and account can be matched.');
        }

        $openDebit  = Money::sub($debit['debit'], self::settled($db, $debitLineId));
        $openCredit = Money::sub($credit['credit'], self::settled($db, $creditLineId));
        $most       = Money::cmp($openDebit, $openCredit) < 0 ? $openDebit : $openCredit;
        $amount   ??= $most;
        if (Money::cmp($amount, '0') <= 0 || Money::cmp($amount, $most) > 0) {
            throw new \DomainException(Money::isZero($most) ? 'One of these items is already settled.' : 'The amount has to be between zero and ' . Money::withSymbol($most) . '.');
        }
        self::checkPrecision($amount);
        Model::on($db, 'erp_settlements')->save([
            'debit_line_id' => $debitLineId, 'credit_line_id' => $creditLineId, 'amount' => $amount, 'settled_on' => max($debit['entry_date'], $credit['entry_date']),
        ]);
        Tx::afterCommit(static fn() => Hooks::dispatch('erp.items.matched', ['line_ids' => [$debitLineId, $creditLineId]]));
    }

    /** Match everything a contact paid with the oldest open items. @return int Number of matches */
    public static function settleOldest(Connection $db, string $contactId, string $category): int
    {
        Tx::require($db);
        $items = [];
        foreach (Reports::openItems($db, $category, null, $contactId) as $item) {
            $items[$item['account_id']][Money::cmp($item['debit'], '0') > 0 ? 'debit' : 'credit'][] = [$item['id'], ltrim($item['open'], '-')];
        }

        $matches = 0;
        foreach ($items as $sides) {
            $debits  = $sides['debit'] ?? [];
            $credits = $sides['credit'] ?? [];
            while ($debits !== [] && $credits !== []) {
                $amount = Money::cmp($debits[0][1], $credits[0][1]) < 0 ? $debits[0][1] : $credits[0][1];
                self::settle($db, $debits[0][0], $credits[0][0], $amount);
                $matches++;
                $debits[0][1]  = Money::sub($debits[0][1], $amount);
                $credits[0][1] = Money::sub($credits[0][1], $amount);
                foreach (['debits', 'credits'] as $side) {
                    if (Money::isZero($$side[0][1])) {
                        array_shift($$side);
                    }
                }
            }
        }

        return $matches;
    }

    /** Take a match apart again. */
    public static function unsettle(Connection $db, string $settlementId): void
    {
        Tx::require($db);
        $db->query('SELECT s.id, s.ended_on, d.journal_id AS debit_journal, c.journal_id AS credit_journal, dj.reversal_of AS debit_reverses, cj.reversal_of AS credit_reverses
                    FROM erp_settlements s
                    JOIN erp_journal_lines d ON d.id = s.debit_line_id JOIN erp_journals dj ON dj.id = d.journal_id
                    JOIN erp_journal_lines c ON c.id = s.credit_line_id JOIN erp_journals cj ON cj.id = c.journal_id
                    WHERE s.id = :id FOR UPDATE OF s');
        $db->arrayBind([':id' => $settlementId]);
        $match = $db->single();
        if (!$match || $match['ended_on'] !== null) {
            throw new \DomainException('This match no longer exists.');
        }
        if ($match['debit_reverses'] === $match['credit_journal'] || $match['credit_reverses'] === $match['debit_journal']) {
            throw new \DomainException('A journal stays matched with its reversal.');
        }
        Model::on($db, 'erp_settlements')->where('id', $settlementId)->delete();
    }

    private static function settled(Connection $db, string $lineId): string
    {
        $db->query('SELECT COALESCE(SUM(amount), 0) AS amount FROM erp_settlements WHERE ended_on IS NULL AND (debit_line_id = :d OR credit_line_id = :c)');
        $db->arrayBind([':d' => $lineId, ':c' => $lineId]);

        return (string) $db->single()['amount'];
    }

    // -- Checks ------------------------------------------------------------------

    /**
     * Drop lines without an amount and check the others.
     *
     * @param bool $isReversal A reversal has to work even when an account or contact was retired since
     * @param bool $isOwn Whether somebody writes it by hand; a document may still name a contact that is in the trash
     * @return list<array{account_id: string, debit: string, credit: string, description: string, contact_id: ?string, due_on: ?string}>
     */
    private static function checkLines(Connection $db, array $lines, bool $isReversal, bool $isOwn): array
    {
        $checked = [];
        foreach ($lines as $line) {
            $line = [
                'account_id' => (string) ($line['account_id'] ?? ''), 'debit' => Money::add((string) ($line['debit'] ?? '0')), 'credit' => Money::add((string) ($line['credit'] ?? '0')),
                'description' => mb_substr((string) ($line['description'] ?? ''), 0, 255), 'contact_id' => ($line['contact_id'] ?? '') ?: null, 'due_on' => ($line['due_on'] ?? '') ?: null,
            ];
            if (!Money::isZero($line['debit']) || !Money::isZero($line['credit'])) {
                $checked[] = $line;
            }
        }
        if (count($checked) > self::MAX_LINES) {
            throw new \DomainException('A journal can have at most ' . self::MAX_LINES . ' lines.');
        }

        $accounts = self::rows($db, 'erp_accounts', array_column($checked, 'account_id'));
        $contacts = self::rows($db, 'erp_contacts', array_filter(array_column($checked, 'contact_id')));
        foreach ($checked as $i => $line) {
            $account = $accounts[$line['account_id']] ?? null;
            $contact = $contacts[$line['contact_id'] ?? ''] ?? null;
            $error   = match (true) {
                $account === null => 'choose an account.',
                !$account['is_active'] && !$isReversal => "the account \"{$account['name']}\" is no longer active.",
                Money::cmp($line['debit'], '0') < 0 || Money::cmp($line['credit'], '0') < 0 => 'amounts cannot be negative. Use the other side instead.',
                !Money::isZero($line['debit']) && !Money::isZero($line['credit']) => 'enter either a debit or a credit.',
                in_array($account['category'], Accounts::CONTROL, true) && $line['contact_id'] === null => "the account \"{$account['name']}\" needs a contact.",
                $line['contact_id'] !== null && ($contact === null || ($contact['deleted_at'] !== null && !$isReversal && $isOwn)) => 'this contact no longer exists.',
                default => null,
            };
            if ($error !== null) {
                throw new \DomainException('Line ' . ($i + 1) . ': ' . $error);
            }
            self::checkPrecision($line['debit']);
            self::checkPrecision($line['credit']);
            if ($line['due_on'] !== null) {
                Period::checkDate($line['due_on']);
            }
        }

        return $checked;
    }

    private static function checkPrecision(string $amount): void
    {
        if (Money::cmp($amount, Money::toCurrency($amount)) !== 0) {
            throw new \DomainException(Money::plain($amount) . ' has more decimals than the currency.');
        }
    }

    /** @return array<string, array> Id => row */
    private static function rows(Connection $db, string $table, array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids, static fn(string $id): bool => preg_match('/^[a-f0-9\-]{36}$/D', $id) === 1)));

        return $ids === [] ? [] : array_column(Model::on($db, $table)->whereIn(['id' => $ids])->get() ?: [], null, 'id');
    }

    private static function lock(Connection $db, string $id): array
    {
        $db->query('SELECT * FROM erp_journals WHERE id = :id FOR UPDATE');
        $db->arrayBind([':id' => $id]);

        return $db->single() ?: throw new \DomainException('This journal no longer exists.');
    }

    private static function lockDraft(Connection $db, string $id): array
    {
        $journal = self::lock($db, $id);
        if ($journal['status'] !== 'draft') {
            throw new \DomainException('This journal has already been posted. Reverse it instead.');
        }

        return $journal;
    }
}
