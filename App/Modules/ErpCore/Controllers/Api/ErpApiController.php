<?php

declare(strict_types=1);

namespace App\Modules\ErpCore\Controllers\Api;

use App\CMS\ClientIp;
use App\CMS\DbError;
use App\Controllers\Api\V1\ApiController;
use App\Modules\ErpCore\Money;
use App\Modules\ErpCore\Period;
use App\Modules\ErpCore\Tx;
use Core\Database\Connection;
use Core\Model;

/** Base of the ERP endpoints. Unlike the site's content, all of them need a key with a scope. */
abstract class ErpApiController extends ApiController
{
    /** An id in a route */
    public const ID = '([a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12})';

    private const MAX_BODY = 1024 * 1024;

    /**
     * Handle a writing request: check the scope, read the body, run $work in one transaction, and log it.
     *
     * $work receives the connection and the body, and returns the record's id. A \DomainException is answered
     * with 422 and its message, a value that is already taken with 409.
     *
     * @param list<string> $fields What the body may contain. Anything else is refused, so that a typing error is noticed
     * @param callable(Connection, array): string $work
     */
    protected function write(string $scope, string $action, string $resource, array $fields, callable $work): string
    {
        $this->requireScope($scope);
        $body = $this->body($fields);
        try {
            $id = Tx::run(static fn(Connection $db): string => $work($db, $body));
        } catch (\DomainException $e) {
            $this->fail(422, $e->getMessage());
        } catch (\Throwable $e) {
            if (DbError::isDuplicate($e)) {
                $this->fail(409, 'This code is already in use.');
            }
            error_log("API {$action}: {$e}");
            $this->fail(500, 'The request could not be carried out.');
        }
        (new Model('audit_logs'))->withoutTimestamps()->save([
            'user_id' => $this->apiKey['user_id'], 'action' => $action, 'resource_type' => $resource, 'resource_id' => $id,
            'details' => json_encode(['api_key' => $this->apiKey['name']]), 'ip_address' => ClientIp::get() ?: null, 'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? null,
        ]);

        return $id;
    }

    /** @return array<string, mixed> */
    private function body(array $fields): array
    {
        $raw  = (string) file_get_contents('php://input', false, null, 0, self::MAX_BODY + 1);
        $body = json_decode($raw, true, 8);
        if (strlen($raw) > self::MAX_BODY) {
            $this->fail(413, 'The body can have at most 1 MB.');
        }
        if (!is_array($body) || $body === [] || array_is_list($body)) {
            $this->fail(400, 'The body has to be a JSON object.');
        }
        try {
            self::onlyKnown($body, $fields);
        } catch (\DomainException $e) {
            $this->fail(422, $e->getMessage());
        }

        return $body;
    }

    /** @throws \DomainException When there is a field that is not in $fields */
    public static function onlyKnown(array $values, array $fields): void
    {
        $unknown = array_diff(array_keys($values), $fields);
        if ($unknown !== []) {
            throw new \DomainException('Unknown field "' . mb_substr((string) reset($unknown), 0, 60) . '". Possible are: ' . implode(', ', $fields) . '.');
        }
    }

    /** A text of the body without surrounding spaces; empty when it is missing. @throws \DomainException */
    public static function text(array $values, string $field, int $max = 255): string
    {
        $value = $values[$field] ?? '';
        if (!is_string($value) && !is_int($value)) {
            throw new \DomainException("\"{$field}\" has to be a text.");
        }
        $value = trim((string) $value);
        if (!mb_check_encoding($value, 'UTF-8') || str_contains($value, "\0") || mb_strlen($value) > $max) {
            throw new \DomainException("\"{$field}\" can have at most {$max} characters.");
        }

        return $value;
    }

    /** true or false. @throws \DomainException */
    public static function flag(array $values, string $field): bool
    {
        $value = $values[$field] ?? false;

        return is_bool($value) ? $value : throw new \DomainException("\"{$field}\" has to be true or false.");
    }

    /**
     * An amount or quantity, written with a decimal point whatever the company's own notation is.
     *
     * @return string As the user would have typed it, for the services that read typed numbers; empty when it is missing
     * @throws \DomainException
     */
    public static function number(array $values, string $field): string
    {
        $value = $values[$field] ?? '';
        $value = is_int($value) || is_float($value) || is_string($value) ? trim((string) $value) : '?';
        if ($value === '') {
            return '';
        }
        if (preg_match('/^-?\d{1,14}(\.\d{1,4})?$/D', $value) !== 1) {
            throw new \DomainException("\"{$field}\" has to be a number such as \"1234.5\", with at most four decimals.");
        }

        return Money::plain($value);
    }

    /** A filter of the address, or an empty text. */
    protected function filter(string $name, int $max = 100): string
    {
        $value = $_GET[$name] ?? '';

        return is_string($value) && mb_check_encoding($value, 'UTF-8') ? mb_substr(trim(str_replace("\0", '', $value)), 0, $max) : '';
    }

    /** A filter that can only be one of these values. */
    protected function choice(string $name, array $choices): string
    {
        $value = $this->filter($name);
        if ($value !== '' && !in_array($value, $choices, true)) {
            $this->fail(422, "\"{$name}\" can be: " . implode(', ', $choices) . '.');
        }

        return $value;
    }

    /** A filter that is a date or an id. */
    protected function checked(string $name, string $kind): string
    {
        $value = $this->filter($name);
        if ($value === '') {
            return '';
        }
        if ($kind === 'id' && !self::isId($value)) {
            $this->fail(422, "\"{$name}\" has to be an id.");
        }
        if ($kind === 'date') {
            try {
                Period::checkDate($value);
            } catch (\DomainException) {
                $this->fail(422, "\"{$name}\" has to be a date such as 2026-01-31.");
            }
        }

        return $value;
    }

    public static function isId(string $value): bool
    {
        return preg_match('/^' . self::ID . '$/D', $value) === 1;
    }

    /** The id of the record with this id or code. @throws \DomainException */
    public static function resolve(Connection $db, string $table, string $idOrCode, string $label): string
    {
        $row = Model::on($db, $table)->select('id')->where(self::isId($idOrCode) ? 'id' : 'code', $idOrCode)->whereNull('deleted_at')->get(1);

        return $row['id'] ?? throw new \DomainException("There is no {$label} \"{$idOrCode}\".");
    }

    /** @return array The columns of a row in this order; "name as other" renames one */
    protected static function pick(array $row, string $columns): array
    {
        $picked = [];
        foreach (explode(',', $columns) as $column) {
            [$from, $to] = explode(' as ', trim($column)) + [1 => null];
            $picked[$to ?? $from] = $row[$from];
        }

        return $picked;
    }
}
