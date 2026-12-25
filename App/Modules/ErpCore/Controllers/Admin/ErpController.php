<?php

declare(strict_types=1);

namespace App\Modules\ErpCore\Controllers\Admin;

use App\CMS\Auth;
use App\CMS\Csv;
use App\CMS\DbError;
use App\CMS\ModuleLoader;
use App\Controllers\Admin\BaseController;
use App\Modules\ErpCore\Company;
use App\Modules\ErpCore\Tx;

/** Base of all ERP admin controllers. */
abstract class ErpController extends BaseController
{
    protected string $module = 'erp-core';

    /**
     * Handle a POST action: check permission and token, run $work in one transaction,
     * write the audit log, and answer with JSON.
     *
     * $work receives the connection and returns "message", and optionally "id", "details"
     * for the audit log, "redirect", and "after", which runs once everything is saved. Throw \DomainException to refuse with a message.
     *
     * @param callable(\Core\Database\Connection): array{message: string, id?: string, details?: array, redirect?: string, after?: callable} $work
     */
    protected function act(string $permission, string $action, callable $work): never
    {
        if (!Auth::can($permission)) {
            $this->json(['success' => false, 'message' => 'You do not have permission to do this.'], 403);
        }
        if (!$this->csrf->validateToken($this->text('csrf_token'))) {
            $this->json(['success' => false, 'message' => 'Security token invalid. Reload the page and try again.'], 403);
        }

        try {
            $done = Tx::run($work);
        } catch (\DomainException $e) {
            $this->json(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            if (!DbError::isDuplicate($e)) {
                throw $e;
            }
            $this->json(['success' => false, 'message' => 'This code is already in use.'], 422);
        }

        Auth::audit($action, $this->module, $done['id'] ?? '', $done['details'] ?? []);
        if (isset($done['after'])) {
            $done['after']();
        }
        $this->json(['success' => true, 'message' => $done['message']] + (isset($done['redirect']) ? ['redirect' => $this->baseUrl . $done['redirect']] : []));
    }

    /**
     * A posted text field as typed, without surrounding spaces.
     *
     * @throws \DomainException When it is longer than $max characters
     */
    protected function text(string $field, int $max = 255): string
    {
        $value = $this->input->post($field, false);
        $value = is_string($value) ? trim($value) : '';
        if (mb_strlen($value) > $max) {
            throw new \DomainException(ucfirst(str_replace('_', ' ', $field)) . " can have at most {$max} characters.");
        }

        return $value;
    }

    /**
     * The rows of a vtx-lines table, which arrive as one list per column. End its form with
     * a hidden field "form_end": PHP silently drops fields beyond max_input_vars, and then it is missing.
     *
     * @param  list<string> $fields Names of the columns
     * @return list<array<string, string>> Trimmed text by column
     * @throws \DomainException When the form did not arrive completely
     */
    protected function rows(array $fields): array
    {
        if ($this->text('form_end') !== '1') {
            throw new \DomainException('This form has more lines than the server accepts. Split it, or raise max_input_vars in php.ini.');
        }
        $columns = [];
        foreach ($fields as $field) {
            $columns[$field] = array_values((array) $this->input->post($field, false));
        }

        return array_map(
            static fn(int $i): array => array_map(static fn(array $column): string => is_string($column[$i] ?? null) ? trim(mb_scrub($column[$i])) : '', $columns),
            array_keys($columns[$fields[0]])
        );
    }

    /** A trimmed text from the address, or '' when it is missing or not text. */
    protected function query(string $name): string
    {
        $value = $this->input->get($name, false);

        return is_string($value) ? trim(mb_scrub($value)) : '';
    }

    /** Send rows as a CSV file that is safe to open in a spreadsheet. */
    protected function csv(string $name, array $header, iterable $rows): never
    {
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $name . '.csv"');
        header('Cache-Control: no-store');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        Csv::put($out, $header);
        foreach ($rows as $row) {
            Csv::put($out, $row);
        }
        fclose($out);
        exit;
    }

    /** A record for a form, or a 404 answer when it does not exist or is in the trash. */
    protected function find(string $table, string $id): array
    {
        $row = $this->db($table)->where('id', $id)->whereNull('deleted_at')->get(1);
        if (!$row) {
            $this->json(['success' => false, 'message' => 'Not found.'], 404);
        }

        return $row;
    }

    /**
     * Answer with a form for a modal.
     *
     * @param string $action Admin path it is posted to
     * @param array<string, array{label: string, type?: string, value?: mixed, col?: string, options?: array, ajax?: string, rows?: int, help?: string, attrs?: array<string, string|int|bool>}> $fields
     *        "type" is that of an input, or textarea, select, check (one box, value 1) or checks (a list of boxes)
     */
    protected function ask(string $action, array $fields, string $submit = 'Save', string $intro = ''): never
    {
        $this->renderPartial('modules/erp-core/admin/_form', ['action' => $this->baseUrl . $action, 'fields' => $fields, 'submit' => $submit, 'intro' => $intro]);
        exit;
    }

    /** The form that asks for the date and reason of a reversal. $min is the date of the document. */
    protected function askReversal(string $text, string $min, string $action): void
    {
        $this->renderPartial('modules/erp-core/admin/_reverse_form', ['text' => $text, 'min' => $min, 'action' => $this->baseUrl . $action]);
    }

    /** Page numbers for a list. @return array{total: int, page: int, pages: int, offset: int} */
    protected function pager(int $total, int $perPage): array
    {
        $pages = max(1, (int) ceil($total / $perPage));
        $page  = min($pages, max(1, (int) $this->query('page')));

        return ['total' => $total, 'page' => $page, 'pages' => $pages, 'offset' => ($page - 1) * $perPage];
    }

    /**
     * Show a document on a page of its own, made for printing or saving as PDF.
     *
     * @param array{title: string, number: string, mark?: string, party_label: string, party: string, party_address: string, facts: array<string, string>,
     *              columns: array<string, bool>, rows: list<list<string>>, totals: array<string, string>, note: string, footer?: string, signatures?: list<string>} $document
     *        "columns" maps each label to whether it holds numbers
     */
    protected function printDocument(array $document): void
    {
        $version = ModuleLoader::manifests()['erp-core']['version'] ?? '';
        $this->render('modules/erp-core/admin/print', ['document' => $document, 'company' => Company::current(), 'version' => $version]);
    }

    /** A posted code, in capitals: letters, digits, dots, dashes and underscores. */
    protected function code(string $field, int $max = 20): string
    {
        $code = strtoupper($this->text($field, $max));
        if (preg_match('/^[A-Z0-9][A-Z0-9._-]*$/D', $code) !== 1) {
            throw new \DomainException('Use letters, digits, dots, dashes, or underscores for the code.');
        }

        return $code;
    }
}
