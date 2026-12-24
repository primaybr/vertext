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

    public function testFeedIsServedAtTheAddressTheSiteLinksTo(): void
    {
        $router = new Router();
        (new \App\Modules\Blog\Module())->registerRoutes($router);

        $patterns = print_r((new \ReflectionProperty($router, 'routes'))->getValue($router), true);
        $this->assertStringContainsString('feed.rss', str_replace('\\', '', $patterns));
        $this->assertStringNotContainsString('feed.rst', str_replace('\\', '', $patterns));
    }
}
