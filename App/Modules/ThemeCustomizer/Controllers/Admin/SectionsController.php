<?php

declare(strict_types=1);

namespace App\Modules\ThemeCustomizer\Controllers\Admin;

use App\CMS\Auth;
use App\CMS\ModuleLoader;
use App\Controllers\Admin\CrudController;
use App\Modules\ThemeCustomizer\Contexts;
use App\Modules\ThemeCustomizer\Templates;
use App\Modules\ThemeCustomizer\ThemeCustomizerHelper;
use App\Theme\ThemeEngine;
use Core\Database\Connection;
use Core\Model;

/** The editor for pages made of sections: the landing page, and what modules add. Each has a permission of its own. */
class SectionsController extends CrudController
{
    protected string $module = 'theme-customizer';

    public function index(string $name, string $template = ''): void
    {
        $context  = $this->context($name);
        $template = $this->template($context, $template);
        $settings = $context['templates'][$template];
        $this->session->set($this->stageKey($context, $template), null); // what an earlier visit left unsaved is gone

        $this->adminRender('modules/theme-customizer/admin/theme-customizer/sections', [
            'context'  => $context,
            'current'  => $template,
            'settings' => $settings,
            'states'   => Templates::states($name),
            'editing'  => $editing = Templates::editing($context, $template),
            'editor'   => [
                'sections' => $editing['sections'], 'revision' => $editing['revision'], 'state' => $editing['state'],
                'single'   => $settings['single'] ?? false, 'required' => $settings['required'] ?? [],
                'types'    => array_map(static fn(string $type): array => ['name' => $type, 'fields' => self::forEditor($context['types'][$type]['fields'])] + $context['types'][$type], $settings['sections']),
                'base'     => "{$this->baseUrl}/admin/theme-customizer/sections/{$name}/{$template}",
                'media'    => ModuleLoader::isEnabled('media') && Auth::can('media.view'),
            ],
            'isUsed'   => $name !== Contexts::SITE || ($this->db('settings')->select('value')->where('key', 'landing_blocks_enabled')->where('grp', 'theme-customizer')->get(1)['value'] ?? '0') === '1',
            'canStyle' => Auth::can('theme-customizer.manage'),
            'theme'    => array_column(ThemeEngine::discover(), 'name', 'slug')[ThemeEngine::activeTheme()] ?? ThemeEngine::activeTheme(),
        ], "{$context['label']} Customizer", $name === Contexts::SITE ? 'theme-customizer' : $name);
    }

    /** The page as visitors would see it with the draft, for the frame next to the editor. */
    public function preview(string $name, string $template): void
    {
        $context  = $this->context($name);
        $template = $this->template($context, $template);
        $page     = $this->query('page');
        ThemeCustomizerHelper::allowPreviewFrame();
        header('Cache-Control: no-store');

        $unsaved = $this->session->get($this->stageKey($context, $template));
        Templates::preview(is_array($unsaved) ? ["{$name}/{$template}" => $unsaved['sections']] : []);
        $context['preview']($template, isset($context['templates'][$template]['pages'][$page]) ? $page : '', $this->baseUrl);
    }

    /**
     * Keep unsaved sections in the session, where preview() finds them. They are too long for an address, and nobody
     * else sees them there.
     */
    public function stage(string $name, string $template): void
    {
        [$context, $template] = $this->posted($name, $template);
        $this->session->set($this->stageKey($context, $template), ['sections' => Contexts::clean($context, $template, $this->sections())]);
        $this->json(['success' => true]);
    }

    public function draft(string $name, string $template): void
    {
        [$context, $template] = $this->posted($name, $template);
        $this->act($context['permission'], 'theme-customizer.draft', function (Connection $db) use ($context, $template): array {
            $saved = Templates::saveDraft($db, $context, $template, $this->sections(), $this->text('revision'));

            return ['message' => $saved['state'] === 'draft' ? 'Draft saved. Visitors do not see it yet.' : 'This is what visitors see already.', 'id' => "{$context['name']}/{$template}", 'data' => $saved];
        });
    }

    public function publish(string $name, string $template): void
    {
        [$context, $template] = $this->posted($name, $template);
        $this->act($context['permission'], 'theme-customizer.publish', function (Connection $db) use ($context, $template): array {
            return ['message' => 'Published.', 'id' => "{$context['name']}/{$template}", 'data' => Templates::publish($db, $context, $template, $this->sections(), $this->text('revision'))];
        });
    }

