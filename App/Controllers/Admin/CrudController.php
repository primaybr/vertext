<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\CMS\Auth;
use App\CMS\Csv;
use App\CMS\DbError;
use App\CMS\Slug;
use App\CMS\Tx;

/** Base of admin controllers that save records through forms in a modal. Set $module to the slug, for the audit log. */
abstract class CrudController extends BaseController
{
    private const MAX_CSV = 5 * 1024 * 1024;

    /**
     * Handle a POST action: check permission and token, run $work in one transaction,
     * write the audit log, and answer with JSON.
     *
     * $work receives the connection and returns "message", and optionally "id", "details"
     * for the audit log, "redirect", "data" for the answer, and "after", which runs once everything is saved. Throw \DomainException to refuse with a message.
     *
     * @param callable(\Core\Database\Connection): array{message: string, id?: string, details?: array, redirect?: string, data?: array, after?: callable} $work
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
        $this->json(['success' => true, 'message' => $done['message']] + ($done['data'] ?? []) + (isset($done['redirect']) ? ['redirect' => $this->baseUrl . $done['redirect']] : []));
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

    /** A posted list of texts, such as checkboxes named "x[]", or null when there is none. @return list<string>|null */
    protected function list(string $field): ?array
    {
        $values = $this->input->post($field, false);

        return is_array($values) ? array_values(array_map(static fn(string $value): string => trim(mb_scrub($value)), array_filter($values, is_string(...)))) : null;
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

    /** The content of the file uploaded as "csv". @throws \DomainException The message is meant for the user */
    protected function uploadedCsv(): string
    {
        $file = $_FILES['csv'] ?? null;
        if (!is_array($file) || $file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            throw new \DomainException('Choose a CSV file.');
        }
        if ($file['size'] > self::MAX_CSV) {
            throw new \DomainException('The file can have at most 5 MB.');
        }

        return (string) file_get_contents($file['tmp_name']);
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
     *        "type" is that of an input, or textarea, select, check (one box, value 1), checks (a list of boxes),
     *        images (from the media library, with their previews by id as value; posts a list of ids) or heading (label only)
     */
    protected function ask(string $action, array $fields, string $submit = 'Save', string $intro = ''): never
    {
        $this->renderPartial('admin/_form', ['action' => $this->baseUrl . $action, 'fields' => $fields, 'submit' => $submit, 'intro' => $intro]);
        exit;
    }

    /** Page numbers for a list. @return array{total: int, page: int, pages: int, offset: int} */
    protected function pager(int $total, int $perPage): array
    {
        $pages = max(1, (int) ceil($total / $perPage));
        $page  = min($pages, max(1, (int) $this->query('page')));

        return ['total' => $total, 'page' => $page, 'pages' => $pages, 'offset' => ($page - 1) * $perPage];
    }

    /** A posted code, in capitals: letters, digits, dots, dashes and underscores. */
    protected function code(string $field, int $max = 20): string
    {
        return Slug::code($this->text($field, $max));
    }
}
