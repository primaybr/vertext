<?php

declare(strict_types=1);

namespace App\Modules\Shop\Controllers\Front;

use App\CMS\Auth;
use App\CMS\I18n;
use App\CMS\ModuleLoader;
use App\CMS\Money;
use App\CMS\PageCache;
use App\CMS\Site;
use App\Modules\Catalog\Details;
use App\Modules\Shop\Channels;
use App\Modules\Shop\Collections;
use App\Modules\Shop\Customizer;
use App\Modules\Shop\Filters;
use App\Modules\Shop\Settings;
use App\Modules\Shop\Storefront;
use App\Modules\Shop\StructuredData;
use App\Modules\Shop\Visits;
use App\Theme\Sections;
use App\Theme\ThemeEngine;
use Core\Controller;
use Core\Database\Connection;
use Core\Model;

/** The pages of the shop. They hold nothing about the visitor, so that they can be cached. */
class ShopController extends Controller
{
    private const COMPARE = 4;
    private const RECENT  = 12;
    private const BOTS    = '/bot|crawl|spider|slurp|preview|headless|lighthouse|curl|wget|python|^$/i';

    private Connection $db;
    private array $settings;
    private string $shop;
    private ?array $categories  = null;
    private ?array $collections = null;

    public function __construct()
    {
        parent::__construct();
        $this->db       = (new Model('shop_listings'))->db;
        $this->settings = Settings::all();
        $this->shop     = site_path($this->baseUrl, '/shop');
    }

    public function index(): void
    {
        PageCache::serve();
        $this->page('home', [
            'page_title'       => $this->settings['shop_title'],
            'page_description' => $this->settings['shop_intro'],
        ]);
    }

    public function products(): void
    {
        PageCache::serve();
        $this->list(['title' => __('shop.all_products'), 'path' => 'products'], []);
    }

    public function category(string $slug): void
    {
        PageCache::serve();
        $all      = $this->allCategories();
        $category = array_column($all, null, 'slug')[$slug] ?? null;
        if ($category === null) {
            $this->missing();

            return;
        }
        $trail = [];
        for ($parent = $category['parent_id']; $parent !== null; $parent = $all[$parent]['parent_id']) {
            array_unshift($trail, [$all[$parent]['name'], $this->address("category/{$all[$parent]['slug']}")]);
        }
        $this->list(['title' => $category['name'], 'path' => "category/{$slug}", 'trail' => $trail, 'categories' => $this->categories($category['id'])], ['category_id' => $category['id']]);
    }

    public function collection(string $slug): void
    {
        PageCache::serve();
        $collection = Collections::bySlug($this->db, $slug);
        if ($collection === null) {
            $this->missing();

            return;
        }
        $picture = Details::withPictures([['images' => Details::json(array_filter([$collection['image_id']]))]], $this->baseUrl)[0]['pictures'][0] ?? null;
        $this->list(['title' => $collection['name'], 'text' => $collection['description'], 'path' => "collection/{$slug}", 'picture' => $picture], Collections::set($collection), Collections::sort($collection));
    }

