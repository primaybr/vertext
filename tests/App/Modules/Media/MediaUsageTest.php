<?php

declare(strict_types=1);

namespace Tests\App\Modules\Media;

use App\Modules\Media\Support\MediaUsage;
use Core\Model;
use Tests\App\Support\DatabaseTestCase;

final class MediaUsageTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $db = (new Model('settings'))->db;
        foreach (['Media', 'Gallery', 'Pages', 'Catalog'] as $module) {
            (new ("App\\Modules\\{$module}\\Module")())->install($db);
        }
        \App\Modules\ThemeCustomizer\LandingBlocksHelper::ensureSchema();
        $this->truncate(['media_files', 'galleries', 'posts', 'pages', 'theme_landing_blocks', 'erp_products', 'catalog_product_groups', 'erp_product_categories']);
    }

    public function testEveryPlaceThatShowsTheFileIsListedOnce(): void
    {
        $used   = $this->file('2026/01/photo_1.png');
        $unused = $this->file('2026/01/photoX1.png'); // "_" in a name must not match any character
        $url    = '/uploads/media/2026/01/photo_1.png';

        (new Model('posts'))->save(['title' => 'By id', 'slug' => 'a', 'status' => 'draft', 'featured_image_id' => $used, 'body' => "<img src=\"{$url}\">"]);
        (new Model('posts'))->save(['title' => 'Trashed', 'slug' => 'b', 'status' => 'draft', 'featured_image_id' => $used, 'deleted_at' => date('Y-m-d H:i:s')]);
        (new Model('pages'))->save(['title' => 'By thumbnail', 'slug' => 'c', 'content' => '<img src="/uploads/media/2026/01/thumb_photo_1.png">']);
        (new Model('theme_landing_blocks'))->save(['theme_slug' => 'default', 'blocks' => json_encode([['image' => $url]])]);
        $album = (string) (new Model('galleries'))->save(['title' => 'Trip', 'slug' => 'd', 'cover_image_id' => $used]);
        (new Model('gallery_items'))->save(['gallery_id' => $album, 'media_file_id' => $used]);

        $this->assertSame(['Post "By id"', 'Album "Trip"', 'Page "By thumbnail"', 'Theme "default"'], MediaUsage::find([$used]));
        $this->assertSame([], MediaUsage::find([$unused]));
        $this->assertSame([], MediaUsage::find([]));
        $this->assertSame('', MediaUsage::warning([$unused]));
        $this->assertStringContainsString('Post "By id", Album "Trip" and 2 more', MediaUsage::warning([$unused, $used], 2));
    }

    public function testProductsAndCategoriesCountEvenWhileTheirModuleIsDisabled(): void
    {
        [$used, $unused] = [$this->file('2026/01/a.png'), $this->file('2026/01/b.png')];
        (new Model('media_files'))->where('id', $unused)->update(['medium_path' => '2026/01/medium_b.png']);
        $unit   = (string) (new Model('erp_units'))->select('id')->get(1)['id'];
        $images = json_encode([$this->file('2026/01/c.png'), $used]);
        (new Model('erp_products'))->save(['code' => 'A-1', 'name' => 'Shirt', 'unit_id' => $unit, 'images' => $images]);
        (new Model('catalog_product_groups'))->save(['name' => 'Shirts', 'images' => $images]);
        (new Model('erp_product_categories'))->save(['name' => 'Clothes', 'image_id' => $used]);

        $this->assertSame(['Product "Shirt"', 'Product with variants "Shirts"', 'Product category "Clothes"'], MediaUsage::find([$used]));
        $this->assertSame([], MediaUsage::find([$unused]));

        (new Model('pages'))->save(['title' => 'Medium', 'slug' => 'm', 'content' => '<img src="/uploads/media/2026/01/medium_b.png">']);
        $this->assertSame(['Page "Medium"'], MediaUsage::find([$unused]));
    }

    private function file(string $name): string
    {
        return (string) (new Model('media_files'))->save([
            'filename' => $name, 'thumbnail_path' => dirname($name) . '/thumb_' . basename($name),
            'original_name' => basename($name), 'mime_type' => 'image/png', 'size' => 1,
        ]);
    }
}
