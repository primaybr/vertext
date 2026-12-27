<?php

declare(strict_types=1);

namespace App\Modules\ThemeCustomizer;

use App\CMS\Auth;
use App\CMS\Publication;
use App\CMS\Tx;
use App\Theme\ThemeEngine;
use Core\Database\Connection;
use Core\Model;

/**
 * The saved sections of every template: what visitors see, a draft of it, and earlier versions.
 *
 * The landing page is separate for each theme. Everything else is the same in all themes, and has an empty theme_slug.
 */
final class Templates
{
    public const MAX_VERSIONS = 20;

    private const TABLE    = 'theme_landing_blocks';
    private const VERSIONS = 'theme_landing_versions';

    /** @var array<string, array<string, array>> Rows by context and theme, then template, for this request */
    private static array $rows = [];

    /** @var array<string, array>|null While the editor shows a preview: sections that are not saved yet, by "context/template" */
    private static ?array $preview = null;

    // -- For the pages ---------------------------------------------------------

    /** The sections of a template, or null while nothing was published. In a preview those of the person who asked for it. */
    public static function sections(string $context, string $template): ?array
    {
        $row = self::rows($context)[$template] ?? [];

        return self::$preview === null ? self::decode($row['blocks'] ?? null) : self::$preview["{$context}/{$template}"] ?? self::decode($row['draft'] ?? null) ?? self::decode($row['blocks'] ?? null);
    }

    public static function isPreview(): bool
    {
        return self::$preview !== null;
    }

    /** Show drafts for the rest of this request. @param array<string, array> $unsaved Sections by "context/template" */
    public static function preview(array $unsaved): void
    {
        self::$preview = $unsaved;
    }

    /** Forget what this request has read, and that it is a preview. */
    public static function reset(): void
    {
        self::$rows    = [];
        self::$preview = null;
    }

    // -- For the editor --------------------------------------------------------

    /**
     * @param  array $context See Contexts::get()
     * @return array{sections: array, state: string, revision: string} state is "default", "draft" or "published".
     *         The revision has to be given back when saving, so that nobody overwrites what someone else has saved since
     */
    public static function editing(array $context, string $template): array
    {
        $row = self::rows($context['name'])[$template] ?? [];

        return [
            'sections' => Contexts::clean($context, $template, self::decode($row['draft'] ?? null) ?? self::decode($row['blocks'] ?? null) ?? $context['templates'][$template]['default']),
            'state'    => self::state($row),
            'revision' => self::revision($row),
        ];
    }

    /** @return array<string, string> State of each template that was ever saved */
    public static function states(string $context): array
    {
        return array_map(self::state(...), self::rows($context));
    }

    /** @return array{revision: string, state: string} The new ones. @throws \DomainException The message is meant for the user */
    public static function saveDraft(Connection $db, array $context, string $template, mixed $sections, string $revision): array
    {
        $row   = self::lock($db, $context, $template, $revision);
        $draft = self::encode(Contexts::clean($context, $template, $sections));

        return self::write($db, $context, $template, $row, ['draft' => $draft === ($row['blocks'] ?? null) ? null : $draft]);
    }

    /** Show these sections to visitors, and keep them as a version. @return array{revision: string, state: string} The new ones. @throws \DomainException */
    public static function publish(Connection $db, array $context, string $template, mixed $sections, string $revision): array
    {
        $row  = self::lock($db, $context, $template, $revision);
        $next = self::encode(Contexts::clean($context, $template, $sections));
        if (($row['blocks'] ?? null) !== null && !Model::on($db, self::VERSIONS)->select('id')->where('template_id', $row['id'])->get(1)) {
            Model::on($db, self::VERSIONS)->save(['template_id' => $row['id'], 'blocks' => $row['blocks']]); // from before there were versions, so nobody knows who it was
        }
        $new = self::write($db, $context, $template, $row, ['blocks' => $next, 'draft' => null]);
        if (($row['blocks'] ?? null) !== $next) {
            $id = self::read($db, $context['name'])[$template]['id'];
            Model::on($db, self::VERSIONS)->save(['template_id' => $id, 'blocks' => $next, 'created_by' => Auth::id()]);
            $db->query('DELETE FROM ' . self::VERSIONS . ' WHERE template_id = :id AND number <= (SELECT MAX(number) FROM (SELECT number FROM ' . self::VERSIONS . ' WHERE template_id = :id2 ORDER BY number DESC OFFSET ' . self::MAX_VERSIONS . ' LIMIT 1) old)');
            $db->arrayBind([':id' => $id, ':id2' => $id]);
            $db->execute();
        }
        Tx::afterCommit(static fn() => Publication::changed(self::TABLE));

        return $new;
    }

