<?php

declare(strict_types=1);

namespace App\Modules\Shop;

use App\CMS\ModuleLoader;
use App\Modules\Catalog\Categories;
use App\Modules\Shop\Controllers\Front\ShopController;
use App\Modules\ThemeCustomizer\Blocks;
use App\Modules\ThemeCustomizer\Templates;
use App\Theme\Fields;
use Core\Database\Connection;
use Core\Model;

/**
 * Which sections the pages of the shop have, and how the shop looks. The Theme Customizer edits both; without that module,
 * the shop has the sections and the look below.
 */
final class Customizer
{
    private const CONTEXT = 'shop';

    /** The sections of each page until someone changes them */
    private const PAGES = [
        'home' => [
            ['type' => 'shop-header'], ['type' => 'categories'], ['type' => 'collection', 'collection' => 'all'],
            ['type' => 'products', 'source' => 'sale', 'limit' => 4], ['type' => 'products', 'source' => 'newest', 'limit' => 8],
        ],
        'category' => [['type' => 'list']],
        'product'  => [['type' => 'product-main'], ['type' => 'product-text'], ['type' => 'product-details'], ['type' => 'related'], ['type' => 'recent']],
    ];

    /** Sections any page of the shop can have */
    private const COMMON = ['slider', 'banner', 'products', 'collection', 'categories', 'countdown', 'marketplaces', 'recent'];

    /** @var array<string, mixed>|null */
    private static ?array $look = null;

    // -- For the pages ---------------------------------------------------------

    /** @param string $page home, category or product */
    public static function sections(string $page): array
    {
        return self::saved($page) ?? self::PAGES[$page];
    }

    /** @return array<string, mixed> The values of lookFields() */
    public static function look(): array
    {
        return self::$look ??= Fields::clean(self::lookFields(), self::saved('settings')[0] ?? []);
    }

    /** Read the look again, after it was changed. */
    public static function reset(): void
    {
        self::$look = null;
    }

    /** What the look means for the style sheet. */
    public static function classes(): string
    {
        $look = self::look();

        return "shop shop-cards-{$look['card']} shop-ratio-{$look['ratio']} shop-columns-{$look['columns']} shop-filters-{$look['filters']}" . ($look['fit'] === 'contain' ? ' shop-whole-pictures' : '');
    }

    public static function isPreview(): bool
    {
        return self::isEditable() && Templates::isPreview();
    }

    /** The bar above the header of the site. */
    public static function announcement(string $baseUrl): string
    {
        $bar = Fields::clean(self::barFields(), self::saved('announcement')[0] ?? []);
        if ($bar['text'] === '') {
            return '';
        }
        $path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
        $shop = rtrim((string) parse_url($baseUrl, PHP_URL_PATH), '/') . '/shop';
        if ($bar['where'] === 'shop' && !self::isPreview() && !str_starts_with("{$path}/", "{$shop}/")) {
            return '';
        }
        $link = $bar['link_text'] !== '' && $bar['link'] !== '' ? ' <a href="' . htmlspecialchars(self::link($baseUrl, $bar['link'])) . '">' . htmlspecialchars($bar['link_text']) . '</a>' : '';

        return htmlspecialchars($bar['text']) . $link;
    }

    /** The address of a link that was typed: one on this site begins with a slash, and leads to the page in the language of the visitor. */
    public static function link(string $baseUrl, string $link): string
    {
        $folder = rtrim((string) parse_url($baseUrl, PHP_URL_PATH), '/');

        return !str_starts_with($link, '/') || ($folder !== '' && str_starts_with("{$link}/", "{$folder}/")) ? $link : site_path($baseUrl, $link);
    }

    // -- For the editor --------------------------------------------------------

