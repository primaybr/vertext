<?php

declare(strict_types=1);

namespace App\Modules\ThemeCustomizer;

use App\Theme\Fields;
use App\Theme\Sections;
use App\Theme\ThemeEngine;

/** The sections any page can have, and the landing page, which has nothing else. */
final class Blocks
{
    /** @return array<string, array> See App\Theme\Sections */
    public static function types(): array
    {
        $types = [
            'hero' => ['Hero', 'pi-image', [
                'headline' => Fields::text('Headline'), 'subheadline' => Fields::textarea('Text', 200),
                'cta_text' => Fields::text('Button text'), 'cta_link' => Fields::url('Button link'), 'image' => Fields::image('Background image'),
            ]],
            'feature-grid' => ['Feature Grid', 'pi-grid', [
                'headline' => Fields::text('Headline'), 'columns' => Fields::select('Columns', [2 => '2', 3 => '3', 4 => '4'], 3),
                'items'    => Fields::items('Features', ['icon' => Fields::text('Icon', 60, 'Such as pi-star.'), 'title' => Fields::text('Title'), 'text' => Fields::textarea('Text')]),
            ]],
            'testimonials' => ['Testimonials', 'pi-message', [
                'headline' => Fields::text('Headline'),
                'items'    => Fields::items('Quotes', ['quote' => Fields::textarea('Quote'), 'author' => Fields::text('Author'), 'role' => Fields::text('Role'), 'avatar' => Fields::image('Picture')]),
            ]],
            'gallery' => ['Gallery', 'pi-images', [
                'headline' => Fields::text('Headline'), 'items' => Fields::items('Pictures', ['image' => Fields::image('Picture'), 'alt' => Fields::text('Description', 160, 'For people who cannot see it.')]),
            ]],
            'cta-banner' => ['CTA Banner', 'pi-flag', [
                'headline' => Fields::text('Headline'), 'text' => Fields::textarea('Text'), 'button_text' => Fields::text('Button text'), 'button_link' => Fields::url('Button link'),
            ]],
            'rich-text' => ['Rich Text', 'pi-edit', ['html' => Fields::html('Text')]],
            'stats'     => ['Stats', 'pi-chart-bar', ['items' => Fields::items('Numbers', ['number' => Fields::text('Number', 40), 'label' => Fields::text('Label', 100)])]],
        ];
        array_walk($types, static function (array &$type, string $name): void {
            $type = ['label' => $type[0], 'icon' => $type[1], 'fields' => $type[2], 'view' => "modules/theme-customizer/front/landing/_block-{$name}"];
        });

        return $types;
    }

    /** What the landing page of a theme has until it is changed. */
    public static function seed(string $theme): array
    {
        $file = ROOT . 'App' . DS . 'Themes' . DS . basename($theme) . DS . 'landing-seed.json';
        $seed = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;

        return is_array($seed) ? $seed : [['type' => 'hero', 'headline' => 'Welcome', 'subheadline' => '', 'cta_text' => '', 'cta_link' => '', 'image' => '']];
    }

    /** Show the landing page of the active theme. */
    public static function render(string $baseUrl, array $data = []): void
    {
        $sections = Templates::sections(Contexts::SITE, 'home') ?? self::seed(ThemeEngine::activeTheme());
        ThemeEngine::render('modules/theme-customizer/front/landing/index', $data + [
            'sections' => Sections::html($sections, self::types(), null, Templates::isPreview()), 'baseUrl' => $baseUrl, 'preview' => Templates::isPreview(),
        ]);
    }
}
