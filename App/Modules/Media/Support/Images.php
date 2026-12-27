<?php

declare(strict_types=1);

namespace App\Modules\Media\Support;

use App\CMS\Auth;
use App\CMS\Jobs;
use App\CMS\PageCache;
use Core\Database\Connection;
use Core\Model;

/**
 * The sizes of an image in the media library: the original (at most 1920 px wide), a medium one for phones and
 * lists, and a square thumbnail. Files are named by their path below Public/uploads/media, as in the table.
 */
final class Images
{
    public const EXTENSIONS   = ['jpg', 'jpeg', 'png', 'webp'];
    public const MEDIUM_WIDTH = 800;

    private const MAX_WIDTH  = 1920;
    private const THUMB_SIZE = 400;
    private const BATCH      = 20;

    public static function path(string $filename): string
    {
        return ROOT . 'Public' . DS . 'uploads' . DS . 'media' . DS . str_replace('/', DS, $filename);
    }

    /**
     * Scale the original down if it is too wide, and create the other sizes.
     *
     * @return array{resized: bool, width: int, height: int, thumbnail_path: string, medium_path: string}|null Null when the file cannot be read or written
     */
    public static function process(string $filename): ?array
    {
        $image = self::load(self::path($filename));
        if (!$image) {
            return null;
        }

        $resized = imagesx($image) > self::MAX_WIDTH;
        if ($resized) {
            $image = self::toWidth($image, self::MAX_WIDTH);
            self::save($image, self::path($filename));
        }
        [$width, $height] = [imagesx($image), imagesy($image)];

        // The largest square in the middle
        $side  = min($width, $height);
        $thumb = self::copy($image, intdiv($width - $side, 2), intdiv($height - $side, 2), $side, $side, self::THUMB_SIZE, self::THUMB_SIZE);
        $name  = self::sibling($filename, 'thumb_');
        if (!self::save($thumb, self::path($name))) {
            return null;
        }

        return ['resized' => $resized, 'width' => $width, 'height' => $height, 'thumbnail_path' => $name, 'medium_path' => self::medium($filename, $image)];
    }

    /**
     * Create the medium size.
     *
     * @param  \GdImage|null $image When it is loaded already
     * @return string Its name, or that of the original when that is small enough or cannot be read
     */
    public static function medium(string $filename, ?\GdImage $image = null): string
    {
        $name  = self::sibling($filename, 'medium_');
        $image = $image ?? self::load(self::path($filename));
        if ($image && imagesx($image) > self::MEDIUM_WIDTH && self::save(self::toWidth($image, self::MEDIUM_WIDTH), self::path($name))) {
            return $name;
        }
        if (is_file(self::path($name))) {
            unlink(self::path($name)); // from before the original was cropped
        }

        return $filename;
    }

    /** Job "media.medium": the medium size of images that were there before it existed. */
    public static function fillMissing(): void
    {
        $files = (new Model('media_files'))->select('id, filename')->whereNull('medium_path')
            ->whereRaw("mime_type LIKE 'image/%'")->limitOffset(self::BATCH, 0)->get() ?: [];
        foreach ($files as $file) {
            (new Model('media_files'))->where('id', $file['id'])->update(['medium_path' => self::medium($file['filename'])]);
        }
        if (count($files) === self::BATCH) {
            Jobs::push('media.medium');
        } elseif ($files !== []) {
            PageCache::flushPages();
        }
    }

    /**
     * For the srcset attribute of images that content refers to by address.
     *
     * @param  list<?string> $urls Such as "/uploads/media/2026/01/photo.webp"
     * @return array<string, string> Only for those with more than one size, by address
     */
    public static function srcsets(array $urls): array
    {
        $roots = [];
        foreach ($urls as $url) {
            if (preg_match('#^(.*/uploads/media/)([\w./-]+)$#D', (string) $url, $match)) {
                $roots[$url] = [$match[1], $match[2]];
            }
        }
        if ($roots === []) {
            return [];
        }

        $names = array_values(array_unique(array_column($roots, 1)));
        $files = array_column((new Model('media_files'))->whereIn(['filename' => $names])->get() ?: [], null, 'filename');
        $sets  = [];
        foreach ($roots as $url => [$root, $name]) {
            $medium = $files[$name]['medium_path'] ?? $name; // the column is missing until the module is updated
            if ($medium !== $name && (int) $files[$name]['width'] > self::MEDIUM_WIDTH) {
                $sets[$url] = "{$root}{$medium} " . self::MEDIUM_WIDTH . "w, {$url} {$files[$name]['width']}w";
            }
        }

        return $sets;
    }

