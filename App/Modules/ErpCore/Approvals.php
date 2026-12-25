<?php

declare(strict_types=1);

namespace App\Modules\ErpCore;

use App\CMS\ModuleLoader;
use Core\Database\Connection;
use Core\Model;

/**
 * Sign-off by a second person before a document takes effect.
 *
 * A module declares what can need approval in module.json:
 *
 *   "approvals": { "purchase-order": {
 *     "label": "Purchase orders", "permission": "erp.purchasing.approve", "decided": "Orders::approvalDecided"
 *   } }
 *
 * ("always": true when every document needs it, whatever its amount)
 * and calls isNeeded() and request() when the document is submitted. The handler
 * receives (Connection $db, array $approval, bool $approved) within the transaction
 * that records the decision: if it throws, the decision is undone too.
 */
final class Approvals
{
    /** @return array<string, array{module: string, label: string, permission: string, decided: string}> */
    public static function types(?callable $can = null): array
    {
        $types = [];
        foreach (ModuleLoader::manifests() as $slug => $manifest) {
            foreach ((array) ($manifest['approvals'] ?? []) as $type => $declared) {
                if ($can === null || $can($declared['permission'])) {
                    $types[(string) $type] = $declared + ['module' => $slug];
                }
            }
        }

        return $types;
    }

    /** Whether a document of this type and amount has to be approved. Without a rule, none has to. */
    public static function isNeeded(Connection $db, string $type, string $amount = '0'): bool
    {
        $rule = self::rule($db, $type);

        return $rule !== null && $rule['min_amount'] !== null && Money::cmp($amount, (string) $rule['min_amount']) >= 0;
    }

    /**
     * Ask for a decision. A document can have one open request.
     *
     * @param array{document_id: string, title: string, url: string, amount?: ?string} $document "url" is the admin path, e.g. /admin/erp/purchasing/{id}
     */
    public static function request(Connection $db, string $type, array $document, ?string $userId): string
    {
        Tx::require($db);
        if (Model::on($db, 'erp_approvals')->select('id')->where('type', $type)->where('document_id', $document['document_id'])->where('status', 'pending')->get(1)) {
            throw new \DomainException('Approval has already been requested.');
        }

        return (string) Model::on($db, 'erp_approvals')->save($document + ['type' => $type, 'status' => 'pending', 'requested_by' => $userId]);
    }

    /** Withdraw the open request, for example because the document went back to draft. */
    public static function withdraw(Connection $db, string $type, string $documentId): void
    {
        Tx::require($db);
        Model::on($db, 'erp_approvals')->where('type', $type)->where('document_id', $documentId)->where('status', 'pending')
            ->update(['status' => 'withdrawn']);
    }

    /**
     * Record a decision and let the document's module act on it.
     *
     * @param  callable(string): bool $can Permission check of the person deciding
     * @return array The request, with "after": what its handler returned to be called once everything is saved, or null
     * @throws \DomainException The message is meant for the user
     */
    public static function decide(Connection $db, string $id, bool $approve, string $note, ?string $userId, callable $can): array
    {
        Tx::require($db);
        $approval = Model::on($db, 'erp_approvals')->where('id', $id)->get(1);
        $type     = $approval ? self::types()[$approval['type']] ?? null : null;
        if ($type === null) {
            throw new \DomainException('This request no longer exists, or its module is disabled.');
        }
        if (!$can($type['permission'])) {
            throw new \DomainException('You are not allowed to decide on this.');
        }
        if ($approve && $approval['requested_by'] !== null && $approval['requested_by'] === $userId && empty(self::rule($db, $approval['type'])['allow_self'])) {
            throw new \DomainException('Someone other than the person who asked has to approve this.');
        }
        if (!$approve && $note === '') {
            throw new \DomainException('Say why, so the person who asked knows what to change.');
        }

        Tx::advance($db, 'erp_approvals', $id, 'pending', $approve ? 'approved' : 'rejected', [
            'decided_by' => $userId, 'decided_at' => date('Y-m-d H:i:s'), 'note' => $note,
        ]);
        $after = ModuleLoader::handler($type['module'], $type['decided'])($db, $approval, $approve);

        return $approval + ['after' => $after];
    }

    /** What waits for someone with these permissions, oldest first. @return list<array> */
    public static function pending(callable $can, int $limit = 50): array
    {
        $types = array_keys(self::types($can));

        return $types === [] ? [] : ((new Model('erp_approvals'))
            ->select('erp_approvals.*, users.name AS requested_by_name')
            ->join('users', 'users.id = erp_approvals.requested_by', 'LEFT')
            ->where('erp_approvals.status', 'pending')->whereIn(['erp_approvals.type' => $types])
            ->orderBy('erp_approvals.created_at', 'ASC')->limitOffset($limit)->get() ?: []);
    }

    /** @param ?string $minAmount Smallest amount that needs approval; null switches it off */
    public static function setRule(Connection $db, string $type, ?string $minAmount, bool $allowSelf): void
    {
        if (!isset(self::types()[$type])) {
            throw new \DomainException('Unknown document type.');
        }
        if ($minAmount !== null && Money::cmp($minAmount, '0') < 0) {
            throw new \DomainException('The amount cannot be negative.');
        }
        $db->query('INSERT INTO erp_approval_rules (type, min_amount, allow_self, created_at, updated_at) VALUES (:type, :min, :self, :now, :now2)
                    ON CONFLICT (type) DO UPDATE SET min_amount = EXCLUDED.min_amount, allow_self = EXCLUDED.allow_self, updated_at = EXCLUDED.updated_at');
        $db->arrayBind([':type' => $type, ':min' => $minAmount, ':self' => $allowSelf ? 1 : 0, ':now' => date('Y-m-d H:i:s'), ':now2' => date('Y-m-d H:i:s')]);
        $db->execute();
    }

    public static function rule(Connection $db, string $type): ?array
    {
        return Model::on($db, 'erp_approval_rules')->where('type', $type)->get(1) ?: null;
    }
}
