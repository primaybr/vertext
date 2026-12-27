<?php

declare(strict_types=1);

namespace App\Modules\Shop;

use Core\Database\Connection;
use Core\Model;

/** What Admin > Shop > Settings holds. */
final class Settings
{
    private const DEFAULTS = [
        'shop_title'      => ['Shop', 'Name of the shop'],
        'shop_intro'      => ['', 'Text below the name'],
        'shop_per_page'   => ['24', 'Products on a page'],
        'shop_note'       => ['', 'Text below the marketplace buttons'],
        'shop_ask'        => ['1', 'Button to ask about a product'],
        'shop_show_code'  => ['1', 'Show the product code'],
    ];

    /** @return array<string, string> */
    public static function all(): array
    {
        return array_column((new Model('settings'))->select('key, value')->where('grp', 'shop')->get() ?: [], 'value', 'key') + array_map(static fn(array $default): string => $default[0], self::DEFAULTS);
    }

    public static function seed(Connection $db): void
    {
        foreach (self::DEFAULTS as $key => [$value, $label]) {
            $db->query("INSERT INTO settings (key, value, type, grp, label) VALUES (:key, :value, 'string', 'shop', :label) ON CONFLICT (key) DO NOTHING");
            $db->arrayBind([':key' => $key, ':value' => $value, ':label' => $label]);
            $db->execute();
        }
    }

    /** @throws \DomainException The message is meant for the user */
    public static function save(Connection $db, array $settings): void
    {
        if ($settings['shop_title'] === '') {
            throw new \DomainException('The shop needs a name.');
        }
        if (!in_array((int) $settings['shop_per_page'], range(4, 96), true)) {
            throw new \DomainException('Show 4 to 96 products on a page.');
        }
        self::seed($db);
        foreach (array_intersect_key($settings, self::DEFAULTS) as $key => $value) {
            Model::on($db, 'settings')->where('key', $key)->update(['value' => (string) $value]);
        }
    }

    /** Remember something that is not on the settings page. */
    public static function keep(Connection $db, string $key, string $value): void
    {
        if (Model::on($db, 'settings')->where('key', $key)->update(['value' => $value]) === 0) {
            Model::on($db, 'settings')->save(['key' => $key, 'value' => $value, 'type' => 'string', 'grp' => 'shop', 'label' => $key]);
        }
    }

    /** What keep() has stored, or ''. Read past the query cache, which another request may just be filling. */
    public static function kept(Connection $db, string $key): string
    {
        $db->query('SELECT value FROM settings WHERE key = :key');
        $db->arrayBind([':key' => $key]);

        return (string) ($db->single()['value'] ?? '');
    }
}
