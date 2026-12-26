<?php

declare(strict_types=1);

namespace Tests\App\Modules\Media;

use App\Modules\Media\Module;
use App\Modules\Media\Support\Images;
use Core\Model;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\App\Support\DatabaseTestCase;
use Tests\App\Support\FixtureModule;

final class ImagesTest extends DatabaseTestCase
{
    private const DIR = '2001/01/';

    protected function setUp(): void
    {
        parent::setUp();
        if (!function_exists('imagewebp')) {
            $this->markTestSkipped('GD with WebP support is needed.');
        }
        (new Module())->install((new Model('settings'))->db);
        FixtureModule::load('Media');
        $this->truncate(['media_files', 'jobs']);
        @mkdir(self::path(''), 0755, true);
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob(self::path('*')) ?: []);
        @rmdir(rtrim(self::path(''), '/'));
        @rmdir(dirname(self::path('')));
        \App\CMS\ModuleLoader::refresh();
        parent::tearDown();
    }

    #[DataProvider('widths')]
    public function testEveryImageGetsTheSizesItNeeds(int $width, int $height, int $keptWidth, ?array $medium): void
    {
        $this->draw('a.webp', $width, $height);
        $made = Images::process(self::DIR . 'a.webp');

        $this->assertSame([$keptWidth, $width !== $keptWidth], [$made['width'], $made['resized']]);
        $this->assertSame([$keptWidth, $made['height']], $this->dimensions('a.webp'));
        $this->assertSame(self::DIR . 'thumb_a.webp', $made['thumbnail_path']);
        $this->assertSame([400, 400], $this->dimensions('thumb_a.webp'));
        if ($medium === null) {
            $this->assertSame(self::DIR . 'a.webp', $made['medium_path'], 'small enough already');
            $this->assertFileDoesNotExist(self::path('medium_a.webp'));
        } else {
            $this->assertSame(self::DIR . 'medium_a.webp', $made['medium_path']);
            $this->assertSame($medium, $this->dimensions('medium_a.webp'));
        }
    }

    public static function widths(): array
    {
        return ['very wide' => [2400, 1200, 1920, [800, 400]], 'wide' => [1000, 500, 1000, [800, 400]], 'exact' => [800, 300, 800, null], 'small' => [120, 90, 120, null]];
    }

    #[DataProvider('extensions')]
    public function testTransparencyIsKept(string $extension): void
    {
        $this->draw("clear.{$extension}", 1000, 1000, transparent: true);
        Images::process(self::DIR . "clear.{$extension}");
        foreach (['thumb_', 'medium_'] as $prefix) {
            $image = Images::load(self::path("{$prefix}clear.{$extension}"));
            $this->assertSame(127, (imagecolorat($image, 5, 5) >> 24) & 0x7F, "{$prefix}: the corner stays see-through");
            $this->assertLessThan(5, (imagecolorat($image, (int) (imagesx($image) / 2), (int) (imagesy($image) / 2)) >> 24) & 0x7F, "{$prefix}: the middle stays solid");
        }
    }

    public static function extensions(): array
    {
        return ['PNG' => ['png'], 'WebP' => ['webp']];
    }

    public function testAnImageThatBecameSmallerLosesItsMediumSize(): void
    {
        $this->draw('a.webp', 1000, 500);
        Images::process(self::DIR . 'a.webp');
        $this->draw('a.webp', 300, 300);
        $this->assertSame(self::DIR . 'a.webp', Images::process(self::DIR . 'a.webp')['medium_path']);
        $this->assertFileDoesNotExist(self::path('medium_a.webp'));
    }

    public function testExistingImagesAreDoneInTheBackground(): void
    {
        foreach (range(1, 21) as $n) {
            $this->draw("{$n}.webp", $n === 1 ? 900 : 10, 10);
            $this->record("{$n}.webp", 'image/webp');
        }
        $gone = $this->record('gone.webp', 'image/webp');
        $text = $this->record('notes.pdf', 'application/pdf');

        $db = (new Model('settings'))->db;
        $db->query('ALTER TABLE media_files DROP COLUMN medium_path');
        $db->execute();
        (new Module())->upgrade($db, '0.1.0');
        $this->assertSame(['done' => 2, 'failed' => 0], \App\CMS\Jobs::work(30), 'in batches');

        $paths = array_column((new Model('media_files'))->select('id, filename, medium_path')->get(), null, 'filename');
        $this->assertSame(self::DIR . 'medium_1.webp', $paths[self::DIR . '1.webp']['medium_path']);
        $this->assertSame(self::DIR . '2.webp', $paths[self::DIR . '2.webp']['medium_path']);
        $this->assertSame(self::DIR . 'gone.webp', $paths[self::DIR . 'gone.webp']['medium_path'], 'a missing file is not tried forever');
        $this->assertNull($paths[self::DIR . 'notes.pdf']['medium_path']);
        $this->assertNotSame($gone, $text);
    }

    public function testBrowsersCanChooseTheSize(): void
    {
        $this->record('wide.webp', 'image/webp', ['width' => 1600, 'medium_path' => self::DIR . 'medium_wide.webp']);
        $this->record('small.webp', 'image/webp', ['width' => 300, 'medium_path' => self::DIR . 'small.webp']);
        $this->record('waiting.webp', 'image/webp', ['width' => 1600]);
        $url = '/cms/uploads/media/' . self::DIR;

        $this->assertSame(
            [$url . 'wide.webp' => "{$url}medium_wide.webp 800w, {$url}wide.webp 1600w"],
            Images::srcsets([$url . 'wide.webp', $url . 'small.webp', $url . 'waiting.webp', 'https://example.com/other.png', '', null])
        );
        $this->assertSame([], Images::srcsets([]));
    }

    public function testDeletingRemovesEverySize(): void
    {
        $this->draw('a.webp', 1000, 500);
        $made = Images::process(self::DIR . 'a.webp');
        Images::delete(['filename' => self::DIR . 'a.webp'] + $made);
        $this->assertSame([], glob(self::path('*')));
    }

    private static function path(string $name): string
    {
        return ROOT . 'Public/uploads/media/' . self::DIR . $name;
    }

    private function draw(string $name, int $width, int $height, bool $transparent = false): void
    {
        $image = imagecreatetruecolor($width, $height);
        imagealphablending($image, false);
        imagefilledrectangle($image, 0, 0, $width, $height, imagecolorallocatealpha($image, 0, 0, 0, $transparent ? 127 : 0));
        imagefilledellipse($image, intdiv($width, 2), intdiv($height, 2), intdiv($width, 2), intdiv($height, 2), imagecolorallocate($image, 200, 30, 30));
        imagesavealpha($image, true);
        str_ends_with($name, 'png') ? imagepng($image, self::path($name)) : imagewebp($image, self::path($name));
    }

    /** @return array{0: int, 1: int} */
    private function dimensions(string $name): array
    {
        return array_slice(getimagesize(self::path($name)), 0, 2);
    }

    private function record(string $name, string $type, array $more = []): string
    {
        return (string) (new Model('media_files'))->save($more + ['filename' => self::DIR . $name, 'original_name' => $name, 'mime_type' => $type, 'size' => 1]);
    }
}
