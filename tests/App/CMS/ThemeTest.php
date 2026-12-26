<?php

declare(strict_types=1);

namespace Tests\App\CMS;

use App\CMS\I18n;
use App\CMS\ModuleLoader;
use App\Modules\ThemeCustomizer\ThemeCustomizerHelper;
use App\Theme\ThemeEngine;
use Core\Model;
use Tests\App\Support\DatabaseTestCase;
use Tests\App\Support\FixtureModule;

/** What every public page gets from the theme: addresses, language, slots, own colours. */
final class ThemeTest extends DatabaseTestCase
{
    private const VIEW = 'error/_404-content';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setting('site_url', 'https://shop.example');
        $this->setting('default_locale', 'en');
        FixtureModule::set([], []);
        $this->customize([]);
    }

    protected function tearDown(): void
    {
        I18n::setLocale('en');
        ModuleLoader::refresh();
        $this->customize([]);
        (new Model('settings'))->where('grp', 'theme-customizer')->delete();
        (new Model('settings'))->where('key', 'site_url')->update(['value' => '']);
        @unlink(ROOT . 'Public/assets/generated/theme-custom.css');
        parent::tearDown();
    }

    public function testAPageNamesItsLanguageAndItsOwnAddress(): void
    {
        $english = $this->page('/about?utm=1');
        $this->assertStringContainsString('<html lang="en">', $english);
        $this->assertStringContainsString('<link rel="canonical" href="https://shop.example/about">', $english);

        I18n::setLocale('id'); // the router has taken "/id" off the address
        $indonesian = $this->page('/about?utm=1');
        $this->assertStringContainsString('<html lang="id">', $indonesian);
        $this->assertStringContainsString('<link rel="canonical" href="https://shop.example/id/about">', $indonesian);
        foreach ([$english, $indonesian] as $html) { // both name each other, with complete addresses
            $this->assertStringContainsString('hreflang="en" href="https://shop.example/about"', $html);
            $this->assertStringContainsString('hreflang="id" href="https://shop.example/id/about"', $html);
        }

        $untranslated = $this->page('/about', ['page_lang' => 'en']);
        $this->assertStringContainsString('<html lang="en">', $untranslated);
        $this->assertStringContainsString('<link rel="canonical" href="https://shop.example/about">', $untranslated);
    }

    public function testEveryThemeCanReplaceAViewAndHasTheSlots(): void
    {
        FixtureModule::enable(['layout' => ['announcement' => 'Work::bar', 'header_actions' => 'Work::action']], ['search' => ['layout' => ['announcement' => 'Nope::missing']]]);
        foreach (array_column(ThemeEngine::discover(), 'slug') as $theme) {
            $file = ROOT . "App/Themes/{$theme}/views/" . self::VIEW . '.php';
            mkdir(dirname($file), 0777, true);
            file_put_contents($file, '<p>Own view of <?php echo htmlspecialchars($who); ?></p>');
            try {
                $html = $this->page('/', ['who' => $theme], $theme);
            } finally {
                unlink($file);
                @rmdir(dirname($file));
                @rmdir(dirname($file, 2));
            }
            $this->assertStringContainsString("<p>Own view of {$theme}</p>", $html);
            $this->assertMatchesRegularExpression('#<div class="site-announcement">\s*<b>Sale</b>\s*</div>\s*<header#', $html);
            $this->assertMatchesRegularExpression('#<div class="header-actions">\s*<a href="/base/cart">Go</a>#', $html);
            $this->assertStringNotContainsString('Own view', $this->page('/', [], $theme));
        }
        FixtureModule::set([], []);
        $this->assertStringNotContainsString('site-announcement', $this->page('/'));
    }

    public function testAChosenAccentAppliesInEveryModeAndStaysReadable(): void
    {
        $this->customize(['primary_color' => '#AA0000']);
        $css = $this->css();
        $this->assertStringContainsString('@media (prefers-color-scheme:dark){:root:root:not([data-theme=light]){', $css);
        $this->assertStringContainsString('--clr-accent-fill:#AA0000', $css);
        foreach (['#AA0000', '#1E3A5F', '#000000', '#FFFF00'] as $colour) {
            $this->assertGreaterThanOrEqual(4.5, ThemeCustomizerHelper::contrast(ThemeCustomizerHelper::onDark($colour), '#1D2133'), $colour);
        }
        $this->assertSame('#FFFF00', ThemeCustomizerHelper::onDark('#FFFF00')); // readable as it is

        // The navy of the default theme is a choice like any other; only an empty one means the theme's own
        $this->customize(['primary_color' => '#1E3A5F']);
        $this->assertStringContainsString('--clr-accent:#1E3A5F', $this->css());
        $this->customize(['primary_color' => '']);
        $this->assertStringNotContainsString('--clr-accent', $this->css());
    }

    public function testTheCustomizerStopsWhenItsModuleIsDisabled(): void
    {
        $this->customize(['logo_url' => '/uploads/logo.png', 'primary_color' => '#AA0000']);
        $this->assertStringContainsString('/uploads/logo.png', $this->page('/'));
        $this->assertStringContainsString('theme-custom.css', $this->page('/'));
        FixtureModule::set([], []);
        $this->assertStringNotContainsString('/uploads/logo.png', $this->page('/'));
        $this->assertStringNotContainsString('theme-custom.css', $this->page('/'));
    }

    private function css(): string
    {
        ThemeCustomizerHelper::regenerateCustomCssFile();

        return (string) file_get_contents(ROOT . 'Public/assets/generated/theme-custom.css');
    }

    /** Enable the customizer with these settings, or forget them all. */
    private function customize(array $settings): void
    {
        (new \ReflectionProperty(ThemeCustomizerHelper::class, 'settings'))->setValue(null, null);
        foreach ($settings as $key => $value) {
            $this->setting($key, $value, 'theme-customizer');
        }
        if ($settings !== []) {
            FixtureModule::load('ThemeCustomizer');
        }
    }

    private function setting(string $key, string $value, string $group = 'general'): void
    {
        (new Model('settings'))->where('key', $key)->delete();
        (new Model('settings'))->save(['key' => $key, 'value' => $value, 'grp' => $group]);
    }

    private function page(string $address, array $data = [], string $theme = 'default'): string
    {
        (new \ReflectionProperty(ThemeEngine::class, 'resolvedTheme'))->setValue(null, $theme);
        $_SERVER['REQUEST_URI'] = $address;
        ob_start();
        ThemeEngine::render(self::VIEW, $data + ['baseUrl' => '/base']);

        return (string) ob_get_clean();
    }
}
