<?php

declare(strict_types=1);

namespace Tests\App\Modules\Search;

use App\CMS\Publication;
use App\CMS\Trash;
use App\Modules\Search\Indexer;
use App\Modules\Search\Module as Search;
use Core\Model;
use Tests\App\Support\DatabaseTestCase;
use Tests\App\Support\FixtureModule;

/** The index follows the content without anyone pressing "Reindex". */
final class IndexerTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $db = (new Model('settings'))->db;
        (new \App\Modules\Pages\Module())->install($db);
        (new Search())->install($db);
        FixtureModule::load('Blog', 'Pages', 'Search');
        $this->truncate(['posts', 'pages', 'search_index']);
    }

    protected function tearDown(): void
    {
        \App\CMS\ModuleLoader::refresh();
        $this->basePath('blog');
        parent::tearDown();
    }

    public function testTheIndexFollowsEveryChange(): void
    {
        $id = $this->post('first', 'Hello');
        $this->post('other', 'Other');
        Publication::changed('posts', [$id]);
        $this->assertSame(['Hello' => '/blog/first'], $this->index(), 'only the entry that changed is read again');

        (new Model('posts'))->where('id', $id)->update(['title' => 'Bye', 'body' => 'new text']);
        Publication::changed('posts', [$id]);
        $this->assertSame(['Bye' => '/blog/first'], $this->index());

        (new Model('posts'))->where('id', $id)->update(['deleted_at' => date('Y-m-d H:i:s')]);
        Publication::changed('posts', [$id]);
        $this->assertSame([], $this->index());

        Trash::restore(Trash::types()['posts'], $id);
        $this->assertSame(['Bye' => '/blog/first'], $this->index(), 'restoring from the trash counts as a change');

        $this->basePath('news');
        Publication::changed('posts');
        $this->assertSame(['Bye' => '/news/first', 'Other' => '/news/other'], $this->index(), 'without ids everything of that table is read again');
    }

    public function testAScheduledPostIsFoundOnceItIsPublic(): void
    {
        $id = $this->post('later', 'Later', ['status' => 'scheduled', 'published_at' => date('Y-m-d H:i:s', time() + 3600)]);
        Publication::changed('posts', [$id]);
        $this->assertSame([], $this->visible());

        (new Model('posts'))->where('id', $id)->update(['published_at' => date('Y-m-d H:i:s', time() - 60)]);
        $this->assertSame(['Later'], $this->visible(), 'on time, before the scheduled task runs');

        (new Model('search_index'))->withoutTimestamps()->whereNotNull('id')->delete();
        $this->assertCount(1, Publication::releaseDue('posts'));
        $this->assertSame(['Later' => '/blog/later'], $this->index());
    }

    public function testContentInAnotherLanguageIsFoundAtItsOwnAddress(): void
    {
        foreach (['en' => 'About', 'id' => 'Tentang'] as $lang => $title) {
            (new Model('pages'))->save(['title' => $title, 'slug' => 'about', 'content' => 'x', 'status' => 'published', 'lang' => $lang]);
            $this->post("post-{$lang}", "Post {$lang}", ['lang' => $lang]);
        }
        Indexer::rebuild();
        $this->assertSame(['About' => '/about', 'Post en' => '/blog/post-en', 'Post id' => '/id/blog/post-id', 'Tentang' => '/id/about'], $this->index());
    }

    public function testADisabledModuleIsNotFoundAndLeavesTheIndexWhenItIsRebuilt(): void
    {
        $this->post('a', 'From the blog');
        (new Model('pages'))->save(['title' => 'A page', 'slug' => 'a', 'content' => 'x', 'status' => 'published']);
        Indexer::rebuild();
        $this->assertSame(['A page', 'From the blog'], $this->visible());

        FixtureModule::load('Pages', 'Search');
        $this->assertSame(['A page'], $this->visible());
        Indexer::rebuild();
        $this->assertSame(['A page' => '/a'], $this->index());

        FixtureModule::load('Search');
        $this->assertSame([], $this->visible());
    }

    public function testLongTitlesAndMarkupFit(): void
    {
        $id = $this->post('long', str_repeat("\u{E9}", 255), ['body' => '<p>One</p><p>Two</p><script>var hidden = 1;</script>']);
        Publication::changed('posts', [$id]);
        $row = (new Model('search_index'))->withoutTimestamps()->where('content_id', $id)->get(1);
        $this->assertSame('One Two', $row['body'], 'words of neighbouring blocks stay apart, scripts are not text');
    }

    private function post(string $slug, string $title, array $more = []): string
    {
        return (string) (new Model('posts'))->save($more + ['title' => $title, 'slug' => $slug, 'body' => 'x', 'status' => 'published']);
    }

    /** @return array<string, string> Title => address */
    private function index(): array
    {
        $rows = (new Model('search_index'))->select('title, url')->orderBy('title', 'ASC')->get() ?: [];

        return array_column($rows, 'url', 'title');
    }

    /** @return list<string> */
    private function visible(): array
    {
        return array_column((new Model('search_index'))->select('title')->whereRaw(...Indexer::visibleSql())->orderBy('title', 'ASC')->get() ?: [], 'title');
    }

    private function basePath(string $path): void
    {
        (new Model('settings'))->where('key', 'blog_base_path')->delete();
        (new Model('settings'))->save(['key' => 'blog_base_path', 'value' => $path, 'grp' => 'blog']);
    }
}
