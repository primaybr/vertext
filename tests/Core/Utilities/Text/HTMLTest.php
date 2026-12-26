<?php

declare(strict_types=1);

namespace Tests\Core\Utilities\Text;

use Core\Utilities\Text\HTML;
use PHPUnit\Framework\TestCase;

final class HTMLTest extends TestCase
{
    public function testDataInScriptElementsKeepsItsSpaces(): void
    {
        $data = '{"name": "Shirt: M, L", "url": "https://shop.example/a", "note": "1 + 1 = 2 /* not a comment */"}';
        foreach (['type="application/ld+json"', 'type="application/json" id="data"'] as $attributes) {
            $this->assertStringContainsString($data, (new HTML())->minify("<p>a</p>\n<script {$attributes}>{$data}</script>"));
        }
        $this->assertStringContainsString('<script>var a=1;</script>', (new HTML())->minify("<script>var a = 1; // one\n</script>"), 'scripts are still made smaller');
    }
}