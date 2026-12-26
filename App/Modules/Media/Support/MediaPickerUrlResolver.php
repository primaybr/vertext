<?php

declare(strict_types=1);

namespace App\Modules\Media\Support;

/** Keeps the picker display lightweight while preserving the original selection URL. */
final class MediaPickerUrlResolver
{
    /** @return array{url: string, medium_url: string, thumbnail_url: string} A size that does not exist has the address of the original */
    public static function resolve(string $baseUrl, string $filename, ?string $thumbnailPath, ?string $mediumPath = null): array
    {
        $prefix = rtrim($baseUrl, '/') . '/uploads/media/';
        $url = $prefix . ltrim($filename, '/');

        return [
            'url' => $url,
            'medium_url' => $mediumPath ? $prefix . ltrim($mediumPath, '/') : $url,
            'thumbnail_url' => $thumbnailPath ? $prefix . ltrim($thumbnailPath, '/') : $url,
        ];
    }
}
