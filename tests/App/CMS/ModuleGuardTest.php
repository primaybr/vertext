<?php

declare(strict_types=1);

namespace Tests\App\CMS;

use App\CMS\ModuleManager;
use Core\Model;
use Core\Router;
use Tests\App\Support\DatabaseTestCase;

final class ModuleGuardTest extends DatabaseTestCase
{
    public function testInstallSettingKeysComeFromTheManifestInBothSpellings(): void
    {
        $this->assertSame(['newsletter_from_name', 'newsletter_from_email'], ModuleManager::installSettingKeys('newsletter'));
        $this->assertSame(['members_require_verification'], ModuleManager::installSettingKeys('members'));
        $this->assertSame([], ModuleManager::installSettingKeys('blog'));
        $this->assertSame([], ModuleManager::installSettingKeys('no-such-module'));
    }

    public function testFreshInstallsCanUpdateContactMessagesAndWebhookLogs(): void
    {
        $db = (new Model('settings'))->db;
        foreach (['contact_submissions', 'webhook_logs'] as $table) {
            $db->query("DROP TABLE IF EXISTS {$table} CASCADE");
            $db->execute();
        }
        (new \App\Modules\Contact\Module())->install($db);
        (new \App\Modules\Webhooks\Module())->install($db);

        (new Model('contact_submissions'))->withoutTimestamps()->save([
            'name' => 'V', 'email' => 'v@example.test', 'subject' => 's', 'message' => 'm',
        ]);
        $this->assertSame(1, (new Model('contact_submissions'))->where('email', 'v@example.test')->update(['status' => 'read']));

        $columns = (new Model('information_schema.columns'))->select('column_name')
            ->where('table_name', 'webhook_logs')->get();
        $this->assertContains('updated_at', array_column($columns, 'column_name'));
    }

    /** The Module Manager shows these lists before a module is installed, so they have to be what install() really adds. */
    public function testManifestsListThePermissionsTheirModulesInstall(): void
    {
        $db   = (new Model('permissions'))->db;
        $rows = static function (string $sql, array $binds = []) use ($db): array {
            $db->query($sql);
            $db->arrayBind($binds);

            return $db->resultSet() ?: [];
        };
        $order = array_flip(['Media', 'Gallery', 'ErpCore', 'ErpContacts', 'ErpAccounting', 'ErpInventory', 'ErpPurchasing', 'ErpSales', 'ErpHr', 'ErpPayroll']);
        $files = glob(ROOT . 'App/Modules/*/module.json');
        usort($files, static fn(string $a, string $b): int => ($order[basename(dirname($a))] ?? -1) <=> ($order[basename(dirname($b))] ?? -1));

        \App\Modules\ThemeCustomizer\LandingBlocksHelper::ensureSchema(); // runs once per process, so its table has to outlive the rollback
        // As in a real installation. Undone at the end, or later tests would find every module installed
        $all = [];
        $db->beginTransaction();
        try {
            foreach ($files as $file) {
                $manifest = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
                $class    = 'App\\Modules\\' . basename(dirname($file)) . '\\Module';
                $db->query('DELETE FROM permissions WHERE module = :module');
                $db->arrayBind([':module' => $manifest['slug']]);
                $db->execute();
                (new $class())->install($db);

                $installed = [];
                foreach ($rows('SELECT slug, name, description FROM permissions WHERE module = :module', [':module' => $manifest['slug']]) as $row) {
                    $installed[$row['slug']] = ['label' => $row['name'], 'description' => (string) $row['description']];
                }
                $this->assertEqualsCanonicalizing(array_keys($installed), array_keys($manifest['permissions'] ?? []), $manifest['slug']);
                $this->assertEquals($installed, $manifest['permissions'], $manifest['slug']);
                $all += $installed;
            }
            $known = [...array_keys($all), ...array_column($rows('SELECT slug FROM permissions'), 'slug')];
        } finally {
            $db->rollBack();
        }

        foreach (ModuleManager::declaredRoles() as $slug => $role) {
            foreach ($role['permissions'] as $permission) {
                $this->assertNotSame([], array_filter($known, static fn(string $p): bool => fnmatch($permission, $p)), "{$slug}: {$permission}");
            }
        }
        $brings = ModuleManager::brings(['erp-core', 'erp-sales']);
        $this->assertCount(10, $brings['permissions']);
        $this->assertSame(['ERP Manager', 'ERP Sales'], array_column($brings['roles'], 'label'));
        $this->assertSame(['permissions' => [], 'roles' => []], ModuleManager::brings(['no-such-module']));
    }

