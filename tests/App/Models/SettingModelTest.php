<?php

declare(strict_types=1);

namespace Tests\App\Models;

use App\Models\SettingModel;
use Core\Model;
use Tests\App\Support\DatabaseTestCase;

final class SettingModelTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->forget();
    }

    protected function tearDown(): void
    {
        $this->forget();
        parent::tearDown();
    }

    public function testBooleanFalseSurvivesARoundTrip(): void
    {
        (new SettingModel())->setValue('phpunit_flag', false);

        $this->assertFalse((new SettingModel())->getValue('phpunit_flag'));
        $this->assertFalse((new SettingModel())->getBool('phpunit_flag', true));
    }

    public function testTheWordFalseIsNotTrue(): void
    {
        (new Model('settings'))->save(['key' => 'phpunit_flag', 'value' => 'false', 'type' => 'bool']);

        $this->assertFalse((new SettingModel())->getValue('phpunit_flag'));
    }

    public function testSavingAStringKeepsTheExistingType(): void
    {
        (new SettingModel())->setValue('phpunit_flag', 5);
        (new SettingModel())->setValue('phpunit_flag', '7');

        $this->assertSame(7, (new SettingModel())->getValue('phpunit_flag'));
    }

    public function testMissingKeyUsesTheDefault(): void
    {
        $this->assertTrue((new SettingModel())->getBool('phpunit_missing', true));
    }

    private function forget(): void
    {
        (new Model('settings'))->where('key', 'phpunit_flag')->delete();
        (new Model('settings'))->clearAllCache();
    }
}