    /** @return array{types: array, templates: array} See App\Modules\ThemeCustomizer\Contexts */
    public static function schema(): array
    {
        $db    = ($orm = new Model('shop_listings'))->db;
        $pages = ['home' => 'Shop home', 'category' => 'Product list', 'product' => 'Product page'];

        return ['types' => self::types($db) + [
            'settings'     => ['label' => 'Settings', 'icon' => 'pi-settings', 'view' => '', 'fields' => self::lookFields()],
            'announcement' => ['label' => 'Announcement', 'icon' => 'pi-bell', 'view' => '', 'fields' => self::barFields()],
        ], 'templates' => [
            'home'         => ['label' => 'Shop Home', 'sections' => ['shop-header', ...self::COMMON, '*'], 'default' => self::PAGES['home']],
            'category'     => ['label' => 'Product Lists', 'sections' => ['list', ...self::COMMON, '*'], 'required' => ['list'], 'default' => self::PAGES['category'],
                'help' => 'For all products, each category and each collection. Visitors see the other sections on the first page, and only while they have not chosen a filter.'],
            'product'      => ['label' => 'Product Page', 'sections' => ['product-main', 'product-text', 'product-details', 'related', ...self::COMMON, '*'], 'required' => ['product-main'], 'default' => self::PAGES['product'],
                'help' => 'The same for all products. The preview shows the newest one.'],
            'announcement' => ['label' => 'Announcement Bar', 'sections' => ['announcement'], 'single' => true, 'default' => [], 'pages' => $pages],
            'settings'     => ['label' => 'Look', 'sections' => ['settings'], 'single' => true, 'default' => [], 'pages' => $pages],
        ]];
    }

    /** Render a page for the editor. */
    public static function preview(string $template, string $page, string $baseUrl): void
    {
        self::reset();
        $page = $page !== '' ? $page : (isset(self::PAGES[$template]) ? $template : 'home');
        $shop = new ShopController();
        if ($page === 'product') {
            $db   = ($orm = new Model('shop_listings'))->db;
            $shop->product(Storefront::products($db, [], 'newest', 1)[0]['slug'] ?? '');
        } else {
            $page === 'home' ? $shop->index() : $shop->products();
        }
    }

    /** @return array<string, array> With the general ones, see App\Theme\Sections. Only with $db there are collections and categories to choose from */
    public static function types(?Connection $db = null): array
    {
        $headline = static fn(string $else): array => Fields::text('Headline', 200, $else);
        $layout   = Fields::select('Layout', ['grid' => 'Rows below each other', 'row' => 'One row to scroll']);
        $limit    = static fn(int $default): array => Fields::number('Products', 1, 24, $default);
        $button   = ['button_text' => Fields::text('Button text', 60), 'button_link' => Fields::url('Button link', 'Such as /shop/products?sale=1.')];
        $side     = Fields::select('Text position', ['left' => 'Left', 'center' => 'Center', 'right' => 'Right']);

        $collections = ['' => 'Choose a collection', 'all' => 'The first four, one after the other'] + ($db === null ? [] : array_column(Collections::list($db), 'name', 'id'));
        $categories  = ['' => 'All categories'] + ($db === null ? [] : Categories::options($db));

        $types = [
            'shop-header' => ['Name and search', 'pi-search', ['headline' => $headline('The name of the shop when empty.'), 'text' => Fields::textarea('Text', 500, 'The text from the shop settings when empty.'), 'search' => Fields::check('Search box', true)], true],
            'slider'      => ['Slider', 'pi-images', ['items' => Fields::items('Slides', [
                'image' => Fields::image('Picture', 'Wide pictures of about 1600 x 700 fit best.'), 'headline' => Fields::text('Headline'), 'text' => Fields::textarea('Text', 300),
            ] + $button, 8), 'side' => $side]],
            'banner'      => ['Banner', 'pi-flag', ['image' => Fields::image('Picture'), 'headline' => Fields::text('Headline'), 'text' => Fields::textarea('Text', 300)] + $button + [
                'layout' => Fields::select('Layout', ['cover' => 'Text on the picture', 'side' => 'Text next to the picture']), 'side' => $side,
            ]],
            'collection'  => ['Collection', 'pi-layers', ['collection' => Fields::select('Collection', $collections), 'headline' => $headline('The name of the collection when empty.'), 'limit' => $limit(4), 'layout' => $layout]],
            'products'    => ['Product row', 'pi-package', [
                'source'   => Fields::select('Products', ['newest' => 'Newest', 'popular' => 'Most popular', 'sale' => 'On sale']),
                'category' => Fields::select('Category', $categories), 'headline' => $headline('Follows from the choice above when empty.'), 'limit' => $limit(4), 'layout' => $layout,
            ]],
            'categories'  => ['Categories', 'pi-grid', ['headline' => $headline('"Categories" when empty.'), 'category' => Fields::select('Show those below', ['' => 'The top categories'] + array_slice($categories, 1)),
                'pictures' => Fields::select('Pictures', ['small' => 'Small, next to the name', 'large' => 'Large, above the name']), 'count' => Fields::check('Number of products', true)]],
            'countdown'   => ['Sale countdown', 'pi-clock', ['headline' => Fields::text('Headline'), 'text' => Fields::textarea('Text', 300), 'until' => Fields::moment('Ends', 'The section disappears then. The prices of a sale are set under Shop > Products.')] + $button],
            'marketplaces' => ['Marketplaces', 'pi-external-link', ['headline' => $headline('"Buy at" when empty.'), 'items' => Fields::items('Your stores', [
                'name' => Fields::text('Name', 60), 'image' => Fields::image('Logo'), 'link' => Fields::url('Address of your store'),
            ], 12)]],
            'recent'      => ['Recently viewed', 'pi-eye', ['headline' => $headline('"Recently viewed" when empty.')], true],

            'list'            => ['Product list', 'pi-list', [], true],
            'product-main'    => ['Pictures, price and buttons', 'pi-shopping-cart', [], true],
            'product-text'    => ['Description', 'pi-file', ['headline' => $headline('"Description" when empty.')], true],
            'product-details' => ['Details', 'pi-list', ['headline' => $headline('"Details" when empty.')], true],
            'related'         => ['Similar products', 'pi-package', ['headline' => $headline('"You may also like" when empty.'), 'limit' => $limit(4), 'layout' => $layout], true],
        ];
        array_walk($types, static function (array &$type, string $name): void {
            $view = in_array($name, ['collection', 'products', 'related'], true) ? 'rows' : $name;
            $type = ['label' => $type[0], 'icon' => $type[1], 'fields' => $type[2], 'once' => $type[3] ?? false, 'view' => "modules/shop/front/sections/{$view}"];
        });

        return $types + (self::isEditable() ? Blocks::types() : []);
    }

