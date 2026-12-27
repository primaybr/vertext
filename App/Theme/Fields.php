<?php

declare(strict_types=1);

namespace App\Theme;

use App\CMS\HtmlSanitizer;

/**
 * Fields of a page section. One list of them describes the form in the editor, cleans what is saved, and fills in what a
 * section saved earlier does not have yet:
 *
 *   ['headline' => Fields::text('Headline'), 'columns' => Fields::select('Columns', [2 => '2', 3 => '3'], 3)]
 */
final class Fields
{
    private const MAX_ITEMS = 24;

    public static function text(string $label, int $max = 200, string $help = ''): array
    {
        return ['type' => 'text', 'label' => $label, 'max' => $max, 'default' => '', 'help' => $help];
    }

    public static function textarea(string $label, int $max = 500, string $help = ''): array
    {
        return ['type' => 'textarea'] + self::text($label, $max, $help);
    }

    /** An address on this site that begins with a slash, or one with http(s) */
    public static function url(string $label, string $help = ''): array
    {
        return ['type' => 'url'] + self::text($label, 500, $help);
    }

    /** Address of a picture, chosen from the media library */
    public static function image(string $label, string $help = ''): array
    {
        return ['type' => 'image'] + self::text($label, 500, $help);
    }

    /** Formatted text */
    public static function html(string $label): array
    {
        return ['type' => 'html', 'label' => $label, 'default' => ''];
    }

    /** @param array<int|string, string> $options Label by value. Anything else becomes the default */
    public static function select(string $label, array $options, int|string|null $default = null, string $help = ''): array
    {
        return ['type' => 'select', 'label' => $label, 'options' => $options, 'default' => $default ?? array_key_first($options), 'help' => $help];
    }

    public static function number(string $label, int $min, int $max, int $default, string $help = ''): array
    {
        return ['type' => 'number', 'label' => $label, 'min' => $min, 'max' => $max, 'default' => $default, 'help' => $help];
    }

    public static function check(string $label, bool $default = false, string $help = ''): array
    {
        return ['type' => 'check', 'label' => $label, 'default' => $default, 'help' => $help];
    }

    /** Date and time in the timezone of the site, as 2026-12-31T23:59 */
    public static function moment(string $label, string $help = ''): array
    {
        return ['type' => 'moment', 'label' => $label, 'default' => '', 'help' => $help];
    }

    /** A list whose entries have fields of their own. @param array<string, array> $fields */
    public static function items(string $label, array $fields, int $max = self::MAX_ITEMS): array
    {
        return ['type' => 'items', 'label' => $label, 'fields' => $fields, 'max' => $max, 'default' => []];
    }

    /** @param array<string, array> $fields */
    public static function defaults(array $fields): array
    {
        return array_map(static fn(array $field): mixed => $field['default'], $fields);
    }

    /**
     * Exactly these fields, whatever was sent.
     *
     * @param array<string, array> $fields
     */
    public static function clean(array $fields, mixed $data): array
    {
        $data  = is_array($data) ? $data : [];
        $clean = [];
        foreach ($fields as $name => $field) {
            $clean[$name] = isset($data[$name]) ? self::value($field, $data[$name]) : $field['default'];
        }

        return $clean;
    }

    private static function value(array $field, mixed $value): mixed
    {
        if ($field['type'] === 'items') {
            return array_map(static fn(mixed $item): array => self::clean($field['fields'], $item), is_array($value) ? array_slice(array_values($value), 0, $field['max']) : []);
        }
        if ($field['type'] === 'check') {
            return in_array($value, [true, 1, '1'], true);
        }
        $value = is_scalar($value) ? (string) $value : '';

        return match ($field['type']) {
            'url', 'image' => HtmlSanitizer::isSafeUrl($value, $field['max']),
            'html'         => HtmlSanitizer::clean($value),
            'number'       => is_numeric($value) ? min($field['max'], max($field['min'], (int) $value)) : $field['default'],
            'select'       => self::option($field, $value),
            'moment'       => self::momentValue($value),
            default        => mb_substr(trim(strip_tags($value)), 0, $field['max']),
        };
    }

    private static function momentValue(string $value): string
    {
        // createFromFormat() refuses a zero byte with an exception, and turns 31 February into a day in March
        $moment = preg_match('/^[\d-]+T[\d:]+$/D', $value) === 1 ? \DateTime::createFromFormat('Y-m-d\TH:i', $value) : false;

        return $moment !== false && $moment->format('Y-m-d\TH:i') === $value ? $value : '';
    }

    private static function option(array $field, string $value): int|string
    {
        foreach (array_keys($field['options']) as $option) {
            if ((string) $option === $value) {
                return $option;
            }
        }

        return $field['default'];
    }
}
