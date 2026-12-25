<?php

declare(strict_types=1);

namespace App\Modules\ErpInventory\Controllers\Admin;

use App\CMS\Auth;
use App\Modules\ErpAccounting\Accounts;
use App\Modules\ErpCore\Company;
use App\Modules\ErpCore\Controllers\Admin\ErpController;
use App\Modules\ErpCore\Money;
use App\Modules\ErpInventory\Documents;
use Core\Database\Connection;
use Core\Model;

/** Goods in, goods out, transfers and counts. */
class DocumentsController extends ErpController
{
    protected string $module = 'erp-inventory';

    private const PER_PAGE = 30;

    public function index(): void
    {
        $this->requirePermission('erp.inventory.view');
        $kind  = isset(Documents::KINDS[$this->query('kind')]) ? $this->query('kind') : '';
        $query = function (string $kind): Model {
            $query = $this->db('erp_stock_documents');

            return $kind === '' ? $query : $query->where('erp_stock_documents.kind', $kind);
        };
        $counts = ['' => (int) $query('')->totalRows()];
        foreach (array_keys(Documents::KINDS) as $key) {
            $counts[$key] = (int) $query($key)->totalRows();
        }
        $pages = max(1, (int) ceil($counts[$kind] / self::PER_PAGE));
        $page  = min($pages, max(1, (int) $this->query('page')));

        $this->adminRender('modules/erp-inventory/admin/documents', [
            'documents' => $query($kind)->select('erp_stock_documents.*, w.name AS warehouse_name, t.name AS to_warehouse_name')
                ->join('erp_warehouses w', 'w.id = erp_stock_documents.warehouse_id', 'INNER')->join('erp_warehouses t', 't.id = erp_stock_documents.to_warehouse_id', 'LEFT')
                ->orderBy('erp_stock_documents.document_date', 'DESC')->orderBy('erp_stock_documents.created_at', 'DESC')->limitOffset(self::PER_PAGE, ($page - 1) * self::PER_PAGE)->get() ?: [],
            'kind' => $kind, 'counts' => $counts, 'total' => $counts[$kind], 'page' => $page, 'pages' => $pages,
        ], 'Stock Movements', 'erp-inventory.documents');
    }

    public function show(string $id): void
    {
        $this->requirePermission('erp.inventory.view');
        $document = $this->db('erp_stock_documents')
            ->select('erp_stock_documents.*, w.name AS warehouse_name, t.name AS to_warehouse_name, a.code AS account_code, a.name AS account_name, users.name AS posted_by_name')
            ->join('erp_warehouses w', 'w.id = erp_stock_documents.warehouse_id', 'INNER')->join('erp_warehouses t', 't.id = erp_stock_documents.to_warehouse_id', 'LEFT')
            ->join('erp_accounts a', 'a.id = erp_stock_documents.account_id', 'LEFT')->join('users', 'users.id = erp_stock_documents.posted_by', 'LEFT')
            ->where('erp_stock_documents.id', $id)->get(1);
        if (!$document) {
            $this->flash('error', 'This document no longer exists.');
            $this->redirect($this->baseUrl . '/admin/erp/inventory/documents');
        }

        $this->adminRender('modules/erp-inventory/admin/document', [
            'document' => $document, 'lines' => $this->lines($id), 'kindLabel' => Documents::KINDS[$document['kind']][0],
        ], $document['number'] ?? 'Draft', 'erp-inventory.documents');
    }

    public function form(string $kind): void
    {
        $this->requirePermission('erp.inventory.draft');
        $this->renderForm(['kind' => $kind, 'document_date' => date('Y-m-d')], [], "/new/{$kind}");
    }

    public function editForm(string $id): void
    {
        $this->requirePermission('erp.inventory.draft');
        $this->renderForm($this->find('erp_stock_documents', $id), $this->lines($id), "/{$id}/update");
    }

    private function renderForm(array $document, array $lines, string $action): void
    {
        $orm      = new Model('erp_accounts');
        $accounts = in_array($document['kind'], ['receipt', 'issue'], true)
            ? array_filter($orm->select('id, code, name, category')->where('is_active', 1)->orderBy('code', 'ASC')->get() ?: [], static fn(array $a): bool => !in_array($a['category'], Accounts::CONTROL, true)) : [];
        $this->renderPartial('modules/erp-inventory/admin/_document_form', [
            'document'   => $document,
            'lines'      => $lines, 'accounts' => $accounts, 'company' => Company::current(),
            'warehouses' => $this->db('erp_warehouses')->where('is_active', 1)->orderBy('code', 'ASC')->get() ?: [],
            'categories' => $document['kind'] === 'count' && !isset($document['id']) ? ($this->db('erp_product_categories')->orderBy('name', 'ASC')->get() ?: []) : [],
            'action'     => $this->baseUrl . '/admin/erp/inventory/documents' . $action,
        ]);
    }

