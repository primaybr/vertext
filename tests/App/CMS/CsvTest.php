<?php

declare(strict_types=1);

namespace Tests\App\CMS;

use App\CMS\Csv;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CsvTest extends TestCase
{
    #[DataProvider('cells')]
    public function testCell(mixed $input, mixed $expected): void
    {
        $this->assertSame($expected, Csv::cell($input));
    }

    public static function cells(): array
    {
        return [
            'formula'            => ['=HYPERLINK("http://x")', '\'=HYPERLINK("http://x")'],
            'plus'               => ['+1+cmd', "'+1+cmd"],
            'minus'              => ['-1+cmd', "'-1+cmd"],
            'at'                 => ['@SUM(A1)', "'@SUM(A1)"],
            'behind whitespace'  => [" \t=1+1", "' \t=1+1"],
            'tab'                => ["\tx", "'\tx"],
            'negative number'    => ['-12.50', '-12.50'],
            'plain text'         => ['a = b', 'a = b'],
            'email'              => ['me@example.test', 'me@example.test'],
            'null'               => [null, null],
        ];
    }

    public function testQuotesAndBackslashesSurvive(): void
    {
        $handle = fopen('php://memory', 'w+');
        Csv::put($handle, ['say "hi"', 'end\\', 'x']);
        rewind($handle);
        $this->assertSame(['say "hi"', 'end\\', 'x'], fgetcsv($handle, null, ',', '"', ''));
    }
}
