<?php

declare(strict_types=1);

namespace App\Modules\Shop;

use App\CMS\Money;

/**
 * What a visitor chose to see, as it stands in the address: q, brand[], option[]=Size:M, min, max, sale, sort and page.
 * Whatever makes no sense there is ignored.
 */
final class Filters
{
    private const MAX_WORDS  = 5;
    private const MAX_VALUES = 50;

    /**
     * @param  array  $query The parameters of the address
     * @param  string $sort  The order unless the visitor chose another one
     * @return array{q: string, brands: list<string>, options: array<string, list<string>>, min: ?string, max: ?string, sale: bool, sort: string, page: int}
     */
    public static function read(array $query, string $sort = 'newest'): array
    {
        $options = [];
        foreach (self::texts($query['option'] ?? []) as $pair) {
            [$name, $value] = explode(':', $pair, 2) + [1 => ''];
            if ($name !== '' && $value !== '') {
                $options[$name][] = $value;
            }
        }
        $chosen = self::text($query['sort'] ?? '');

        return [
            'q'       => mb_substr(self::text($query['q'] ?? ''), 0, 100),
            'brands'  => self::texts($query['brand'] ?? []),
            'options' => $options,
            'min'     => self::amount($query['min'] ?? ''),
            'max'     => self::amount($query['max'] ?? ''),
            'sale'    => ($query['sale'] ?? '') === '1',
            'sort'    => in_array($chosen, Storefront::SORTS, true) ? $chosen : $sort,
            'page'    => min(10000, max(1, (int) self::text($query['page'] ?? ''))),
        ];
    }

    /** The conditions for Storefront. */
    public static function set(array $filters): array
    {
        return self::search($filters) + ['brands' => $filters['brands'], 'options' => $filters['options'], 'min' => $filters['min'], 'max' => $filters['max'], 'sale' => $filters['sale']];
    }

    /** Only the words, to find out what the visitor can narrow the result down by. */
    public static function search(array $filters): array
    {
        return ['q' => array_slice(preg_split('/\s+/u', $filters['q'], -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, self::MAX_WORDS)];
    }

    /** The part of the address after the path, with its question mark, or nothing. @param string $sort The order that needs no mention */
    public static function address(array $filters, string $sort = 'newest'): string
    {
        $pairs = [];
        foreach ($filters['options'] as $name => $values) {
            array_push($pairs, ...array_map(static fn(string $value): string => "{$name}:{$value}", $values));
        }
        $query = http_build_query(array_filter([
            'q' => $filters['q'], 'brand' => $filters['brands'], 'option' => $pairs, 'min' => $filters['min'] === null ? '' : Money::plain($filters['min']), 'max' => $filters['max'] === null ? '' : Money::plain($filters['max']),
            'sale' => $filters['sale'] ? '1' : '', 'sort' => $filters['sort'] === $sort ? '' : $filters['sort'], 'page' => $filters['page'] > 1 ? $filters['page'] : '',
        ]));

        return $query === '' ? '' : '?' . preg_replace('/%5B\d+%5D=/', '%5B%5D=', $query);
    }

    /** @return list<array{0: string, 1: array}> Each choice as text, with the filters that remain without it */
    public static function chosen(array $filters): array
    {
        $first = ['page' => 1] + $filters;
        $list  = $filters['q'] === '' ? [] : [["\"{$filters['q']}\"", ['q' => ''] + $first]];
        foreach ($filters['brands'] as $brand) {
            $list[] = [$brand, ['brands' => array_values(array_diff($filters['brands'], [$brand]))] + $first];
        }
        foreach ($filters['options'] as $name => $values) {
            foreach ($values as $value) {
                $rest   = array_filter([$name => array_values(array_diff($values, [$value]))] + $filters['options']);
                $list[] = ["{$name}: {$value}", ['options' => $rest] + $first];
            }
        }
        if ($filters['min'] !== null) {
            $list[] = [__('shop.price_from', ['price' => Money::withSymbol($filters['min'])]), ['min' => null] + $first];
        }
        if ($filters['max'] !== null) {
            $list[] = [__('shop.price_to', ['price' => Money::withSymbol($filters['max'])]), ['max' => null] + $first];
        }
        if ($filters['sale']) {
            $list[] = [__('shop.on_sale'), ['sale' => false] + $first];
        }

        return $list;
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? trim(preg_replace('/[\x00-\x1F\x7F]+/', ' ', mb_scrub($value))) : '';
    }

    /** @return list<string> */
    private static function texts(mixed $values): array
    {
        return array_slice(array_values(array_unique(array_filter(array_map(self::text(...), is_array($values) ? $values : [$values]), static fn(string $text): bool => $text !== ''))), 0, self::MAX_VALUES);
    }

    private static function amount(mixed $value): ?string
    {
        $text = self::text($value);
        if ($text === '' || strlen($text) > 20) {
            return null;
        }
        try {
            $amount = Money::parse($text);
        } catch (\DomainException) {
            return null;
        }

        return Money::cmp($amount, '0') > 0 ? $amount : null;
    }
}
