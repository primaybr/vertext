<?php

declare(strict_types=1);

namespace Tests\App\CMS;

use App\CMS\Publication;
use App\Modules\Search\Module as Search;
use Core\Database\Connection;
use Core\Model;
use Tests\App\Support\DatabaseTestCase;

/** What visitors may see, in a site timezone that differs from the database's UTC. */
final class PublicationTest extends DatabaseTestCase
{
    private string $timezone;
    private Connection $db;

    protected function setUp(): void
    {
        parent::setUp();
        $this->timezone = date_default_timezone_get();
        date_default_timezone_set('Asia/Jakarta');

        $this->db = (new Model('settings'))->db;
        $this->truncate(['posts']);

        $at = static fn (string $when): string => date('Y-m-d H:i:s', strtotime($when));
        foreach ([
            'live'             => ['status' => 'published'],
            'draft'            => ['status' => 'draft'],
            'trashed'          => ['status' => 'published', 'deleted_at' => $at('-1 day')],
            'expired'          => ['status' => 'published', 'expire_at' => $at('-1 hour')],
            'expires-later'    => ['status' => 'published', 'expire_at' => $at('+1 hour')],
            'scheduled-due'    => ['status' => 'scheduled', 'published_at' => $at('-1 hour')],
            'scheduled-future' => ['status' => 'scheduled', 'published_at' => $at('+1 hour')],
        ] as $slug => $fields) {
            (new Model('posts'))->save($fields + ['title' => "Needle {$slug}", 'slug' => $slug, 'body' => 'x']);
        }
    }

    protected function tearDown(): void
    {
        date_default_timezone_set($this->timezone);
        parent::tearDown();
    }

    public function testOnlyLivePostsArePublic(): void
    {
        $this->assertSame(['expires-later', 'live', 'scheduled-due'], $this->slugs(
            (new Model('posts'))->select('slug')->whereRaw(...Publication::live())->get() ?: []
        ));
        $this->assertSame(['expires-later', 'live', 'scheduled-due'], $this->slugs(
            (new Model('posts'))->select('posts.slug')->whereRaw(...Publication::live('posts'))->get() ?: []
        ));
    }

    public function testSearchFindsOnlyLiveContentAndForgetsDeletedRows(): void
    {
        $this->dropPages();
        $search = new Search();
        $search->install($this->db); // the Pages module is not installed
        $search->reindex($this->db);
        $this->assertSame(['expires-later', 'live', 'scheduled-due'], $this->searchResults());

        // Withdrawn after indexing: gone at once, without a reindex
        (new Model('posts'))->where('slug', 'live')->update(['status' => 'draft']);
        $this->assertSame(['expires-later', 'scheduled-due'], $this->searchResults());

        // A reindex drops rows whose content no longer exists
        (new Model('posts'))->where('slug', 'expires-later')->delete();
        $search->reindex($this->db);
        $this->assertSame(0, (int) (new Model('search_index'))->withoutTimestamps()->where('title', 'Needle expires-later')->totalRows());
    }

    public function testSearchInstallsWithoutAnyContentModule(): void
    {
        $this->dropPages();
        $this->exec('ALTER TABLE posts RENAME TO posts_hidden');
        try {
            (new Search())->install($this->db);
            [$visible] = Search::visibleSql($this->db);
            $this->assertSame('(1 = 0)', $visible);
        } finally {
            $this->exec('ALTER TABLE posts_hidden RENAME TO posts');
        }
    }

    public function testSearchUrlsStayValidWhenTheBlogIsTheHomepage(): void
    {
        (new Model('settings'))->where('key', 'blog_base_path')->delete();
        (new Model('settings'))->save(['key' => 'blog_base_path', 'value' => '', 'grp' => 'blog']);
        try {
            $search = new Search();
            $search->install($this->db);
            $search->reindex($this->db);
            $row = (new Model('search_index'))->withoutTimestamps()->where('title', 'Needle live')->get(1);
            $this->assertSame('/live', $row['url']);
        } finally {
            (new Model('settings'))->where('key', 'blog_base_path')->update(['value' => 'blog']);
        }
    }

    private function searchResults(): array
    {
        [$sql, $binds] = Search::visibleSql($this->db);
        $rows = (new Model('search_index'))->select('title')
            ->whereRaw('title ILIKE :q', [':q' => '%needle%'])->whereRaw($sql, $binds)->get() ?: [];

        return $this->slugs(array_map(static fn ($r) => ['slug' => str_replace('Needle ', '', $r['title'])], $rows));
    }

    private function slugs(array $rows): array
    {
        $slugs = array_column($rows, 'slug');
        sort($slugs);

        return $slugs;
    }

    private function dropPages(): void
    {
        $this->exec('DROP TABLE IF EXISTS pages CASCADE');
    }

    private function exec(string $sql): void
    {
        $this->db->query($sql);
        $this->db->execute();
    }

    public function testScheduledPostsArePublishedOnceTheirTimeHasCome(): void
    {
        $this->truncate(['posts']);
        $at = static fn (int $offset): string => date('Y-m-d H:i:s', time() + $offset);
        foreach ([
            'due'     => ['status' => 'scheduled', 'published_at' => $at(-60)],
            'later'   => ['status' => 'scheduled', 'published_at' => $at(3600)],
            'expired' => ['status' => 'scheduled', 'published_at' => $at(-60), 'expire_at' => $at(-30)],
            'trashed' => ['status' => 'scheduled', 'published_at' => $at(-60), 'deleted_at' => $at(-30)],
            'draft'   => ['status' => 'draft', 'published_at' => $at(-60)],
        ] as $slug => $row) {
            (new \Core\Model('posts'))->save($row + ['title' => $slug, 'slug' => $slug, 'body' => 'x']);
        }

        $heard = [];
        \App\CMS\Hooks::listen('post.published', static function (array $post) use (&$heard): void { $heard[] = $post['slug']; });
        \App\Modules\Blog\PostEvents::publishDue();
        \App\Modules\Blog\PostEvents::publishDue();
        \App\CMS\Hooks::reset();

        $this->assertSame(['due'], $heard);
        $this->assertSame(['due'], array_column((new \Core\Model('posts'))->select('slug')->where('status', 'published')->get(), 'slug'));
    }
}
