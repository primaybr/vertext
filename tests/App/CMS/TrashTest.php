<?php

declare(strict_types=1);

namespace Tests\App\CMS;

use App\CMS\Slug;
use App\CMS\Trash;
use Core\Model;
use Tests\App\Support\DatabaseTestCase;
use Tests\App\Support\FixtureModule;

final class TrashTest extends DatabaseTestCase
{
    private const MODULES = ['blog' => 'Blog', 'pages' => 'Pages', 'media' => 'Media', 'gallery' => 'Gallery', 'videos' => 'Videos',
        'events' => 'Events', 'forms' => 'Forms', 'members' => 'Members', 'newsletter' => 'Newsletter'];

    protected function setUp(): void
    {
        parent::setUp();
        $db        = (new Model('settings'))->db;
        $manifests = [];
        foreach (self::MODULES as $slug => $directory) {
            (new ("App\\Modules\\{$directory}\\Module")())->install($db);
            $manifests[$slug] = json_decode(file_get_contents(ROOT . "App/Modules/{$directory}/module.json"), true);
        }
        FixtureModule::set($manifests, self::MODULES);
        $this->truncate(['posts', 'pages', 'galleries', 'media_files', 'site_users', 'content_revisions']);
    }

    protected function tearDown(): void
    {
        \App\CMS\ModuleLoader::refresh();
        parent::tearDown();
    }

    public function testEveryShippedDeclarationMatchesItsTable(): void
    {
        $declared = array_sum(array_map(
            static fn(string $dir): int => count(json_decode(file_get_contents(ROOT . "App/Modules/{$dir}/module.json"), true)['trash'] ?? []),
            self::MODULES
        ));
        $types = Trash::types();
        $this->assertCount($declared, $types);

        foreach ($types as $table => $type) {
            $columns = $this->columns($table);
            $needed  = ['deleted_at', 'deleted_by', $type['title'], ...$type['scope'], ...$type['unique'], ...($type['slug'] ? ['slug'] : [])];
            $this->assertSame([], array_diff($needed, $columns), $table);
            foreach ($type['children'] + $type['related'] as $other => $column) {
                $this->assertContains($column, $this->columns($other), "{$table} -> {$other}");
            }
            $this->assertIsArray(Trash::items($type, 10, 0));
            if ($type['restored'] !== null) {
                $this->assertIsCallable(\App\CMS\ModuleLoader::handler($type['module'], $type['restored']));
            }
        }
    }

    public function testRestoringGivesARowANewSlugWhenItsOwnWasTaken(): void
    {
        $old = $this->post('hello', deleted: true);
        $this->post('hello');

        $row = Trash::restore(Trash::types()['posts'], $old);

        $this->assertSame('hello-2', $row['slug']);
        $stored = (new Model('posts'))->where('id', $old)->get(1);
        $this->assertNull($stored['deleted_at']);
        $this->assertSame('hello-2', $stored['slug']);
        $this->assertNull(Trash::restore(Trash::types()['posts'], $old), 'not in the trash any more');
    }

    public function testPageSlugsAreUniquePerLanguage(): void
    {
        $page = static fn(string $lang, ?string $deleted = null): string => (string) (new Model('pages'))->save(
            ['title' => 'About', 'slug' => 'about', 'lang' => $lang, 'deleted_at' => $deleted]
        );
        $page('en');
        $trashed = $page('en', date('Y-m-d H:i:s')); // Its slug is free again, so this insert must work

        $this->assertSame('about', Slug::unique('pages', 'about', null, ['lang' => 'id']));
        $this->assertSame('about-2', Slug::unique('pages', 'about', null, ['lang' => 'en']));
        $page('id');
        $this->assertSame('about-2', Trash::restore(Trash::types()['pages'], $trashed)['slug']);

        $this->expectException(\Throwable::class);
        $page('en');
    }

    public function testAnAlbumComesBackWithTheImagesDeletedTogetherWithIt(): void
    {
        $file    = (string) (new Model('media_files'))->save(['filename' => 'a.png', 'original_name' => 'a.png', 'mime_type' => 'image/png', 'size' => 1]);
        $deleted = '2026-01-02 03:04:05';
        $album   = (string) (new Model('galleries'))->save(['title' => 'Trip', 'slug' => 'trip', 'deleted_at' => $deleted]);
        foreach ([$deleted, '2026-01-01 00:00:00'] as $i => $at) {
            (new Model('gallery_items'))->save(['gallery_id' => $album, 'media_file_id' => $file, 'sort_order' => $i, 'deleted_at' => $at]);
        }

        Trash::restore(Trash::types()['galleries'], $album);

        $live = (new Model('gallery_items'))->whereNull('deleted_at')->get();
        $this->assertCount(1, $live);
        $this->assertSame(0, (int) $live[0]['sort_order']);
    }

    public function testAMemberIsNotRestoredNextToANewAccountWithTheSameAddress(): void
    {
        $member = static fn(?string $deleted): string => (string) (new Model('site_users'))->save(
            ['name' => 'M', 'email' => 'm@example.test', 'password' => 'x', 'status' => 'active', 'deleted_at' => $deleted]
        );
        $old = $member(date('Y-m-d H:i:s'));
        $member(null);

        $this->expectException(\DomainException::class);
        Trash::restore(Trash::types()['site_users'], $old);
    }

    public function testPurgingDeletesOnlyTrashedRowsAndWhatBelongsToThem(): void
    {
        $type    = Trash::types()['posts'];
        $live    = $this->post('live');
        $trashed = $this->post('gone', deleted: true);
        foreach ([$live, $trashed] as $id) {
            (new Model('content_revisions'))->save(['content_type' => 'post', 'content_id' => $id, 'title' => 'r']);
        }

        $this->assertFalse(Trash::purge($type, $live));
        $this->assertSame(1, Trash::purgeAll($type));

        $this->assertSame([$live], array_column((new Model('posts'))->select('id')->get(), 'id'));
        $this->assertSame([$live], array_column((new Model('content_revisions'))->select('content_id')->get(), 'content_id'));
    }

    public function testOnlyTypesTheUserMayDeleteAreListed(): void
    {
        $this->assertSame(['posts', 'post_series'], array_keys(Trash::types(static fn(string $permission): bool => $permission === 'posts.delete')));
        FixtureModule::enable(['trash' => [['table' => 'users; DROP TABLE x', 'label' => 'X', 'title' => 'name', 'permission' => 'x']]]);
        $this->assertSame([], Trash::types());
    }

    private function post(string $slug, bool $deleted = false): string
    {
        return (string) (new Model('posts'))->save(
            ['title' => $slug, 'slug' => $slug, 'status' => 'draft', 'deleted_at' => $deleted ? date('Y-m-d H:i:s') : null]
        );
    }

    /** @return list<string> */
    private function columns(string $table): array
    {
        return array_column((new Model('information_schema.columns'))->select('column_name')->where('table_name', $table)->get() ?: [], 'column_name');
    }
}
