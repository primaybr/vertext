<?php

declare(strict_types=1);

namespace Tests\App\CMS;

use App\CMS\Vault;
use PHPUnit\Framework\TestCase;

final class VaultTest extends TestCase
{
    protected function setUp(): void
    {
        putenv('ENCRYPTION_KEY=' . str_repeat('k', 32));
    }

    protected function tearDown(): void
    {
        putenv('ENCRYPTION_KEY');
    }

    public function testOpensOnlyWhatWasSealedForTheSamePurposeWithTheSameKey(): void
    {
        $sealed = Vault::seal('3174 0101', 'employee.national_id');
        $this->assertStringNotContainsString('3174', $sealed);
        $this->assertNotSame($sealed, Vault::seal('3174 0101', 'employee.national_id'), 'equal values do not look equal');
        $this->assertSame('3174 0101', Vault::open($sealed, 'employee.national_id'));
        $this->assertNull(Vault::open($sealed, 'employee.bank_account'));

        $raw     = base64_decode(substr($sealed, 3));
        $raw[-1] = chr(ord($raw[-1]) ^ 1);
        $this->assertNull(Vault::open('v1:' . base64_encode($raw), 'employee.national_id'), 'changed data');
        foreach (['', 'plain', 'v1:', 'v1:!!', 'v1:AAAA'] as $broken) {
            $this->assertNull(Vault::open($broken, 'employee.national_id'));
        }

        putenv('ENCRYPTION_KEY=' . str_repeat('x', 32));
        $this->assertNull(Vault::open($sealed, 'employee.national_id'), 'another key');
    }

    public function testRefusesAShortKey(): void
    {
        putenv('ENCRYPTION_KEY=short');
        $this->expectExceptionMessage('at least 32');
        Vault::seal('x', 'y');
    }

    public function testMakesItsOwnKeyFileOnce(): void
    {
        if (is_file(Vault::keyFile())) {
            $this->markTestSkipped('This folder has a real key, which is left alone.');
        }
        putenv('ENCRYPTION_KEY');
        try {
            $this->assertNull(Vault::open('v1:' . base64_encode(str_repeat('a', 40)), 'x'));
            $this->assertFileDoesNotExist(Vault::keyFile(), 'reading never makes a key');
            $sealed = Vault::seal('secret', 'x');
            $key    = file_get_contents(Vault::keyFile());
            $this->assertSame(65, strlen($key));
            $this->assertSame('secret', Vault::open($sealed, 'x'));
            Vault::seal('again', 'x');
            $this->assertSame($key, file_get_contents(Vault::keyFile()));
        } finally {
            @unlink(Vault::keyFile());
        }
    }
}
