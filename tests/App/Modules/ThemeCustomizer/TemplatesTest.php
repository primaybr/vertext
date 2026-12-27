<?php

declare(strict_types=1);

namespace Tests\App\Modules\ThemeCustomizer;

use App\CMS\ModuleManager;
use App\CMS\Tx;
use App\Modules\Media\Support\MediaUsage;
use App\Modules\ThemeCustomizer\Blocks;
use App\Modules\ThemeCustomizer\Contexts;
use App\Modules\ThemeCustomizer\Module;
use App\Modules\ThemeCustomizer\Templates;
use App\Theme\Sections;
use App\Theme\ThemeEngine;
use Core\Database\Connection;
use Core\Model;
use Tests\App\Support\DatabaseTestCase;
use Tests\App\Support\FixtureModule;

final class TemplatesTest extends DatabaseTestCase
{
    private bool $deployed;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sql('DROP TABLE IF EXISTS theme_landing_versions', 'DROP TABLE IF EXISTS theme_landing_blocks');
        (new Module())->install($this->db());
        Templates::reset();
        FixtureModule::load('ThemeCustomizer');
        $this->deployed = is_dir(ROOT . 'App/Views/modules/theme-customizer');
        (new \ReflectionMethod(ModuleManager::class, 'deployViews'))->invoke(null, ROOT . 'App/Modules/ThemeCustomizer', 'theme-customizer');
        $this->theme('default');
    }

    protected function tearDown(): void
    {
        if (!$this->deployed) {
            (new \ReflectionMethod(ModuleManager::class, 'removeViews'))->invoke(null, 'theme-customizer');
        }
        $this->theme('');
        Templates::reset();
        \App\CMS\ModuleLoader::refresh();
        parent::tearDown();
    }

    /** landing-0.1.9.json holds what the code of 0.1.9 made of this input, recorded before it was replaced. */
    public function testLandingPagesAreWhatTheyWereBefore(): void
    {
        $recorded = json_decode((string) file_get_contents(__DIR__ . '/landing-0.1.9.json'), true, flags: JSON_THROW_ON_ERROR);
        $clean    = Contexts::clean(Contexts::get('site'), 'home', $recorded['input']);
        $this->assertSame($recorded['clean'], $clean);
        $tight = static fn(string $html): string => str_replace('> <', '><', $html); // spaces between elements do not show
        $this->assertSame($tight($recorded['html']), $tight($this->html($clean)));
        foreach ($recorded['themes'] as $theme => $html) {
            $this->assertSame($tight($html), $tight($this->html(Blocks::seed($theme))), $theme);
        }
        $this->assertCount($recorded['many'], Contexts::clean(Contexts::get('site'), 'home', array_fill(0, 60, ['type' => 'hero'])));
    }

    public function testAnUpdateKeepsTheSavedLandingPages(): void
    {
        $this->sql('DROP TABLE theme_landing_versions', 'DROP TABLE theme_landing_blocks', "CREATE TABLE theme_landing_blocks (
            id UUID PRIMARY KEY DEFAULT gen_random_uuid(), theme_slug VARCHAR(50) NOT NULL UNIQUE, blocks TEXT NOT NULL DEFAULT '[]', created_at TIMESTAMP DEFAULT NOW(),
            updated_at TIMESTAMP DEFAULT NOW(), deleted_at TIMESTAMP, created_by UUID, updated_by UUID, deleted_by UUID)");
        $old = ['default' => '[{"type":"hero","headline":"Mine \/ \u00e9"}]', 'clean' => '[]'];
        foreach ($old as $theme => $blocks) {
            $this->sql("INSERT INTO theme_landing_blocks (theme_slug, blocks) VALUES ('{$theme}', '{$blocks}')");
        }
        $this->assertSame('Mine / é', Templates::sections('site', 'home')[0]['headline'], 'the page works even before the update is applied');

        (new Module())->upgrade($this->db(), '0.0.6');
        (new Module())->upgrade($this->db(), '0.0.6'); // may run twice
        $this->assertEquals($old, array_column($this->rows('SELECT theme_slug, blocks FROM theme_landing_blocks'), 'blocks', 'theme_slug'), 'not a byte differs');
        Templates::reset();
        $this->theme('clean');
        $this->assertSame([], Templates::sections('site', 'home'), 'an empty page stays empty');
        $this->theme('field');
        $this->assertNull(Templates::sections('site', 'home'));

        // The first change keeps what was there before as a version
        $this->theme('default');
        $this->publish([['type' => 'hero', 'headline' => 'New']]);
        $this->assertCount(2, $versions = $this->versions());
        Tx::run(fn(Connection $db) => Templates::restore($db, $this->site(), 'home', $versions[1]['id'], $this->editing()['revision']));
        $this->assertSame('Mine / é', $this->editing()['sections'][0]['headline']);
    }

    public function testADraftIsOnlyInThePreview(): void
    {
        $this->assertSame('default', $this->editing()['state']);
        $this->assertSame('Run your business on one platform', $this->editing()['sections'][0]['headline'], 'it starts with what the theme has');
        $this->draft([['type' => 'hero', 'headline' => 'Draft']]);
        $this->assertSame('draft', $this->editing()['state']);
        $this->assertNull(Templates::sections('site', 'home'), 'visitors still see the default');

        Templates::preview([]);
        $this->assertSame('Draft', Templates::sections('site', 'home')[0]['headline']);
        Templates::preview(['site/home' => [['type' => 'hero', 'headline' => 'Not saved']]]);
        $this->assertSame('Not saved', Templates::sections('site', 'home')[0]['headline']);
        $this->assertStringContainsString('data-tc-section="0"', $this->page());
        Templates::reset();
        $this->assertStringNotContainsString('data-tc-section', $this->page());

        $this->publish([['type' => 'hero', 'headline' => 'Public']]);
        $this->assertSame('Public', Templates::sections('site', 'home')[0]['headline']);
        $this->assertStringContainsString('Public', $this->page());
        $this->assertSame('published', $this->editing()['state']);
        $this->draft([['type' => 'hero', 'headline' => 'Next']]);
        $this->assertSame('Public', Templates::sections('site', 'home')[0]['headline']);
        Tx::run(fn(Connection $db) => Templates::discard($db, $this->site(), 'home', $this->editing()['revision']));
        $this->assertSame(['Public', 'published'], [$this->editing()['sections'][0]['headline'], $this->editing()['state']]);
        $this->assertSame('published', $this->draft([['type' => 'hero', 'headline' => 'Public']])['state'], 'a draft that changes nothing is none');
        $this->refused('There is no draft.', fn(Connection $db) => Templates::discard($db, $this->site(), 'home', $this->editing()['revision']));
    }

    public function testNobodyOverwritesTheWorkOfSomeoneElse(): void
    {
        $mine = $this->editing()['revision'];
        $this->draft([['type' => 'hero', 'headline' => 'Theirs']]);
        foreach (['saveDraft', 'publish'] as $action) {
            $this->refused('Someone else has changed this', fn(Connection $db) => Templates::$action($db, $this->site(), 'home', [], $mine));
        }
        $this->refused('Someone else has changed this', fn(Connection $db) => Templates::discard($db, $this->site(), 'home', $mine));
        $this->assertSame('Theirs', $this->editing()['sections'][0]['headline']);

        $first = $this->draft([['type' => 'hero', 'headline' => 'One']]);
        $this->assertSame($this->editing()['revision'], $first['revision'], 'one can go on saving without a reload');
    }

    public function testTheLastVersionsAreKept(): void
    {
        foreach (range(1, Templates::MAX_VERSIONS + 3) as $i) {
            $this->publish([['type' => 'hero', 'headline' => "Version {$i}"]]);
        }
        $this->publish([['type' => 'hero', 'headline' => "Version {$i}"]]);
        $this->assertCount(Templates::MAX_VERSIONS, $versions = $this->versions(), 'publishing the same again adds none');
        Tx::run(fn(Connection $db) => Templates::restore($db, $this->site(), 'home', end($versions)['id'], $this->editing()['revision']));
        $this->assertSame('Version 4', $this->editing()['sections'][0]['headline']);
        $this->assertSame("Version {$i}", Templates::sections('site', 'home')[0]['headline'], 'visitors see it only once it is published');
        $this->refused('This version no longer exists.', fn(Connection $db) => Templates::restore($db, $this->site(), 'home', 'x', $this->editing()['revision']));
    }

    public function testAVersionSaysWhoPublishedIt(): void
    {
        $user = (string) (new Model('users'))->save(['name' => 'Ana', 'email' => 'ana@example.test', 'password' => 'x', 'status' => 'active']);
        $_SESSION['admin_user_id'] = $user;
        try {
            $this->publish([['type' => 'hero', 'headline' => 'Hello']]);
        } finally {
            unset($_SESSION['admin_user_id']);
        }
        $this->assertSame(['Ana'], array_column($this->versions(), 'author'));
        $this->assertSame([['created_by' => $user, 'updated_by' => $user]], $this->rows('SELECT created_by, updated_by FROM theme_landing_blocks'));
    }

    public function testThemesHaveLandingPagesOfTheirOwn(): void
    {
        $this->publish([['type' => 'hero', 'headline' => 'For default']]);
        $this->theme('frame');
        $this->assertNull(Templates::sections('site', 'home'));
        $this->assertCount(0, $this->versions());
        $this->publish([['type' => 'hero', 'headline' => 'For frame']]);
        $this->theme('default');
        $this->assertSame('For default', Templates::sections('site', 'home')[0]['headline']);
    }

    public function testAnExportCanBeImported(): void
    {
        $this->publish($sections = [['type' => 'hero', 'headline' => 'Ünï "x"', 'subheadline' => '', 'cta_text' => '', 'cta_link' => '/a', 'image' => ''], ['type' => 'rich-text', 'hidden' => true, 'html' => '<p>Hi</p>']]);
        $file = Templates::export($this->site());
        $this->publish([]);
        $import = fn(string $file): int => Tx::run(fn(Connection $db): int => Templates::import($db, $this->site(), $file));
        $this->assertSame(1, $import($file));
        $this->assertSame('draft', $this->editing()['state']);
        $this->assertSame($sections, $this->editing()['sections']);

        $evil = json_encode(['vertext_customizer' => 1, 'context' => 'site', 'templates' => ['home' => [['type' => 'rich-text', 'html' => '<script>alert(1)</script><p onclick="x">ok</p>'], ['type' => 'nonsense']], 'other' => []]]);
        $import($evil);
        $this->assertSame([['type' => 'rich-text', 'html' => 'alert(1)<p>ok</p>']], $this->editing()['sections']);
        foreach (['' => 'not a file', '[]' => 'not a file', '{"vertext_customizer":1,"context":"shop","templates":{"home":[]}}' => 'not for: Landing Page', '{"vertext_customizer":1,"context":"site","templates":{"x":[]}}' => 'nothing this page can use'] as $bad => $why) {
            $this->refused($why, fn(Connection $db) => Templates::import($db, $this->site(), (string) $bad));
        }
    }

    public function testPicturesInDraftsCountAsUsed(): void
    {
        (new \App\Modules\Media\Module())->install($this->db());
        $this->truncate(['media_files']);
        $id = (string) (new Model('media_files'))->save(['filename' => '2026/01/draft_only.png', 'thumbnail_path' => '2026/01/thumb_draft_only.png', 'original_name' => 'x.png', 'mime_type' => 'image/png', 'size' => 1]);
        $this->draft([['type' => 'hero', 'image' => '/uploads/media/2026/01/draft_only.png']]);
        $this->assertSame(['Theme "default"'], MediaUsage::find([$id]));
    }

    public function testAModuleThatIsRemovedTakesItsPagesWithIt(): void
    {
        $this->publish([['type' => 'hero']]);
        $this->sql("INSERT INTO theme_landing_blocks (context, template, theme_slug, blocks) VALUES ('shop', 'home', '', '[]')");
        $this->assertSame('shop home', $this->rows("SELECT name FROM theme_landing_blocks WHERE context = 'shop'")[0]['name']);
        Templates::forget($this->db(), 'shop');
        $this->assertSame(['site'], array_column($this->rows('SELECT context FROM theme_landing_blocks'), 'context'));
    }

    public function testAnEditorCanBeRenderedThroughTheTemplateCache(): void
    {
        $this->assertIsString(serialize(Contexts::get('site'))); // the cache serializes what a view receives
    }

    public function testOnlyEnabledModulesHaveAnEditor(): void
    {
        $this->assertSame(['site'], array_keys(Contexts::all()));
        $this->assertNull(Contexts::get('shop'));
        $this->assertNull(Contexts::get('nothing'));
        FixtureModule::load('ThemeCustomizer', 'Shop');
        $this->assertSame(['label' => 'Shop', 'permission' => 'shop.customize'], Contexts::all()['shop']);
    }

    public function testAPreviewHasAStyleSheetOfItsOwn(): void
    {
        \App\Modules\ThemeCustomizer\ThemeCustomizerHelper::setPreviewOverrides(['primary_color' => '#AA0000', 'font_family' => "Georgia, 'Times New Roman', serif"]);
        try {
            $url = \App\Modules\ThemeCustomizer\ThemeCustomizerHelper::cssUrl('http://site.test');
            $this->assertStringStartsWith('http://site.test/admin/theme-customizer/preview-css?primary_color=%23AA0000&font_family=Georgia', $url);
            $this->assertStringContainsString('--clr-accent:#AA0000', \App\Modules\ThemeCustomizer\ThemeCustomizerHelper::previewCss(['primary_color' => '#AA0000']));
        } finally {
            \App\Modules\ThemeCustomizer\ThemeCustomizerHelper::setPreviewOverrides([]);
        }
        $this->assertFileDoesNotExist(ROOT . 'Public/assets/generated/theme-preview.css');
    }

    private function site(): array
    {
        return Contexts::get('site');
    }

    private function editing(): array
    {
        return Templates::editing($this->site(), 'home');
    }

    private function draft(array $sections): array
    {
        return Tx::run(fn(Connection $db): array => Templates::saveDraft($db, $this->site(), 'home', $sections, $this->editing()['revision']));
    }

    private function publish(array $sections): void
    {
        Tx::run(fn(Connection $db): array => Templates::publish($db, $this->site(), 'home', $sections, $this->editing()['revision']));
    }

    private function versions(): array
    {
        return Templates::versions($this->db(), 'site', 'home');
    }

    private function refused(string $message, callable $work): void
    {
        try {
            Tx::run($work);
        } catch (\DomainException $e) {
            $this->assertStringContainsString($message, $e->getMessage());

            return;
        }
        $this->fail("Not refused: {$message}");
    }

    private function html(array $sections): string
    {
        return trim((string) preg_replace('/\s+/', ' ', ThemeEngine::partial('modules/theme-customizer/front/landing/index', ['sections' => Sections::html($sections, Blocks::types())])));
    }

    private function page(): string
    {
        ob_start();
        Blocks::render('');

        return (string) ob_get_clean();
    }

    private function theme(string $slug): void
    {
        (new \ReflectionProperty(ThemeEngine::class, 'resolvedTheme'))->setValue(null, $slug);
    }

    private function sql(string ...$statements): void
    {
        foreach ($statements as $sql) {
            $this->db()->query($sql);
            $this->db()->execute();
        }
    }

    private function rows(string $sql): array
    {
        $this->db()->query($sql);

        return $this->db()->resultSet() ?: [];
    }

    private function db(): Connection
    {
        static $orm = null; // keeps the connection out of the pool

        return ($orm ??= new Model('settings'))->db;
    }
}