    /**
     * Copy an image that comes with a module into the media library.
     *
     * @param  string $name Shown in the library
     * @return string|null Its id, or null when the file cannot be read or written
     */
    public static function add(Connection $db, string $source, string $name, string $alt = ''): ?string
    {
        $filename = date('Y/m/Ymd') . '_' . bin2hex(random_bytes(8)) . '.' . self::extension($source);
        $path     = self::path($filename);
        if (!in_array(self::extension($source), self::EXTENSIONS, true) || (!is_dir(dirname($path)) && !@mkdir(dirname($path), 0755, true) && !is_dir(dirname($path))) || !@copy($source, $path)) {
            return null;
        }
        $sizes = self::process($filename);
        if ($sizes === null) {
            self::delete(['filename' => $filename]);

            return null;
        }

        return (string) Model::on($db, 'media_files')->save([
            'filename' => $filename, 'original_name' => $name, 'mime_type' => (string) mime_content_type($path), 'size' => (int) filesize($path), 'alt_text' => $alt, 'created_by' => Auth::id(),
        ] + $sizes);
    }

    /** Delete images with their files. @param list<string> $ids */
    public static function discard(Connection $db, array $ids): void
    {
        foreach ($ids === [] ? [] : (Model::on($db, 'media_files')->whereIn(['id' => $ids])->get() ?: []) as $file) {
            Model::on($db, 'media_files')->where('id', $file['id'])->delete();
            self::delete($file);
        }
    }

    /** @param array $file Row of media_files */
    public static function delete(array $file): void
    {
        foreach (array_unique(array_filter([$file['filename'], $file['thumbnail_path'] ?? null, $file['medium_path'] ?? null])) as $name) {
            if (is_file(self::path($name))) {
                @unlink(self::path($name));
            }
        }
    }

    public static function load(string $path): \GdImage|false
    {
        if (!is_file($path) || !is_readable($path)) {
            return false;
        }
        $image = match (self::extension($path)) {
            'jpg', 'jpeg' => @imagecreatefromjpeg($path),
            'png'         => @imagecreatefrompng($path),
            'webp'        => @imagecreatefromwebp($path),
            default       => false,
        };
        if ($image) {
            imagepalettetotruecolor($image); // WebP has no palette
        }

        return $image;
    }

    /** In the format of the file name. */
    public static function save(\GdImage $image, string $path): bool
    {
        imagesavealpha($image, true);

        return match (self::extension($path)) {
            'jpg', 'jpeg' => @imagejpeg($image, $path, 85),
            'png'         => @imagepng($image, $path, 6),
            'webp'        => @imagewebp($image, $path, 85),
            default       => false,
        };
    }

    private static function extension(string $path): string
    {
        return strtolower(pathinfo($path, PATHINFO_EXTENSION));
    }

    private static function sibling(string $filename, string $prefix): string
    {
        return dirname($filename) . '/' . $prefix . basename($filename);
    }

    private static function toWidth(\GdImage $image, int $width): \GdImage
    {
        [$w, $h] = [imagesx($image), imagesy($image)];

        return self::copy($image, 0, 0, $w, $h, $width, max(1, (int) round($h * $width / $w)));
    }

    /** A part of an image in a new size, with its transparency. */
    private static function copy(\GdImage $image, int $x, int $y, int $w, int $h, int $width, int $height): \GdImage
    {
        $copy = imagecreatetruecolor($width, $height);
        imagealphablending($copy, false);
        imagecopyresampled($copy, $image, 0, 0, $x, $y, $width, $height, $w, $h);

        return $copy;
    }
}
