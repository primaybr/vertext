<?php

declare(strict_types=1);

namespace Tests\App\CMS;

use App\CMS\PageCache;
use PHPUnit\Framework\TestCase;

final class PageCacheFragmentTest extends TestCase
{
    private const NAME = 'phpunit-fragment';

    protected function setUp(): void
    {
        PageCache::forgetFragment(self::NAME);
    }

    protected function tearDown(): void
    {
        PageCache::forgetFragment(self::NAME);
        @unlink($this->file() . '.lock');
    }

    public function testValueIsProducedOnceThenServedFromCache(): void
    {
        $calls   = 0;
        $produce = function () use (&$calls): array {
            return ['n' => ++$calls];
        };

        $this->assertSame(['n' => 1], PageCache::remember(self::NAME, $produce));
        $this->assertSame(['n' => 1], PageCache::remember(self::NAME, $produce));
        $this->assertSame(1, $calls);
    }

    public function testStaleCopyIsServedWhileAnotherRequestRebuilds(): void
    {
        PageCache::remember(self::NAME, static fn(): string => 'old');
        touch($this->file(), time() - 7200);
        clearstatcache();

        $lock = fopen($this->file() . '.lock', 'c');
        flock($lock, LOCK_EX);

        try {
            $value = PageCache::remember(self::NAME, function (): never {
                $this->fail('Must not rebuild while another request holds the lock.');
            }, 60);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }

        $this->assertSame('old', $value);
    }

    public function testLockIsReleasedWhenProducingFails(): void
    {
        try {
            PageCache::remember(self::NAME, static fn() => throw new \RuntimeException('boom'));
            $this->fail('The exception must propagate.');
        } catch (\RuntimeException) {
        }

        $this->assertSame('ok', PageCache::remember(self::NAME, static fn(): string => 'ok'));
    }

    private function file(): string
    {
        return ROOT . 'Cache' . DS . 'fragments' . DS . self::NAME . '.json';
    }
}