    /** @return array<string, array> */
    private static function lookFields(): array
    {
        return [
            'card'    => Fields::select('Product cards', ['plain' => 'Plain', 'framed' => 'With a frame', 'centered' => 'Centered text']),
            'ratio'   => Fields::select('Shape of the pictures', ['square' => 'Square', 'portrait' => 'Portrait (4:5)', 'landscape' => 'Landscape (4:3)']),
            'fit'     => Fields::select('Pictures of another shape', ['cover' => 'Fill the space, and cut off the rest', 'contain' => 'Show them whole']),
            'columns' => Fields::select('Products next to each other', ['auto' => 'As many as fit', 2 => '2', 3 => '3', 4 => '4', 5 => '5'], 'auto', 'On a wide screen. Phones show two.'),
            'sale'    => Fields::select('Products on sale', ['word' => 'Say "Sale"', 'percent' => 'Say how much cheaper, such as -20%', 'none' => 'Only show the old price']),
            'badges'  => Fields::check('Show the badges of products', true),
            'filters' => Fields::select('Filters', ['side' => 'Next to the products', 'top' => 'Above the products']),
            'buttons' => Fields::select('Order of the marketplace buttons', ['position' => 'As under Shop > Marketplaces', 'price' => 'Lowest price first']),
        ];
    }

    /** @return array<string, array> */
    private static function barFields(): array
    {
        return [
            'text'      => Fields::text('Text', 160, 'There is no bar while this is empty.'),
            'link_text' => Fields::text('Link text', 60),
            'link'      => Fields::url('Link', 'Such as /shop/products?sale=1.'),
            'where'     => Fields::select('Show it', ['shop' => 'In the shop', 'site' => 'On the whole site']),
        ];
    }

    private static function isEditable(): bool
    {
        return ModuleLoader::isEnabled('theme-customizer');
    }

    private static function saved(string $template): ?array
    {
        return self::isEditable() ? Templates::sections(self::CONTEXT, $template) : null;
    }
}