    /** Go back to what visitors see. @throws \DomainException */
    public static function discard(Connection $db, array $context, string $template, string $revision): void
    {
        $row = self::lock($db, $context, $template, $revision);
        if (($row['draft'] ?? null) === null) {
            throw new \DomainException('There is no draft.');
        }
        if ($row['blocks'] === null) {
            Model::on($db, self::TABLE)->where('id', $row['id'])->delete();
        } else {
            self::write($db, $context, $template, $row, ['draft' => null]);
        }
        self::$rows = [];
    }

    /** @return list<array{id: string, created_at: string, author: ?string}> The newest first; that is the one visitors see */
    public static function versions(Connection $db, string $context, string $template): array
    {
        $db->query('SELECT v.id, v.created_at, u.name AS author FROM ' . self::VERSIONS . ' v JOIN ' . self::TABLE . ' t ON t.id = v.template_id LEFT JOIN users u ON u.id = v.created_by
            WHERE t.context = :context AND t.template = :template AND t.theme_slug = :theme ORDER BY v.number DESC');
        $db->arrayBind([':context' => $context, ':template' => $template, ':theme' => self::theme($context)]);

        return $db->resultSet() ?: [];
    }

    /** Make an earlier version the draft. @throws \DomainException */
    public static function restore(Connection $db, array $context, string $template, string $version, string $revision): void
    {
        $row = self::lock($db, $context, $template, $revision);
        $old = preg_match('/^[a-f0-9-]{36}$/D', $version) === 1 && $row !== [] ? Model::on($db, self::VERSIONS)->where('id', $version)->where('template_id', $row['id'])->get(1) : null;
        if (!$old) {
            throw new \DomainException('This version no longer exists.');
        }
        self::write($db, $context, $template, $row, ['draft' => self::encode(Contexts::clean($context, $template, self::decode($old['blocks'])))]);
    }

    /** All templates as the editor shows them, as a file. */
    public static function export(array $context): string
    {
        $templates = [];
        foreach (array_keys($context['templates']) as $template) {
            $templates[$template] = self::editing($context, $template)['sections'];
        }

        return json_encode(['vertext_customizer' => 1, 'context' => $context['name'], 'templates' => $templates], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    /** Make the templates of such a file drafts. @return int How many. @throws \DomainException */
    public static function import(Connection $db, array $context, string $file): int
    {
        $data = json_decode($file, true);
        if (!is_array($data) || ($data['vertext_customizer'] ?? null) !== 1 || !is_array($data['templates'] ?? null)) {
            throw new \DomainException('This is not a file exported from the customizer.');
        }
        if (($data['context'] ?? '') !== $context['name']) {
            throw new \DomainException("This file is not for: {$context['label']}.");
        }
        $templates = array_intersect_key($data['templates'], $context['templates']);
        if ($templates === []) {
            throw new \DomainException('The file has nothing this page can use.');
        }
        foreach ($templates as $template => $sections) {
            self::write($db, $context, $template, self::lock($db, $context, $template, null), ['draft' => self::encode(Contexts::clean($context, $template, $sections))]);
        }

        return count($templates);
    }

    // -- Storage ---------------------------------------------------------------

    /** Create the tables, or bring those of 0.1.9 up to date. What the landing pages have stays as it is. */
    public static function migrate(Connection $db): void
    {
        $audit = 'created_at TIMESTAMP DEFAULT NOW(), updated_at TIMESTAMP DEFAULT NOW(), deleted_at TIMESTAMP, created_by UUID, updated_by UUID, deleted_by UUID';
        foreach ([
            'CREATE TABLE IF NOT EXISTS ' . self::TABLE . " (id UUID PRIMARY KEY DEFAULT gen_random_uuid(), theme_slug VARCHAR(50) NOT NULL, blocks TEXT, {$audit})",
            'ALTER TABLE ' . self::TABLE . " ADD COLUMN IF NOT EXISTS context VARCHAR(50) NOT NULL DEFAULT 'site', ADD COLUMN IF NOT EXISTS template VARCHAR(50) NOT NULL DEFAULT 'home', ADD COLUMN IF NOT EXISTS draft TEXT",
            // Without "blocks", nothing was published yet
            'ALTER TABLE ' . self::TABLE . ' ALTER COLUMN blocks DROP NOT NULL, ALTER COLUMN blocks DROP DEFAULT, DROP CONSTRAINT IF EXISTS ' . self::TABLE . '_theme_slug_key',
            'ALTER TABLE ' . self::TABLE . " ADD COLUMN IF NOT EXISTS name VARCHAR(120) GENERATED ALWAYS AS (CASE WHEN theme_slug = '' THEN context || ' ' || template ELSE theme_slug END) STORED",
            'CREATE UNIQUE INDEX IF NOT EXISTS ' . self::TABLE . '_uidx ON ' . self::TABLE . ' (context, template, theme_slug)',
            'CREATE TABLE IF NOT EXISTS ' . self::VERSIONS . ' (id UUID PRIMARY KEY DEFAULT gen_random_uuid(), number BIGINT GENERATED ALWAYS AS IDENTITY,
                template_id UUID NOT NULL REFERENCES ' . self::TABLE . "(id) ON DELETE CASCADE, blocks TEXT NOT NULL, {$audit})",
            'CREATE INDEX IF NOT EXISTS ' . self::VERSIONS . '_idx ON ' . self::VERSIONS . ' (template_id, number)',
        ] as $sql) {
            $db->query($sql);
            $db->execute();
        }
        self::$rows = [];
    }

    /** Remove everything of a context, when its module is uninstalled. */
    public static function forget(Connection $db, string $context): void
    {
        $db->query("SELECT 1 AS found FROM information_schema.columns WHERE table_schema = 'public' AND table_name = :table AND column_name = 'context'");
        $db->arrayBind([':table' => self::TABLE]);
        if ($db->single()) {
            $db->query('DELETE FROM ' . self::TABLE . ' WHERE context = :context');
            $db->arrayBind([':context' => $context]);
            $db->execute();
        }
        self::$rows = [];
    }

    private static function theme(string $context): string
    {
        return $context === Contexts::SITE ? ThemeEngine::activeTheme() : '';
    }

    /** @return array<string, array> By template */
    private static function rows(string $context): array
    {
        $key = $context . '/' . self::theme($context);
        if (!isset(self::$rows[$key])) {
            $db = ($orm = new Model(self::TABLE))->db;
            try {
                self::$rows[$key] = self::read($db, $context);
            } catch (\Throwable) { // the update of this module was not applied yet
                try {
                    self::migrate($db);
                    self::$rows[$key] = self::read($db, $context);
                } catch (\Throwable $e) {
                    error_log('The customizer cannot read its sections: ' . $e->getMessage());
                    self::$rows[$key] = []; // the page still works, with its default sections
                }
            }
        }

        return self::$rows[$key];
    }

    private static function read(Connection $db, string $context): array
    {
        $db->query('SELECT id, template, blocks, draft FROM ' . self::TABLE . ' WHERE context = :context AND theme_slug = :theme AND deleted_at IS NULL');
        $db->arrayBind([':context' => $context, ':theme' => self::theme($context)]);

        return array_column($db->resultSet() ?: [], null, 'template');
    }

    /** @return array The row, or [] while there is none. @throws \DomainException When it is not the revision that was edited; null accepts any */
    private static function lock(Connection $db, array $context, string $template, ?string $revision): array
    {
        Tx::require($db);
        $db->query('SELECT pg_advisory_xact_lock(hashtext(:name))'); // also when there is no row to lock yet
        $db->arrayBind([':name' => "customizer {$context['name']}"]);
        $db->execute();
        $row = self::read($db, $context['name'])[$template] ?? [];
        if ($revision !== null && $revision !== self::revision($row)) {
            throw new \DomainException('Someone else has changed this in the meantime. Reload the page to see it; your changes will be lost.');
        }

        return $row;
    }

    /** @return array{revision: string, state: string} */
    private static function write(Connection $db, array $context, string $template, array $row, array $data): array
    {
        if ($row === []) {
            Model::on($db, self::TABLE)->save($data + ['context' => $context['name'], 'template' => $template, 'theme_slug' => self::theme($context['name']), 'created_by' => Auth::id(), 'updated_by' => Auth::id()]);
        } else {
            Model::on($db, self::TABLE)->where('id', $row['id'])->update($data + ['updated_by' => Auth::id()]);
        }
        self::$rows = [];

        return ['revision' => self::revision($data + $row), 'state' => self::state($data + $row)];
    }

    private static function revision(array $row): string
    {
        return $row === [] ? '' : md5(json_encode([$row['blocks'] ?? null, $row['draft'] ?? null], JSON_THROW_ON_ERROR));
    }

    private static function state(array $row): string
    {
        return match (true) {
            isset($row['draft'])  => 'draft',
            isset($row['blocks']) => 'published',
            default               => 'default',
        };
    }

    private static function encode(array $sections): string
    {
        return json_encode($sections, JSON_THROW_ON_ERROR);
    }

    private static function decode(?string $sections): ?array
    {
        $sections = $sections === null ? null : json_decode($sections, true);

        return is_array($sections) ? $sections : null;
    }
}
