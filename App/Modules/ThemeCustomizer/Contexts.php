<?php

declare(strict_types=1);

namespace App\Modules\ThemeCustomizer;

use App\CMS\ModuleLoader;
use App\Theme\Fields;
use App\Theme\Sections;
use App\Theme\ThemeEngine;

/**
 * The parts of the site that have an editor: the landing page, and those that enabled modules declare in module.json:
 *
 *   "customizer": { "label": "Shop", "permission": "shop.customize", "schema": "Customizer::schema", "preview": "Customizer::preview" }
 *
 * The slug of the module is the name of its context. "schema" returns
 *
 *   types      see App\Theme\Sections
 *   templates  by name: label, "sections" (names of the types it can have; '*' stands for the ones every page can have),
 *              "default" (the sections until something is saved), and optionally "required" (types that have to stay),
 *              "single" (one section that is always there, such as settings), "help",
 *              "pages" (name => label, what the preview can show of it)
 *
 * "preview" receives the name of the template, that of the page ('' for the first) and the base URL, and renders what a
 * visitor would see. Templates::sections() then returns the draft.
 */
final class Contexts
{
    public const SITE = 'site';

    /** @return array<string, array{label: string, permission: string}> By name */
    public static function all(): array
    {
        $all = [self::SITE => ['label' => 'Landing Page', 'permission' => 'theme-customizer.manage']];
        foreach (ModuleLoader::manifests() as $slug => $manifest) {
            if (isset($manifest['customizer'])) {
                $all[$slug] = ['label' => $manifest['customizer']['label'], 'permission' => $manifest['customizer']['permission']];
            }
        }

        return $all;
    }

    /**
     * @return ?array{name: string, label: string, permission: string, types: array, templates: array, preview: callable} Null when there is none
     */
    public static function get(string $name): ?array
    {
        $context = self::all()[$name] ?? null;
        if ($context === null) {
            return null;
        }
        if ($name === self::SITE) {
            return ['name' => $name] + $context + ['types' => Blocks::types(), 'templates' => ['home' => [
                'label' => 'Landing Page', 'sections' => array_keys(Blocks::types()), 'default' => Blocks::seed(ThemeEngine::activeTheme()),
                'help'  => 'Each theme has its own landing page. You are editing the one of the active theme.',
            ]], 'preview' => [self::class, 'previewLanding']];
        }
        $declared = ModuleLoader::manifests()[$name]['customizer'];
        $schema   = ModuleLoader::handler($name, $declared['schema'])();
        foreach ($schema['templates'] as $template => $settings) {
            if (in_array('*', $settings['sections'], true)) {
                $schema['templates'][$template]['sections'] = [...array_diff($settings['sections'], ['*']), ...array_keys(Blocks::types())];
            }
        }

        return ['name' => $name, 'types' => $schema['types'] + Blocks::types(), 'templates' => $schema['templates'], 'preview' => ModuleLoader::handler($name, $declared['preview'])] + $context;
    }

    /** Named, because the template cache cannot serialize a closure. */
    public static function previewLanding(string $template, string $page, string $baseUrl): void
    {
        Blocks::render($baseUrl, ['page_title' => 'Live Preview']);
    }

    /** Sections as this template may have them. */
    public static function clean(array $context, string $template, mixed $sections): array
    {
        $settings = $context['templates'][$template];
        $types    = array_intersect_key($context['types'], array_flip($settings['sections']));
        if ($settings['single'] ?? false) {
            $name  = $settings['sections'][0];
            $found = array_values(array_filter(is_array($sections) ? $sections : [], static fn(mixed $section): bool => is_array($section) && ($section['type'] ?? '') === $name));

            return [['type' => $name] + Fields::clean($types[$name]['fields'], $found[0] ?? [])];
        }

        return Sections::clean($types, $sections, $settings['required'] ?? []);
    }
}