    public function product(string $slug): void
    {
        PageCache::serve();
        $product = Storefront::find($this->db, $slug);
        if ($product === null) {
            $this->missing();

            return;
        }
        if (isset($product['moved'])) {
            $moved = $product['moved'];
            header('Location: ' . $this->address("product/{$moved['slug']}") . ($moved['variant'] === '' ? '' : '?variant=' . rawurlencode($moved['variant'])), true, 301);

            return;
        }

        $rows     = Details::withPictures([$product, ...$product['offers']], $this->baseUrl);
        $pictures = array_column(array_merge(...array_column($rows, 'pictures')), null, 'id');
        $position = array_flip(array_keys($pictures));
        $offers   = [];
        foreach (array_slice($rows, 1) as $offer) {
            $offers[] = $this->offer($product, $offer, $position[$offer['pictures'][0]['id'] ?? ''] ?? 0);
        }
        $wanted  = $this->input->get('variant', false);
        $chosen  = (int) array_search(is_string($wanted) ? strtoupper(trim($wanted)) : '', array_column($offers, 'code'), true);
        $all     = $this->allCategories();
        $trail   = [];
        for ($id = $product['category_id']; isset($all[$id ?? '']); $id = $all[$id]['parent_id']) {
            array_unshift($trail, [$all[$id]['name'], $this->address("category/{$all[$id]['slug']}")]);
        }
        $trail   = [[$this->settings['shop_title'], $this->address('')], ...$trail];
        $url     = $this->address("product/{$product['slug']}");
        $product = ['pictures' => array_values($pictures), 'options' => Details::decode($product['options']), 'specifications' => Details::decode($product['specifications'])] + $product;

        $this->page('product', [
            'page_title'       => $product['seo_title'] ?: $product['name'],
            'page_description' => $product['seo_description'] ?: mb_strimwidth(trim(preg_replace('/\s+/u', ' ', $product['description'])), 0, 160, '...'),
            'page_image'       => $product['pictures'] === [] ? '' : $this->absolute($product['pictures'][0]['medium_url']),
            'product'          => $product,
            'offers'           => $offers,
            'chosen'           => $offers[$chosen],
            'chosenAt'         => $chosen,
            'trail'            => $trail,
            'structured'       => [
                StructuredData::product(['pictures' => array_map(fn(array $picture): array => ['url' => $this->absolute($picture['url'])], $product['pictures'])] + $product, $this->absolute($url), ''),
                StructuredData::breadcrumb(array_map(fn(array $step): array => [$step[0], $this->absolute($step[1])], [...$trail, [$product['name'], $url]])),
            ],
        ]);
    }

    /** Products next to each other: /shop/compare?items=chair,table */
    public function compare(): void
    {
        header('X-Robots-Tag: noindex');
        $products = [];
        foreach ($this->wanted(self::COMPARE) as $slug) {
            $product = Storefront::find($this->db, $slug);
            if ($product !== null && !isset($product['moved'])) {
                $products[] = $product;
            }
        }
        $cards = array_column($this->bySlugs(array_column($products, 'slug')), null, 'slug');
        $names = [];
        foreach ($products as $i => $product) {
            $offers = array_map(fn(array $offer): array => $this->offer($product, $offer, 0), $product['offers']);
            $facts  = [];
            foreach (Details::decode($product['options']) as $option) {
                $facts[$option['name']] = implode(', ', array_intersect($option['values'], array_map(static fn(array $offer): string => $offer['values'][$option['name']] ?? '', $product['offers'])));
            }
            foreach (['weight', 'size'] as $measure) {
                $facts[__("shop.{$measure}")] = implode(', ', array_unique(array_filter(array_column($offers, $measure))));
            }
            foreach (Details::decode($product['specifications']) as [$name, $value]) {
                $facts[$name] = $value;
            }
            $products[$i] = $cards[$product['slug']] + ['facts' => array_filter($facts, static fn(string $fact): bool => $fact !== '')];
            $names       += $products[$i]['facts'];
        }
        $this->show('compare', ['page_title' => __('shop.compare_title'), 'products' => $products, 'facts' => array_keys($names)]);
    }

    /** Cards of some products without a page around them, for those a visitor has seen recently. */
    public function cards(): void
    {
        header('X-Robots-Tag: noindex');
        header('Cache-Control: no-store');
        echo ThemeEngine::partial('modules/shop/front/_cards', $this->common() + ['items' => $this->bySlugs($this->wanted(self::RECENT))]);
    }

    /**
     * Count a view of a product, or a click on a marketplace button. A visitor counts once a day for each, and nothing
     * is stored about them outside their own session. It is a GET request, because a POST needs a token that a cached page
     * cannot have; requests from other websites are ignored.
     */
    public function visit(): void
    {
        http_response_code(204);
        header('Cache-Control: no-store');
        if (Auth::check() || ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin') !== 'same-origin' || preg_match(self::BOTS, $_SERVER['HTTP_USER_AGENT'] ?? '') === 1) {
            return;
        }
        [$listing, $channel] = array_map(fn(string $name): string => is_string($value = $this->input->get($name, false)) ? $value : '', ['listing', 'channel']);
        $seen = $this->session->get('shop_seen');
        $seen = is_array($seen) && $seen['day'] === date('Y-m-d') ? $seen : ['day' => date('Y-m-d'), 'keys' => []];
        $key  = "{$listing} {$channel}";
        if (!isset($seen['keys'][$key]) && Visits::count($this->db, $listing, $channel)) {
            $seen['keys'][$key] = 1;
            $this->session->set('shop_seen', $seen);
        }
    }

