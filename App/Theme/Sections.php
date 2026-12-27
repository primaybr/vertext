<?php

declare(strict_types=1);

namespace App\Theme;

/**
 * Pages made of sections. A section is an array with its "type" and the values of the fields of that type; a type is
 *
 *   ['label' => 'Banner', 'icon' => 'pi-image', 'view' => 'modules/shop/front/sections/banner', 'fields' => [see Fields],
 *    'once' => true]   // cannot be added a second time
 */
final class Sections
{
    private const MAX = 40;

    /**
     * Sections as they may be saved: only these types, and only the fields they have.
     *
     * @param array<string, array> $types    Type by name
     * @param list<string>         $required Types the page cannot do without; a missing one is put at the end
     */
    public static function clean(array $types, mixed $sections, array $required = []): array
    {
        $clean = $have = [];
        foreach (is_array($sections) ? $sections : [] as $section) {
            $name = is_array($section) && is_string($section['type'] ?? null) ? $section['type'] : '';
            $type = $types[$name] ?? null;
            if ($type === null || (isset($have[$name]) && ($type['once'] ?? false))) {
                continue;
            }
            $needed = array_diff($required, array_keys($have)); // there is always room for these
            if (!in_array($name, $needed, true) && count($clean) >= self::MAX - count($needed)) {
                continue;
            }
            $have[$name] = true;
            $hidden      = !in_array($name, $required, true) && ($section['hidden'] ?? false) === true;
            $clean[]     = ['type' => $name] + ($hidden ? ['hidden' => true] : []) + Fields::clean($type['fields'], $section);
        }
        foreach (array_diff($required, array_keys($have)) as $name) {
            $clean[] = ['type' => $name] + Fields::defaults($types[$name]['fields']);
        }

        return $clean;
    }

    /**
     * @param array<string, array>                     $types   Type by name
     * @param ?callable(array<string, mixed>): (array|string) $data What the view needs besides the section, which it gets as $block.
     *                                                          A text says why there is nothing to show; only the preview has it
     * @param bool                                     $preview Mark each section, so that the editor can find it
     */
    public static function html(array $sections, array $types, ?callable $data = null, bool $preview = false): string
    {
        $all = '';
        foreach ($sections as $i => $section) {
            $type = $types[$section['type'] ?? ''] ?? null;
            if ($type === null || (!$preview && ($section['hidden'] ?? false))) {
                continue;
            }
            $section += Fields::defaults($type['fields']);
            $more     = match (true) {
                $section['hidden'] ?? false => 'Hidden from visitors.',
                $data === null              => [],
                default                     => $data($section),
            };
            $html = is_array($more) ? ThemeEngine::partial($type['view'], $more + ['block' => $section]) : '';
            if ($preview) {
                $label = htmlspecialchars($type['label']);
                $html  = "<div class=\"tc-section\" data-tc-section=\"{$i}\" data-tc-label=\"{$label}\">"
                    . (trim($html) !== '' ? $html : "<p class=\"tc-section-empty\"><strong>{$label}</strong> " . htmlspecialchars(is_string($more) ? $more : 'Nothing to show yet.') . '</p>') . '</div>';
            }
            $all .= $html;
        }

        return $all;
    }
}
