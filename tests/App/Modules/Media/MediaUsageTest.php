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
        foreach (['Media', 'Gallery', 'Pages'] as $module) {
            (new ("App\\Modules\\{$module}\\Module")())->install($db);
        }
        \App\Modules\ThemeCustomizer\LandingBlocksHelper::ensureSchema();
        $this->truncate(['media_files', 'galleries', 'posts', 'pages', 'theme_landing_blocks']);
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

        $this->assertSame(['Post "By id"', 'Page "By thumbnail"', 'Album "Trip"', 'Theme "default"'], MediaUsage::find([$used]));
        $this->assertSame([], MediaUsage::find([$unused]));
        $this->assertSame([], MediaUsage::find([]));
        $this->assertSame('', MediaUsage::warning([$unused]));
        $this->assertStringContainsString('Post "By id", Page "By thumbnail" and 2 more', MediaUsage::warning([$unused, $used], 2));
    }

    private function file(string $name): string
    {
        return (string) (new Model('media_files'))->save([
            'filename' => $name, 'thumbnail_path' => dirname($name) . '/thumb_' . basename($name),
            'original_name' => basename($name), 'mime_type' => 'image/png', 'size' => 1,
        ]);
    }
}