    /** @param array $page title and path, and what else the page shows */
    private function list(array $page, array $set, string $sort = 'newest'): void
    {
        $perPage = (int) $this->settings['shop_per_page'];
        $filters = Filters::read($_GET, $sort);
        $sets    = [$set, Filters::set($filters)];
        $total   = Storefront::count($this->db, $sets);
        $pages   = max(1, (int) ceil($total / $perPage));
        $filters = ['page' => min($pages, $filters['page'])] + $filters;
        $url     = $this->address($page['path']);
        $to      = static fn(array $changes): string => $url . Filters::address($changes + $filters, $sort);

        $this->page('category', $page + [
            'page_title'       => $page['title'] . ($filters['page'] > 1 ? ' - ' . __('shop.page', ['page' => $filters['page']]) : ''),
            'page_description' => ($page['text'] ?? '') === '' ? $this->settings['shop_intro'] : mb_strimwidth($page['text'], 0, 160, '...'),
            'page_image'       => isset($page['picture']) ? $this->absolute($page['picture']['medium_url']) : '',
            'text'             => '', 'picture' => null, 'categories' => $this->categories(null),
            'url'              => $url,
            'to'               => $to,
            'filters'          => $filters,
            'chosen'           => array_map(static fn(array $choice): array => [$choice[0], $url . Filters::address($choice[1], $sort)], Filters::chosen($filters)),
            'facets'           => Storefront::facets($this->db, [$set, Filters::search($filters)]),
            'sorts'            => in_array($sort, Storefront::SORTS, true) ? Storefront::SORTS : ['', ...Storefront::SORTS],
            'items'            => $this->cardsOf($sets, $filters['sort'], $perPage, ($filters['page'] - 1) * $perPage),
            'total'            => $total,
            'pages'            => $pages,
            'trail'            => $trail = [[$this->settings['shop_title'], $this->address('')], ...($page['trail'] ?? [])],
            'structured'       => [StructuredData::breadcrumb(array_map(fn(array $step): array => [$step[0], $this->absolute($step[1])], [...$trail, [$page['title'], $url]]))],
        ]);
    }

    /** What a page may show of an offer. Nothing else of it leaves this class. */
    private function offer(array $product, array $offer, int $picture): array
    {
        $size  = array_filter([$offer['length'], $offer['width'], $offer['height']], static fn(?string $side): bool => $side !== null && !Money::isZero($side));
        $links = array_map(static fn(array $link): array => [
            'channel' => $link['channel_id'], 'name' => $link['channel'], 'slug' => $link['slug'], 'url' => $link['url'], 'price' => $link['price'] === null ? '' : Money::withSymbol($link['price']),
        ], $this->inOrder(Channels::forProduct($product['links'], $offer['product_id'])));

        return [
            'code'    => $offer['code'],
            'name'    => implode(' / ', $offer['values']),
            'values'  => array_values($offer['values']),
            'price'   => $offer['price'] === null ? '' : Money::withSymbol($offer['price']),
            'regular' => $offer['on_sale'] ? Money::withSymbol($offer['regular']) : '',
            'until'   => $offer['on_sale'] && $offer['sale_until'] !== null ? __('shop.sale_until', ['date' => I18n::date($offer['sale_until'])]) : '',
            'weight'  => $offer['weight'] === null || Money::isZero($offer['weight']) ? '' : Money::plain($offer['weight']) . ' g',
            'size'    => $size === [] ? '' : implode(' x ', array_map(Money::plain(...), $size)) . ' cm',
            'picture' => $picture,
            'links'   => $links,
            'ask'     => $this->canAsk() ? site_path($this->baseUrl, '/contact') . '?subject=' . rawurlencode(mb_substr(__('shop.ask_subject', ['product' => "{$product['name']} ({$offer['code']})"]), 0, 200)) : '',
        ];
    }