    public function discard(string $name, string $template): void
    {
        [$context, $template] = $this->posted($name, $template);
        $this->act($context['permission'], 'theme-customizer.discard', function (Connection $db) use ($context, $template): array {
            Templates::discard($db, $context, $template, $this->text('revision'));

            return ['message' => 'Draft discarded.', 'id' => "{$context['name']}/{$template}", 'redirect' => $this->address($context, $template)];
        });
    }

    public function versions(string $name, string $template): void
    {
        $context  = $this->context($name);
        $template = $this->template($context, $template);
        $this->renderPartial('modules/theme-customizer/admin/theme-customizer/_versions', [
            'versions' => Templates::versions((new Model('settings'))->db, $name, $template),
            'action'   => $this->baseUrl . $this->address($context, $template) . '/restore',
            'revision' => Templates::editing($context, $template)['revision'],
        ]);
    }

    public function restore(string $name, string $template): void
    {
        [$context, $template] = $this->posted($name, $template);
        $this->act($context['permission'], 'theme-customizer.restore', function (Connection $db) use ($context, $template): array {
            Templates::restore($db, $context, $template, $this->text('version'), $this->text('revision'));

            return ['message' => 'This version is the draft now. Publish it to show it to visitors.', 'id' => "{$context['name']}/{$template}", 'redirect' => $this->address($context, $template)];
        });
    }

    public function export(string $name, string $template): void
    {
        $context = $this->context($name);
        header('Content-Type: application/json; charset=UTF-8');
        header("Content-Disposition: attachment; filename=\"customizer-{$name}.json\"");
        header('Cache-Control: no-store');
        echo Templates::export($context);
    }

    /** Receives the content of the file, which the editor has read. */
    public function import(string $name, string $template): void
    {
        [$context, $template] = $this->posted($name, $template);
        $this->act($context['permission'], 'theme-customizer.import', function (Connection $db) use ($context, $template): array {
            $file  = $this->input->post('file', false);
            $count = Templates::import($db, $context, is_string($file) ? $file : '');

            return ['message' => $count === 1 ? 'Imported as a draft.' : "Imported {$count} pages as drafts.", 'id' => $context['name'], 'redirect' => $this->address($context, $template)];
        });
    }

    /** For a page: the context, or away from here. */
    private function context(string $name): array
    {
        $permission = Contexts::all()[$name]['permission'] ?? null;
        if ($permission === null) {
            $this->flash('error', 'This page has no customizer, or its module is disabled.');
            $this->redirect($this->baseUrl . '/admin/dashboard');
        }
        $this->requirePermission($permission);

        return Contexts::get($name);
    }

    /**
     * For an action, which answers with JSON. The permission comes before anything that is read for it.
     *
     * @return array{0: array, 1: string} The context, and the name of the template
     */
    private function posted(string $name, string $template): array
    {
        $permission = Contexts::all()[$name]['permission'] ?? null;
        if ($permission === null || !Auth::can($permission)) {
            $this->json(['success' => false, 'message' => $permission === null ? 'Not found.' : 'You do not have permission to do this.'], $permission === null ? 404 : 403);
        }
        if (!$this->csrf->validateToken($this->text('csrf_token'))) {
            $this->json(['success' => false, 'message' => 'Security token invalid. Reload the page and try again.'], 403);
        }
        $context = Contexts::get($name);
        if (!isset($context['templates'][$template])) {
            $this->json(['success' => false, 'message' => 'Not found.'], 404);
        }

        return [$context, $template];
    }

    private function template(array $context, string $template): string
    {
        return isset($context['templates'][$template]) ? $template : array_key_first($context['templates']);
    }

    /** The posted sections, not cleaned yet. Not from text(), because they are JSON and long. @throws \DomainException */
    private function sections(): array
    {
        $sections = $this->input->post('sections', false);
        $sections = is_string($sections) ? json_decode($sections, true) : null;
        if (!is_array($sections)) {
            $this->json(['success' => false, 'message' => 'The sections did not arrive completely. Try again.'], 400);
        }

        return $sections;
    }

    private function address(array $context, string $template): string
    {
        return "/admin/theme-customizer/sections/{$context['name']}/{$template}";
    }

    private function stageKey(array $context, string $template): string
    {
        return "customizer {$context['name']}/{$template}" . ($context['name'] === Contexts::SITE ? ' ' . ThemeEngine::activeTheme() : '');
    }

    /** JavaScript would sort options with numbers as keys, so they become pairs. */
    private static function forEditor(array $fields): array
    {
        return array_map(static function (array $field): array {
            if (isset($field['options'])) {
                $field['options'] = array_map(static fn(int|string $value, string $label): array => [$value, $label], array_keys($field['options']), $field['options']);
            }

            return isset($field['fields']) ? ['fields' => self::forEditor($field['fields'])] + $field : $field;
        }, $fields);
    }
}
