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
use App\Modules\Shop\Filters;
use App\Modules\Shop\Settings;
use App\Modules\Shop\Storefront;
use App\Modules\Shop\StructuredData;
use App\Modules\Shop\Visits;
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
        $rows = [];
        foreach (array_slice(array_filter(Collections::list($this->db, true), static fn(array $collection): bool => $collection['products'] > 0), 0, 4) as $collection) {
            $rows[] = ['title' => $collection['name'], 'url' => $this->address("collection/{$collection['slug']}"), 'items' => $this->cardsOf([Collections::set($collection)], Collections::sort($collection), 4)];
        }
        $rows[] = ['title' => __('shop.on_sale'), 'url' => $this->address('products?sale=1'), 'items' => $this->cardsOf([['sale' => true]], 'popular', 4)];
        $rows[] = ['title' => __('shop.new'), 'url' => $this->address('products'), 'items' => $this->cardsOf([], 'newest', 8)];

        $this->show('home', [
            'page_title'       => $this->settings['shop_title'],
            'page_description' => $this->settings['shop_intro'],
            'categories'       => $this->categories(null),
            'rows'             => array_filter($rows, static fn(array $row): bool => $row['items'] !== []),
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
        $all      = array_column(Storefront::categories($this->db), null, 'id');
        $category = array_column($all, null, 'slug')[$slug] ?? null;
        if ($category === null) {
            $this->missing();

            return;
        }
        $trail = [];
        for ($parent = $category['parent_id']; $parent !== null; $parent = $all[$parent]['parent_id']) {
            array_unshift($trail, [$all[$parent]['name'], $this->address("category/{$all[$parent]['slug']}")]);
        }
        $this->list(['title' => $category['name'], 'path' => "category/{$slug}", 'trail' => $trail, 'categories' => $this->categories($category['id'], $all)], ['category_id' => $category['id']]);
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
        $all     = array_column(Storefront::categories($this->db), null, 'id');
        $trail   = [];
        for ($id = $product['category_id']; isset($all[$id ?? '']); $id = $all[$id]['parent_id']) {
            array_unshift($trail, [$all[$id]['name'], $this->address("category/{$all[$id]['slug']}")]);
        }
        $trail   = [[$this->settings['shop_title'], $this->address('')], ...$trail];
        $url     = $this->address("product/{$product['slug']}");
        $product = ['pictures' => array_values($pictures), 'options' => Details::decode($product['options']), 'specifications' => Details::decode($product['specifications'])] + $product;

        $this->show('product', [
            'page_title'       => $product['seo_title'] ?: $product['name'],
            'page_description' => $product['seo_description'] ?: mb_strimwidth(trim(preg_replace('/\s+/u', ' ', $product['description'])), 0, 160, '...'),
            'page_image'       => $product['pictures'] === [] ? '' : $this->absolute($product['pictures'][0]['medium_url']),
            'product'          => $product,
            'offers'           => $offers,
            'chosen'           => $offers[$chosen],
            'chosenAt'         => $chosen,
            'trail'            => $trail,
            'related'          => $this->withPicture(Storefront::related($this->db, $product)),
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

        $this->show('list', $page + [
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
        ], Channels::forProduct($product['links'], $offer['product_id']));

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

    private function canAsk(): bool
    {
        return $this->settings['shop_ask'] === '1' && ModuleLoader::isEnabled('contact');
    }

    /** @return list<array> Categories below this one, or the top ones, with url and pictures */
    private function categories(?string $parent, ?array $all = null): array
    {
        $rows = array_values(array_filter($all ?? Storefront::categories($this->db), static fn(array $category): bool => $category['parent_id'] === $parent));

        return array_map(fn(array $category): array => ['url' => $this->address("category/{$category['slug']}")] + $category, Details::withPictures(
            array_map(static fn(array $category): array => ['images' => Details::json(array_filter([$category['image_id']]))] + $category, $rows), $this->baseUrl, true
        ));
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
        return ['baseUrl' => $this->baseUrl, 'settings' => $this->settings, 't' => static fn(string $key, array $with = []): string => htmlspecialchars(__("shop.{$key}", $with))];
    }

    private function show(string $view, array $data): void
    {
        $data += $this->common() + ['tools' => [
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
