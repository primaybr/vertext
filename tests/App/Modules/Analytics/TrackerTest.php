<?php

declare(strict_types=1);

namespace Tests\App\Modules\Analytics;

use App\Modules\Analytics\Tracker;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TrackerTest extends TestCase
{
    #[DataProvider('requests')]
    public function testOnlySuccessfulPageRequestsAreCounted(string $path, int|false $status, bool $expected): void
    {
        $this->assertSame($expected, Tracker::isCountable($path, $status));
    }

    public static function requests(): array
    {
        return [
            'page'               => ['/blog/some-post', 200, true],
            'status not set yet' => ['/blog/some-post', false, true],
            'dot in slug'        => ['/blog/php-8.5-review', 200, true],
            'not found'          => ['/missing', 404, false],
            'server error'       => ['/blog', 500, false],
            'asset'              => ['/assets/js/admin.js', 200, false],
            'favicon'            => ['/favicon.ico', 200, false],
            'dotfile'            => ['/.env', 200, false],
            'nested dotfile'     => ['/.git/config', 200, false],
        ];
    }
}
