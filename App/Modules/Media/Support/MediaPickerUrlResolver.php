<?php

declare(strict_types=1);

namespace App\Modules\Media\Support;

/** Keeps the picker display lightweight while preserving the original selection URL. */
final class MediaPickerUrlResolver
{
    /** @return array{url: string, thumbnail_url: string} */
    public static function resolve(string $baseUrl, string $filename, ?string $thumbnailPath): array
    {
        $prefix = rtrim($baseUrl, '/') . '/uploads/media/';
        $url = $prefix . ltrim($filename, '/');

        return [
            'url' => $url,
            'thumbnail_url' => $thumbnailPath ? $prefix . ltrim($thumbnailPath, '/') : $url,
        ];
    }
}