    public function testFeedIsServedAtTheAddressTheSiteLinksTo(): void
    {
        $router = new Router();
        (new \App\Modules\Blog\Module())->registerRoutes($router);

        $patterns = print_r((new \ReflectionProperty($router, 'routes'))->getValue($router), true);
        $this->assertStringContainsString('feed.rss', str_replace('\\', '', $patterns));
        $this->assertStringNotContainsString('feed.rst', str_replace('\\', '', $patterns));
    }

    public function testRequirementsOnTheCmsVersionAndPhpExtensions(): void
    {
        $error = static fn (array $requires): ?string => ModuleManager::requirementError(['requires' => $requires]);
        $app   = \App\CMS\Version::APP;

        foreach ([[], ['vertext' => '>=0.0.1'], ['vertext' => ">={$app}"], ['vertext' => $app], ['vertext' => '>=0.1.8a, <99.0'], ['extensions' => ['json']]] as $met) {
            $this->assertNull($error($met), json_encode($met));
        }
        $this->assertStringContainsString("this site runs {$app}", (string) $error(['vertext' => '>=99.0']));
        $this->assertStringContainsString('<0.1.0', (string) $error(['vertext' => '>=0.0.1, <0.1.0']));
        $this->assertStringContainsString('not valid', (string) $error(['vertext' => 'latest']));
        $this->assertStringContainsString('no_such_ext', (string) $error(['extensions' => ['json', 'no_such_ext']]));
    }

    public function testPatchLettersRankAboveTheReleaseTheyPatch(): void
    {
        $comparable = new \ReflectionMethod(ModuleManager::class, 'comparableVersion');
        $versions   = ['0.1.8', '0.1.8a', '0.1.8b', '0.1.9'];
        foreach (array_slice($versions, 1) as $i => $version) {
            $this->assertSame(1, version_compare($comparable->invoke(null, $version), $comparable->invoke(null, $versions[$i])), $version);
        }
    }

    public function testEveryShippedModuleCanRunOnThisVersionAndItsHandlersExist(): void
    {
        foreach (glob(ROOT . 'App/Modules/*/module.json') as $file) {
            $manifest = json_decode((string) file_get_contents($file), true);
            $this->assertNull(ModuleManager::requirementError($manifest), $file);

            $specs = array_merge(
                array_values($manifest['jobs'] ?? []),
                array_column($manifest['schedule'] ?? [], 'handler'),
                array_values($manifest['catalog'] ?? []),
                (array) ($manifest['currency'] ?? []),
                array_merge(...array_map(static fn ($specs) => (array) $specs, array_values($manifest['listeners'] ?? [])))
            );
            foreach ($specs as $spec) {
                $this->assertTrue(is_callable('App\\Modules\\' . basename(dirname($file)) . '\\' . $spec), "{$file}: {$spec}");
            }
        }
    }

    public function testTheSidebarGroupsModulesBySection(): void
    {
        $nav = static fn (string $label, string $section): array => [
            'label' => $label, 'icon' => '', 'path' => '/', 'active' => '', 'permission' => '', 'section' => $section, 'subnav' => [],
        ];
        \App\CMS\ModuleLoader::refresh();
        \App\CMS\ModuleLoader::navItems();
        (new \ReflectionProperty(\App\CMS\ModuleLoader::class, 'navItems'))
            ->setValue(null, [$nav('Sales', 'ERP'), $nav('Blog', 'Modules'), $nav('Stock', 'ERP')]);

        $sections = \App\CMS\ModuleLoader::navSectionsFor(static fn (): bool => true);
        \App\CMS\ModuleLoader::refresh();

        $this->assertSame(['Modules' => ['Blog'], 'ERP' => ['Sales', 'Stock']], array_map(static fn ($items) => array_column($items, 'label'), $sections));
    }
}
