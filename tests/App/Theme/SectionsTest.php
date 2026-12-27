<?php

declare(strict_types=1);

namespace Tests\App\Theme;

use App\Theme\Fields;
use App\Theme\Sections;
use PHPUnit\Framework\TestCase;

final class SectionsTest extends TestCase
{
    public function testOnlyWhatAFieldAllowsIsKept(): void
    {
        $fields = [
            'text' => Fields::text('Text', 5), 'link' => Fields::url('Link'), 'size' => Fields::select('Size', ['s' => 'S', 2 => 'Two'], 's'), 'count' => Fields::number('Count', 1, 10, 4),
            'on'   => Fields::check('On', true), 'until' => Fields::moment('Until'), 'list' => Fields::items('List', ['name' => Fields::text('Name')], 2),
        ];
        $this->assertSame(['text' => '', 'link' => '', 'size' => 's', 'count' => 4, 'on' => true, 'until' => '', 'list' => []], $defaults = Fields::defaults($fields));
        foreach ([null, 'x', [], ['text' => null, 'size' => null]] as $nothing) {
            $this->assertSame($defaults, Fields::clean($fields, $nothing));
        }
        $this->assertSame(
            ['text' => 'a & b', 'link' => '/x', 'size' => 2, 'count' => 10, 'on' => false, 'until' => '2026-12-31T23:59', 'list' => [['name' => 'A'], ['name' => '']]],
            Fields::clean($fields, ['text' => ' <i>a & bcdef</i>', 'link' => '/x', 'size' => '2', 'count' => '99', 'on' => '0', 'until' => '2026-12-31T23:59', 'list' => ['k' => ['name' => 'A', 'x' => 1], 'text', ['name' => 'C']], 'extra' => 1])
        );
        $this->assertSame($defaults + [], Fields::clean($fields, ['text' => ['x'], 'link' => 'javascript:alert(1)', 'size' => '3', 'count' => 'many', 'on' => true, 'until' => '2026-02-31T10:00', 'list' => 'x']));
        foreach (['', 'soon', '2026-01-01', '2026-01-01T10:00:00', "2026-01-01T10:00\0"] as $text) {
            $this->assertSame(['until' => ''], Fields::clean(['until' => $fields['until']], ['until' => $text]));
        }
    }

    public function testAPageKeepsWhatItNeeds(): void
    {
        $types = ['main' => ['fields' => [], 'once' => true], 'text' => ['fields' => ['body' => Fields::text('Body')]]];
        $this->assertSame([['type' => 'main']], Sections::clean($types, 'nonsense', ['main']));
        $this->assertSame(
            [['type' => 'text', 'body' => 'a'], ['type' => 'main'], ['type' => 'text', 'hidden' => true, 'body' => '']],
            Sections::clean($types, [['type' => 'text', 'body' => 'a'], ['type' => 'main', 'hidden' => true], ['type' => 'main'], ['type' => ['x']], ['type' => 'text', 'hidden' => true]], ['main'])
        );
        $many = Sections::clean($types, array_fill(0, 100, ['type' => 'text']), ['main']);
        $this->assertSame([40, 'main'], [count($many), end($many)['type']]);
        $many = Sections::clean($types, [...array_fill(0, 60, ['type' => 'text']), ['type' => 'main'], ['type' => 'text']], ['main']);
        $this->assertSame([40, 'main'], [count($many), end($many)['type']], 'what is needed is not among those cut off');
    }

    public function testThePreviewSaysWhySomethingIsMissing(): void
    {
        $types    = ['row' => ['label' => 'Row <1>', 'fields' => [], 'view' => 'no/such/view']];
        $sections = [['type' => 'row', 'hidden' => true], ['type' => 'gone'], ['type' => 'row']];
        $this->assertSame('', Sections::html($sections, $types, static fn(array $section): string => 'Nothing <here>.'));
        $html = Sections::html($sections, $types, static fn(array $section): string => 'Nothing <here>.', true);
        $this->assertStringContainsString('data-tc-section="0" data-tc-label="Row &lt;1&gt;"', $html);
        $this->assertStringContainsString('Hidden from visitors.', $html);
        $this->assertStringContainsString('data-tc-section="2"', $html);
        $this->assertStringContainsString('Nothing &lt;here&gt;.', $html);
        $this->assertStringNotContainsString('data-tc-section="1"', $html);
    }
}