    public function store(string $kind): void
    {
        $this->act('erp.inventory.draft', 'erp.stock.draft', function (Connection $db) use ($kind): array {
            $id = $kind === 'count' && $this->text('fill') === '1'
                ? Documents::startCount($db, $this->header(), $this->text('category_id'))
                : Documents::saveDraft($db, null, ['kind' => $kind] + $this->header(), $this->postedLines());

            return ['message' => 'Draft saved. Stock changes once it is posted.', 'id' => $id, 'details' => ['kind' => $kind], 'redirect' => "/admin/erp/inventory/documents/{$id}"];
        });
    }

    public function update(string $id): void
    {
        $this->act('erp.inventory.draft', 'erp.stock.draft', function (Connection $db) use ($id): array {
            Documents::saveDraft($db, $id, $this->header(), $this->postedLines());

            return ['message' => 'Draft saved.', 'id' => $id, 'redirect' => "/admin/erp/inventory/documents/{$id}"];
        });
    }

    public function post(string $id): void
    {
        $this->act('erp.inventory.post', 'erp.stock.post', static function (Connection $db) use ($id): array {
            $number = Documents::post($db, $id);

            return ['message' => "Posted as {$number}.", 'id' => $id, 'details' => ['number' => $number]];
        });
    }

    public function delete(string $id): void
    {
        $this->act('erp.inventory.draft', 'erp.stock.delete', static function (Connection $db) use ($id): array {
            Documents::deleteDraft($db, $id);

            return ['message' => 'Draft deleted.', 'id' => $id, 'redirect' => '/admin/erp/inventory/documents'];
        });
    }

    public function reverseForm(string $id): void
    {
        $this->requirePermission('erp.inventory.post');
        $document = $this->find('erp_stock_documents', $id);
        $this->renderPartial('modules/erp-inventory/admin/_reverse_form', [
            'document' => $document, 'date' => max($document['document_date'], date('Y-m-d')), 'action' => $this->baseUrl . "/admin/erp/inventory/documents/{$id}/reverse",
        ]);
    }

    public function reverse(string $id): void
    {
        $this->act('erp.inventory.post', 'erp.stock.reverse', function (Connection $db) use ($id): array {
            $reason = $this->text('reason', 150);
            Documents::reverse($db, $id, $this->text('date'), $reason);

            return ['message' => 'The document is reversed.', 'id' => $id, 'details' => ['reason' => $reason], 'redirect' => "/admin/erp/inventory/documents/{$id}"];
        });
    }

    private function header(): array
    {
        return ['date' => $this->text('date'), 'warehouse_id' => $this->text('warehouse_id'), 'to_warehouse_id' => $this->text('to_warehouse_id'), 'account_id' => $this->text('account_id'), 'note' => $this->text('note')];
    }

    /** The rows of the form, without those left empty. */
    private function postedLines(): array
    {
        $rows = array_filter($this->rows(['product_id', 'quantity', 'unit_cost', 'line_note']), static fn(array $row): bool => implode('', $row) !== '');

        return array_map(static fn(array $row): array => [
            'product_id' => $row['product_id'], 'quantity' => $row['quantity'] === '' ? null : Money::parse($row['quantity']),
            'unit_cost' => $row['unit_cost'] === '' ? null : Money::parse($row['unit_cost']), 'note' => $row['line_note'],
        ], array_values($rows));
    }

    private function lines(string $documentId): array
    {
        return $this->db('erp_stock_document_lines')
            ->select('erp_stock_document_lines.*, erp_products.code AS product_code, erp_products.name AS product_name, erp_units.code AS unit')
            ->join('erp_products', 'erp_products.id = erp_stock_document_lines.product_id', 'INNER')->join('erp_units', 'erp_units.id = erp_products.unit_id', 'INNER')
            ->where('erp_stock_document_lines.document_id', $documentId)->orderBy('erp_stock_document_lines.position', 'ASC')->get() ?: [];
    }
}
