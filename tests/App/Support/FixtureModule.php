<?php

declare(strict_types=1);

// Handlers of a pretend module named "fixture", installed by FixtureModule::enable()

namespace App\Modules\Fixture {
    final class Work
    {
        /** @var list<array> */
        public static array $calls = [];
        public static ?string $failWith = null;

        public static function bar(): string
        {
            return '<b>Sale</b>';
        }

        public static function action(string $baseUrl): string
        {
            return '<a href="' . $baseUrl . '/cart">Go</a>';
        }

        public static function handle(array $payload = [], string $event = ''): void
        {
            self::$calls[] = $event === '' ? $payload : [$event, $payload];
            if (self::$failWith !== null) {
                throw new \RuntimeException(self::$failWith);
            }
        }
    }
}

namespace Tests\App\Support {
    use App\CMS\ModuleLoader;
    use App\Modules\Fixture\Work;

    final class FixtureModule
    {
        /** Make ModuleLoader report exactly these manifests, next to nothing from the database. */
        public static function enable(array $manifest, array $others = []): void
        {
            Work::$calls    = [];
            Work::$failWith = null;
            self::set(['fixture' => $manifest] + $others, ['fixture' => 'Fixture'] + array_combine(array_keys($others), array_map(ucfirst(...), array_keys($others))));
        }

        /** Report these real modules as enabled, by directory. */
        public static function load(string ...$directories): void
        {
            $manifests = [];
            foreach ($directories as $directory) {
                $manifest = json_decode((string) file_get_contents(ROOT . "App/Modules/{$directory}/module.json"), true, flags: JSON_THROW_ON_ERROR);
                $manifests[$manifest['slug']] = $manifest;
            }
            self::set($manifests, array_combine(array_keys($manifests), $directories));
        }

        public static function set(array $manifests, array $directories): void
        {
            ModuleLoader::refresh();
            ModuleLoader::getEnabled();
            foreach (['enabled' => array_keys($manifests), 'manifests' => $manifests, 'directories' => $directories] as $property => $value) {
                (new \ReflectionProperty(ModuleLoader::class, $property))->setValue(null, $value);
            }
        }
    }
}
