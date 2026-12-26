<?php

declare(strict_types=1);

namespace Tests\App\Modules\Shop;

use App\CMS\Tx;
use App\Modules\Shop\Channels;
use App\Modules\Shop\Listings;
use App\Modules\Shop\Storefront;
use App\Modules\Shop\Visits;
use Core\Database\Connection;

/** Marketplaces, the links to them, and what is counted. */
final class ChannelsTest extends ShopTestCase
{
    public function testLinksHaveToLeadToTheMarketplace(): void
    {
        $id = $this->sell('Chair');
        foreach (['https://shopee.co.id/x-i.1.2', 'https://id.shopee.co.id/x', 'https://SHP.ee/abc'] as $url) {
            $this->link($id, [['Shopee', $url]]);
            $this->assertSame([$url], array_column(Storefront::find($this->db(), 'chair')['links'], 'url'));
        }
        foreach ([
            'http://shopee.co.id/x', 'https://shopee.co.id.evil.example/x', 'https://evilshopee.co.id/x', 'https://shopee.co.id@evil.example/x', 'https://user:pw@shopee.co.id/x',
            'https://shopee.co.id:8443/x', 'javascript:alert(1)//shopee.co.id', 'https://tokopedia.com/x', '//shopee.co.id/x', 'https://shopee.co.id\\@evil.example/', '',
        ] as $url) {
            $this->assertRefused('is not an address on Shopee', fn(Connection $db) => Channels::saveLinks($db, $id, [$this->row('Shopee', $url)]));
        }
        $this->assertSame(['https://SHP.ee/abc'], array_column(Storefront::find($this->db(), 'chair')['links'], 'url'), 'a refused change leaves the old link');
    }

    public function testAVariantCanHaveItsOwnLink(): void
    {
        [$id, $variants] = $this->shirt();
        $this->publish($id);
        $this->link($id, [['Tokopedia', 'https://www.tokopedia.com/toko/shirt'], ['Shopee', 'https://shopee.co.id/all'], ['Shopee', 'https://shopee.co.id/red', $variants['M / Red'], '95']]);
        $links = Storefront::find($this->db(), 'shirt')['links'];
        $urls  = static fn(string $variant): array => array_column(Channels::forProduct($links, $variants[$variant]), 'url', 'channel');
        $this->assertSame(['Shopee' => 'https://shopee.co.id/red', 'Tokopedia' => 'https://www.tokopedia.com/toko/shirt'], $urls('M / Red'));
        $this->assertSame(['Shopee' => 'https://shopee.co.id/all', 'Tokopedia' => 'https://www.tokopedia.com/toko/shirt'], $urls('L / Red'));

        $this->assertRefused('two links to Shopee', fn(Connection $db) => Channels::saveLinks($db, $id, [$this->row('Shopee', 'https://shopee.co.id/1'), $this->row('Shopee', 'https://shopee.co.id/2')]));
        $this->assertRefused('variant of this product', fn(Connection $db) => Channels::saveLinks($db, $id, [$this->row('Shopee', 'https://shopee.co.id/1', $this->product('Else'))]));

        $this->change('Shopee', ['is_active' => false]);
        $this->assertSame(['Tokopedia'], array_column(Storefront::find($this->db(), 'shirt')['links'], 'channel'));
    }

    public function testMarketplacesCanBeChanged(): void
    {
        $this->assertSame(['Shopee', 'Tokopedia', 'TikTok Shop', 'Lazada', 'Blibli'], array_column(Channels::list($this->db()), 'name'));
        $id = $this->sell('Chair');
        $this->link($id, [['Shopee', 'https://shopee.co.id/x']]);
        $this->assertRefused('has to stay in the list', fn(Connection $db) => Channels::save($db, $this->channel('Shopee')['id'], ['name' => 'Shopee', 'hosts' => ['shopee.sg'], 'position' => 1, 'is_active' => true]));
        $this->assertRefused('Deactivate it instead', fn(Connection $db) => Channels::delete($db, $this->channel('Shopee')['id']));
        foreach (['shopee', 'https://shopee.co.id', 'shopee.co.id/x', '*.shopee.co.id'] as $host) {
            $this->assertRefused('is not the name of a website', static fn(Connection $db) => Channels::save($db, null, ['name' => 'New', 'hosts' => [$host], 'position' => 0, 'is_active' => true]));
        }
        Tx::run(static fn(Connection $db): string => Channels::save($db, null, ['name' => 'Bukalapak', 'hosts' => ['bukalapak.com'], 'position' => 9, 'is_active' => true]));
        Tx::run(fn(Connection $db) => Channels::delete($db, $this->channel('Lazada')['id']));
        $this->assertSame(['Shopee', 'Tokopedia', 'TikTok Shop', 'Blibli', 'Bukalapak'], array_column(Channels::list($this->db()), 'name'));
    }

