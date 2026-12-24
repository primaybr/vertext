<?php

declare(strict_types=1);

namespace App\Models;

use Core\Model;

class SettingModel extends Model
{
    public function __construct()
    {
        parent::__construct('settings');
    }

    /** Get a setting value by key */
    public function getValue(string $key, mixed $default = null): mixed
    {
        $row = $this->where('key', $key)->get(1);
        if (!$row) return $default;
        return $this->castValue($row['value'], $row['type'] ?? 'string');
    }

    /** Get all settings as a keyed array */
    public function getAll(): array
    {
        $rows = $this->orderBy('grp')->get() ?: [];
        $result = [];
        foreach ($rows as $row) {
            $result[$row['key']] = $this->castValue($row['value'], $row['type'] ?? 'string');
        }
        return $result;
    }

    /** Get settings grouped by group name */
    public function getGrouped(): array
    {
        $rows = $this->orderBy('grp')->get() ?: [];
        $grouped = [];
        foreach ($rows as $row) {
            $grouped[$row['grp']][] = $row;
        }
        return $grouped;
    }

    /** Get a setting value as a boolean, whatever type the row was stored with */
    public function getBool(string $key, bool $default = false): bool
    {
        $row = $this->where('key', $key)->get(1);
        if (!$row || $row['value'] === null) {
            return $default;
        }
        return self::toBool($row['value']);
    }

    /**
     * Set a setting value. Typed PHP values store their matching type; a plain
     * string keeps the type an existing row already has.
     */
    public function setValue(string $key, mixed $value): void
    {
        $existing = $this->where('key', $key)->get(1);

        [$strValue, $type] = match (true) {
            is_bool($value)  => [$value ? '1' : '0', 'bool'],
            is_array($value) => [json_encode($value, JSON_UNESCAPED_SLASHES), 'json'],
            is_int($value)   => [(string) $value, 'int'],
            is_float($value) => [(string) $value, 'float'],
            default          => [(string) $value, $existing['type'] ?? 'string'],
        };

        if ($existing) {
            $this->where('key', $key)->update(['value' => $strValue, 'type' => $type, 'updated_at' => date('Y-m-d H:i:s')]);
        } else {
            $this->save(['key' => $key, 'value' => $strValue, 'type' => $type]);
        }
    }

    /** (bool) 'false' is true in PHP, so stored strings need an explicit check */
    private static function toBool(mixed $value): bool
    {
        return in_array(strtolower(trim((string) $value)), ['1', 'true', 'yes', 'on'], true);
    }

    /** Set multiple values */
    public function setMany(array $data): void
    {
        foreach ($data as $key => $value) {
            $this->setValue($key, $value);
        }
    }

    private function castValue(mixed $value, string $type): mixed
    {
        return match ($type) {
            'int'    => (int)    $value,
            'bool'   => self::toBool($value),
            'float'  => (float)  $value,
            'json'   => json_decode((string)$value, true),
            default  => (string) $value,
        };
    }
}