    /** @param list<array> $links In the order of the marketplaces */
    private function inOrder(array $links): array
    {
        if (Customizer::look()['buttons'] === 'price') { // those without a price come last
            usort($links, static fn(array $a, array $b): int => $a['price'] === null || $b['price'] === null ? ($a['price'] === null) <=> ($b['price'] === null) : Money::cmp($a['price'], $b['price']));
        }

        return $links;
    }

    private function canAsk(): bool
    {
        return $this->settings['shop_ask'] === '1' && ModuleLoader::isEnabled('contact');
    }

    /** @return list<array> Categories below this one, or the top ones, with url and pictures */
    private function categories(?string $parent): array
    {
        $rows = array_values(array_filter($this->allCategories(), static fn(array $category): bool => $category['parent_id'] === $parent));

        return array_map(fn(array $category): array => ['url' => $this->address("category/{$category['slug']}")] + $category, Details::withPictures(
            array_map(static fn(array $category): array => ['images' => Details::json(array_filter([$category['image_id']]))] + $category, $rows), $this->baseUrl, true
        ));
    }

    /** @return array<string, array> Categories with products, by id */
    private function allCategories(): array
    {
        return $this->categories ??= array_column(Storefront::categories($this->db), null, 'id');
    }

    /** @return list<string> */
    private function wanted(int $limit): array
    {
        $items = $this->input->get('items', false);

        return is_string($items) ? array_slice(array_values(array_unique(preg_grep('/^[a-z0-9][a-z0-9-]{0,254}$/D', explode(',', $items)))), 0, $limit) : [];
    }

    /** @return list<array> In the order of the slugs */
    private function bySlugs(array $slugs): array
    {
        $found = array_column($this->cardsOf([['slugs' => $slugs]], 'newest', self::RECENT), null, 'slug');

        return array_values(array_filter(array_map(static fn(string $slug): ?array => $found[$slug] ?? null, $slugs)));
    }

    private function cardsOf(array $sets, string $sort, int $limit, int $offset = 0): array
    {
        return $this->withPicture(Storefront::products($this->db, $sets, $sort, $limit, $offset));
    }

    private function withPicture(array $items): array
    {
        return array_map(fn(array $item): array => ['url' => $this->address("product/{$item['slug']}")] + $item, Details::withPictures($items, $this->baseUrl, true));
    }

    private function address(string $path): string
    {
        return $this->shop . ($path === '' ? '' : "/{$path}");
    }

    /** Addresses begin with the folder of the site, which the absolute address of the site has too. */
    private function absolute(string $url): string
    {
        return Site::url($this->baseUrl) . substr($url, strlen(rtrim($this->baseUrl, '/')));
    }

    private function common(): array
    {
        return ['baseUrl' => $this->baseUrl, 'settings' => $this->settings, 'look' => Customizer::look(), 't' => static fn(string $key, array $with = []): string => htmlspecialchars(__("shop.{$key}", $with))];
    }

    /** A page made of the sections someone chose in the customizer. */
    private function page(string $page, array $data): void
    {
        $sections = Customizer::sections($page);
        if ($page === 'category' && ($data['chosen'] !== [] || $data['filters']['page'] > 1)) {
            $sections = array_filter($sections, static fn(array $section): bool => $section['type'] === 'list');
        }
        $titled = array_filter($sections, static fn(array $section): bool => in_array($section['type'], ['shop-header', 'list', 'product-main', 'hero'], true) && empty($section['hidden']));

        $this->show('page', $data + [
            'heading'  => $titled === [] ? $data['page_title'] : '',
            'sections' => Sections::html($sections, Customizer::types(), fn(array $section): array|string => $this->section($section, $data), Customizer::isPreview()),
        ]);
    }

