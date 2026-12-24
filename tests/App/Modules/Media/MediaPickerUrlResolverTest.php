<?php

declare(strict_types=1);

namespace Tests\App\Modules\Media;

use App\Modules\Media\Support\MediaPickerUrlResolver;
use PHPUnit\Framework\TestCase;

final class MediaPickerUrlResolverTest extends TestCase
{
    public function testReturnsThumbnailForPreviewAndOriginalForSelection(): void
    {
        $urls = MediaPickerUrlResolver::resolve('/cms', '2026/08/original.webp', '2026/08/thumb_original.webp');

        $this->assertSame('/cms/uploads/media/2026/08/original.webp', $urls['url']);
        $this->assertSame('/cms/uploads/media/2026/08/thumb_original.webp', $urls['thumbnail_url']);
    }

    public function testFallsBackToOriginalWhenNoThumbnailExists(): void
    {
        $urls = MediaPickerUrlResolver::resolve('', '2026/08/document.pdf', null);

        $this->assertSame('/uploads/media/2026/08/document.pdf', $urls['thumbnail_url']);
    }
}