    public function testLinksAsAFile(): void
    {
        $this->sell('Chair', '1', ['code' => 'CHAIR']);
        [$shirt, $variants] = $this->shirt();
        $this->link($shirt, [['Shopee', 'https://shopee.co.id/old', null, '95'], ['Lazada', 'https://www.lazada.co.id/keep']]);
        $import = static fn(string $csv): int => Tx::run(static fn(Connection $db): int => Channels::import($db, $csv));

        $this->assertSame(2, $import("code,shopee,tokopedia\nchair,https://shopee.co.id/chair,\nSHIRT-M-RED,https://shopee.co.id/red,https://tokopedia.com/a\n"));
        $links = Channels::links($this->db(), Listings::item($this->db(), $shirt)['listing_id']);
        $of    = static fn(string $variant): array => array_map(static fn(array $l): array => [$l['url'], $l['price'] === null ? null : (int) $l['price']], array_column(Channels::forProduct($links, $variants[$variant]), null, 'channel'));
        $this->assertSame(['Shopee' => ['https://shopee.co.id/red', 95], 'Tokopedia' => ['https://tokopedia.com/a', null], 'Lazada' => ['https://www.lazada.co.id/keep', null]], $of('M / Red'));
        $this->assertSame(['Shopee' => ['https://shopee.co.id/old', 95], 'Lazada' => ['https://www.lazada.co.id/keep', null]], $of('L / Blue'), 'variants the file does not name keep their link');
        $this->assertSame('draft', Listings::item($this->db(), $shirt)['status'], 'a link does not publish anything');

        // What is exported can be imported again and changes nothing
        $before = $this->rows('SELECT channel_id, listing_id, product_id, url, price FROM shop_channel_links ORDER BY url, product_id');
        $file   = fopen('php://temp', 'r+');
        foreach (Channels::export($this->db()) as $row) {
            fputcsv($file, $row, ',', '"', '');
        }
        rewind($file);
        $this->assertStringContainsString('SHIRT-L-BLUE,"Shirt - L / Blue",https://shopee.co.id/old,,,https://www.lazada.co.id/keep,', $csv = stream_get_contents($file));
        $import($csv);
        $effective = fn(): array => array_map(static fn(array $l): array => $l, $this->rows('SELECT DISTINCT url FROM shop_channel_links ORDER BY url'));
        $this->assertSame(array_values(array_unique(array_column($before, 'url'))), array_column($effective(), 'url'));

        $rows = implode("\n", array_map(static fn(string $v): string => 'SHIRT-' . strtoupper(str_replace(' / ', '-', $v)) . ',https://shopee.co.id/one', array_keys($variants)));
        $import("code,shopee\n{$rows}");
        $this->assertSame([['product_id' => null, 'url' => 'https://shopee.co.id/one']], $this->rows("SELECT k.product_id, k.url FROM shop_channel_links k JOIN shop_channels c ON c.id = k.channel_id JOIN shop_listings l ON l.id = k.listing_id WHERE c.slug = 'shopee' AND l.group_id IS NOT NULL"), 'one link for all variants');

        $this->assertRefused('Row 2: There is no active product with the code "NOPE". Row 3: "https://evil.example" is not an address on Shopee', static fn(Connection $db) => Channels::import($db, "code,shopee\nNOPE,\nCHAIR,https://evil.example\n"));
    }

    public function testViewsAndClicks(): void
    {
        $listing = $this->publish($id = $this->product('Chair'));
        $this->link($id, [['Shopee', 'https://shopee.co.id/x']]);
        $shopee = $this->channel('Shopee')['id'];
        foreach ([[$listing], [$listing], [$listing, $shopee], [$listing, $this->channel('Lazada')['id']], ['nonsense'], [$listing, "' OR 1=1"]] as $arguments) {
            Visits::count($this->db(), ...$arguments);
        }
        $row = Visits::report($this->db(), date('Y-m-d'))[0];
        $this->assertSame(['Chair', 2, 1, [$shopee => 1]], [$row['name'], $row['views'], $row['clicks'], $row['by_channel']], 'only links that exist count');
        $this->assertSame([], Visits::report($this->db(), date('Y-m-d', strtotime('+1 day'))));

        $this->sell('Lamp');
        $this->assertSame(['Chair', 'Lamp'], $this->names([], 'popular'));
        $this->publish($id, ['status' => 'draft']);
        Visits::count($this->db(), $listing);
        $this->assertSame(2, Visits::report($this->db(), date('Y-m-d'))[0]['views'], 'nobody can see it');
    }

    /** @return array{channel_id: string, product_id: ?string, url: string, price: ?string} */
    private function row(string $channel, string $url, ?string $product = null, ?string $price = null): array
    {
        return ['channel_id' => $this->channel($channel)['id'], 'product_id' => $product, 'url' => $url, 'price' => $price];
    }

    private function link(string $itemId, array $links): void
    {
        $rows = array_map(fn(array $link): array => $this->row(...$link), $links);
        Tx::run(static fn(Connection $db) => Channels::saveLinks($db, $itemId, $rows));
    }

    private function channel(string $name): array
    {
        return array_column(Channels::list($this->db()), null, 'name')[$name];
    }

    private function change(string $name, array $data): void
    {
        $channel = $this->channel($name);
        Tx::run(static fn(Connection $db): string => Channels::save($db, $channel['id'], $data + ['name' => $name, 'hosts' => json_decode($channel['hosts'], true), 'position' => (int) $channel['position'], 'is_active' => true]));
    }
}