    /** What a section shows, or why it shows nothing, which only the editor tells. */
    private function section(array $section, array $page): array|string
    {
        $common = $this->common();

        return match ($section['type']) {
            'categories'   => ($categories = $this->categories($section['category'] ?: null)) === [] ? 'There is no category with products here.' : $common + ['categories' => $categories],
            'collection'   => match (true) {
                $section['collection'] === ''                      => 'Choose a collection.',
                ($rows = $this->collectionRows($section)) === [] => 'There is no published collection with products here.',
                default                                            => $common + ['rows' => $rows],
            },
            'products'     => $this->productRow($section) ?? 'No product in the shop matches this.',
            'related'      => ($items = $this->withPicture(Storefront::related($this->db, $page['product'], $section['limit']))) === [] ? 'There is no product like this one.'
                : $common + ['rows' => [['title' => $section['headline'] ?: __('shop.related'), 'url' => '', 'items' => $items]]],
            'recent'       => $common + ['cards' => $this->address('cards'), 'items' => Customizer::isPreview() ? $this->cardsOf([], 'newest', 4) : []],
            'slider'       => array_filter($section['items'], static fn(array $slide): bool => $slide['image'] . $slide['headline'] . $slide['text'] !== '') === [] ? 'Add a slide.' : $common,
            'banner'       => $section['image'] . $section['headline'] . $section['text'] === '' ? 'Choose a picture, or enter a text.' : $common,
            'countdown'    => match (true) {
                $section['until'] === ''               => 'Enter when the sale ends.',
                strtotime($section['until']) <= time() => 'This sale has ended.',
                default                                => $common,
            },
            'marketplaces' => ($stores = $section['items'] ?: array_map(static fn(array $channel): array => ['name' => $channel['name'], 'image' => '', 'link' => ''], Channels::list($this->db, true))) === [] ? 'Enter your stores.' : $common + ['stores' => $stores],
            default        => $page + $common,
        };
    }

    private function collectionRows(array $section): array
    {
        $this->collections ??= array_filter(Collections::list($this->db, true), static fn(array $collection): bool => $collection['products'] > 0);
        $wanted              = $section['collection'] === 'all' ? array_slice($this->collections, 0, 4) : array_filter($this->collections, static fn(array $collection): bool => $collection['id'] === $section['collection']);

        return array_map(fn(array $collection): array => [
            'title' => ($section['collection'] === 'all' ? '' : $section['headline']) ?: $collection['name'], 'url' => $this->address("collection/{$collection['slug']}"),
            'items' => $this->cardsOf([Collections::set($collection)], Collections::sort($collection), $section['limit']),
        ], $wanted);
    }

    private function productRow(array $section): ?array
    {
        $category = $section['category'] === '' ? null : $this->allCategories()[$section['category']] ?? null;
        if ($section['category'] !== '' && $category === null) {
            return null;
        }
        [$title, $query] = match ($section['source']) {
            'sale'    => [__('shop.on_sale'), '?sale=1'],
            'popular' => [__('shop.sort_popular'), '?sort=popular'],
            default   => [__('shop.new'), ''],
        };
        $items = $this->cardsOf([($category === null ? [] : ['category_id' => $category['id']]) + ($section['source'] === 'sale' ? ['sale' => true] : [])], $section['source'] === 'sale' ? 'popular' : $section['source'], $section['limit']);
        if ($items === [] && ($category !== null || $section['source'] !== 'newest')) {
            return null;
        }

        return $this->common() + ['rows' => [[
            'title' => $section['headline'] ?: ($category === null ? $title : ($query === '' ? $category['name'] : "{$category['name']}: {$title}")),
            'url'   => $this->address($category === null ? 'products' : "category/{$category['slug']}") . $query, 'items' => $items,
        ]]];
    }

    private function show(string $view, array $data): void
    {
        $data += $this->common() + ['classes' => Customizer::classes(), 'preview' => Customizer::isPreview(), 'tools' => [
            'compare' => $this->address('compare'), 'cards' => $this->address('cards'), 'visit' => $this->address('visit'), 'max' => self::COMPARE,
        ]];
        PageCache::capture(static fn() => ThemeEngine::render("modules/shop/front/{$view}", $data));
    }

    private function missing(): void
    {
        http_response_code(404);
        ThemeEngine::render('error/_404-content', ['baseUrl' => $this->baseUrl, 'page_title' => __('app.page_not_found')]);
    }
}
