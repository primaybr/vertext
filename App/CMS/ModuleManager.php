<?php

declare(strict_types=1);

namespace App\CMS;

/**
 * ModuleManager - lifecycle manager for non-core installable modules.
 *
 * Responsibilities:
 *  - discover()      Scan App/Modules/ for packages not yet in the DB
 *  - install()       Run Module::install(), copy views, register in DB, clear route cache
 *  - uninstall()     Run Module::uninstall(), remove views, remove DB row, clear route cache
 *  - loadRoutes()    Register enabled module routes into the router (once per request)
 *  - clearRouteCache() Delete Cache/routes.cache so Routes.php is fully re-evaluated
 *
 * Security model:
 *  Modules are trusted developer code placed on the server filesystem.
 *  All slug and directory-name inputs are validated with strict regex before
 *  any filesystem or class-construction operation.
 */
class ModuleManager
{
    private const MODULES_DIR = ROOT . 'App'    . DS . 'Modules' . DS;
    private const BUNDLES_DIR = ROOT . 'App'    . DS . 'Bundles' . DS;
    private const VIEWS_OUT   = ROOT . 'App'    . DS . 'Views'   . DS . 'modules' . DS;
    private const ASSETS_OUT  = ROOT . 'Public' . DS . 'assets'  . DS . 'modules' . DS;
    private const ROUTE_CACHE = ROOT . 'Cache'  . DS . 'routes.cache';

    /** Prevent loadRoutes() from querying the DB more than once per request */
    private static bool $routesLoaded = false;

    // -- Discovery --------------------------------------------------------------

    /**
     * Return manifests for modules present in App/Modules/ but not yet installed.
     * Each entry includes a 'directory' key (the folder name, e.g. "Blog").
     */
    public static function discover(): array
    {
        if (!is_dir(self::MODULES_DIR)) {
            return [];
        }

        $rows      = (new \Core\Model('modules'))->get() ?: [];
        $installed = array_column($rows, 'slug');

        $bySlug = self::scanManifestsBySlug();

        $available = [];
        foreach ($bySlug as $slug => $entries) {
            // Ambiguous on disk (two+ directories claim the same slug) - can't safely
            // offer this for install until the collision is resolved. See
            // findSlugCollisions() for the full report surfaced to the admin UI.
            if (count($entries) > 1) {
                continue;
            }

            if (in_array($slug, $installed, true)) {
                continue;
            }

            $manifest = $entries[0]['manifest'];
            $manifest['directory'] = $entries[0]['directory'];
            $available[] = $manifest;
        }

        return $available;
    }

    /**
     * Detect slug collisions: either two+ App/Modules/ directories declaring the
     * same slug, or an on-disk manifest whose slug is already installed under a
     * *different* directory. Without this, discover() simply drops the colliding
     * manifest with no explanation, and install()/loadRoutes() would otherwise
     * resolve the ambiguity silently by filesystem enumeration order - i.e. the
     * "wrong" Module.php could run with no indication why.
     *
     * @return array<int, array{slug: string, directories: array<int, string>, installed_directory: ?string}>
     */
    public static function findSlugCollisions(): array
    {
        $bySlug = self::scanManifestsBySlug();
        if (empty($bySlug)) {
            return [];
        }

        $installedRows = (new \Core\Model('modules'))->select('slug, directory')->get() ?: [];
        $installedDirBySlug = [];
        foreach ($installedRows as $row) {
            $installedDirBySlug[$row['slug']] = $row['directory'] ?? null;
        }

        $collisions = [];
        foreach ($bySlug as $slug => $entries) {
            $dirs = array_column($entries, 'directory');
            $installedDir = $installedDirBySlug[$slug] ?? null;

            $isCollision = count($dirs) > 1
                || ($installedDir !== null && !in_array($installedDir, $dirs, true));

            if (!$isCollision) {
                continue;
            }

            $allDirs = $dirs;
            if ($installedDir !== null && !in_array($installedDir, $allDirs, true)) {
                $allDirs[] = $installedDir;
            }

            $collisions[] = [
                'slug'                => $slug,
                'directories'         => array_values(array_unique($allDirs)),
                'installed_directory' => $installedDir,
            ];
        }

        return $collisions;
    }

    /**
     * Scan every App/Modules/*\/module.json and group by declared slug.
     * Shared by discover(), findSlugCollisions(), and install()'s ambiguity guard
     * so there is exactly one place that walks the filesystem for this.
     *
     * @return array<string, array<int, array{directory: string, manifest: array}>>
     */
    private static function scanManifestsBySlug(): array
    {
        if (!is_dir(self::MODULES_DIR)) {
            return [];
        }

        $bySlug = [];
        foreach (glob(self::MODULES_DIR . '*', GLOB_ONLYDIR) as $modDir) {
            $manifestFile = $modDir . DS . 'module.json';
            if (!file_exists($manifestFile)) {
                continue;
            }

            $manifest = json_decode((string) file_get_contents($manifestFile), true);
            if (!is_array($manifest) || empty($manifest['slug']) || !self::validSlug($manifest['slug'])) {
                continue;
            }

            $bySlug[$manifest['slug']][] = [
                'directory' => basename($modDir),
                'manifest'  => $manifest,
            ];
        }

        return $bySlug;
    }

    /**
     * The ready-made roles modules declare under "roles" in module.json.
     *
     * @return array<string, array{label: string, description: string, module: string, permissions: list<string>}> By role slug
     */
    public static function declaredRoles(): array
    {
        $roles = [];
        foreach (self::scanManifestsBySlug() as $module => $entries) {
            foreach ($entries[0]['manifest']['roles'] ?? [] as $slug => $role) {
                $roles[$slug] = ['label' => $role['label'], 'description' => $role['description'] ?? '', 'module' => $module, 'permissions' => $role['permissions'] ?? []];
            }
        }

        return $roles;
    }

    /**
     * What modules add to the Roles page, from "permissions" and "roles" in their module.json.
     *
     * @param  list<string> $slugs
     * @return array{permissions: list<array{label: string, description: string}>, roles: list<array{label: string, description: string}>}
     */
    public static function brings(array $slugs): array
    {
        $manifests = self::scanManifestsBySlug();
        $brings    = ['permissions' => [], 'roles' => []];
        foreach ($slugs as $slug) {
            foreach (array_keys($brings) as $kind) {
                foreach ((array) ($manifests[$slug][0]['manifest'][$kind] ?? []) as $entry) {
                    $brings[$kind][] = ['label' => (string) ($entry['label'] ?? ''), 'description' => (string) ($entry['description'] ?? '')];
                }
            }
        }

        return $brings;
    }

    // -- Bundles ----------------------------------------------------------------

    /**
     * Return all bundle manifests from App/Bundles/, annotated with install status.
     * Each entry includes 'modules' with per-entry 'installed' flag and overall
     * 'status': 'installed' | 'partial' | 'none'.
     */
    public static function getBundles(): array
    {
        if (!is_dir(self::BUNDLES_DIR)) {
            return [];
        }

        $installed = array_column(
            (new \Core\Model('modules'))->select('slug')->where('status', 'enabled')->get() ?: [],
            'slug'
        );

        $bundles = [];
        foreach (glob(self::BUNDLES_DIR . '*', GLOB_ONLYDIR) as $bundleDir) {
            $file = $bundleDir . DS . 'bundle.json';
            if (!file_exists($file)) {
                continue;
            }

            $manifest = json_decode((string) file_get_contents($file), true);
            if (!is_array($manifest) || empty($manifest['slug']) || empty($manifest['modules'])) {
                continue;
            }

            $requiredSlugs = array_column(
                array_filter($manifest['modules'], fn($m) => !empty($m['required'])),
                'slug'
            );

            $installedCount  = 0;
            $totalCount      = count($manifest['modules']);
            $allRequiredMet  = true;

            foreach ($manifest['modules'] as &$mod) {
                $mod['installed'] = in_array($mod['slug'], $installed, true);
                if ($mod['installed']) {
                    $installedCount++;
                }
                if (!empty($mod['required']) && !$mod['installed']) {
                    $allRequiredMet = false;
                }
            }
            unset($mod);

            if ($installedCount === $totalCount) {
                $status = 'installed';
            } elseif ($installedCount > 0) {
                $status = 'partial';
            } else {
                $status = 'none';
            }

            $manifest['status']          = $status;
            $manifest['installed_count'] = $installedCount;
            $manifest['total_count']     = $totalCount;
            $manifest['all_required_met'] = $allRequiredMet;
            $bundles[] = $manifest;
        }

        return $bundles;
    }

    /**
     * Install multiple modules in dependency-safe order.
     * Already-installed modules are skipped (not an error).
     * Returns a per-slug result array: ['slug' => ['success' => bool, 'name' => str, 'message' => str, 'skipped' => bool]].
     */
    public static function installBatch(array $slugs): array
    {
        $ordered = self::topologicalSort($slugs);
        $results = [];

        foreach ($ordered as $slug) {
            $existing = (new \Core\Model('modules'))->select('id, name')->where('slug', $slug)->get(1);
            if ($existing) {
                $results[$slug] = ['success' => true, 'skipped' => true, 'name' => $existing['name'] ?? $slug, 'message' => 'Already installed.'];
                continue;
            }

            $result = self::install($slug);
            $results[$slug] = array_merge(['skipped' => false], $result);
        }

        return $results;
    }

    /**
     * Order slugs so that each module is installed after its requires.modules dependencies.
     * Uses Kahn's topological sort. Slugs whose manifests cannot be found are placed at end.
     * Does not include already-installed modules in the ordering (they are not re-installed).
     */
    private static function topologicalSort(array $slugs): array
    {
        $slugSet  = array_flip($slugs);
        $manifests = [];
        $inDegree  = [];
        $adjList   = [];

        foreach ($slugs as $slug) {
            $inDegree[$slug] = 0;
            $adjList[$slug]  = [];
        }

        foreach ($slugs as $slug) {
            $info = self::findBySlug($slug);
            if (!$info) {
                $manifests[$slug] = null;
                continue;
            }
            $manifests[$slug] = $info[0];
            $deps = $info[0]['requires']['modules'] ?? [];
            foreach ($deps as $dep) {
                if (isset($slugSet[$dep])) {
                    $adjList[$dep][] = $slug;
                    $inDegree[$slug]++;
                }
            }
        }

        $queue  = [];
        foreach ($slugs as $slug) {
            if ($inDegree[$slug] === 0) {
                $queue[] = $slug;
            }
        }

        $sorted = [];
        while (!empty($queue)) {
            $current  = array_shift($queue);
            $sorted[] = $current;
            foreach ($adjList[$current] as $neighbor) {
                $inDegree[$neighbor]--;
                if ($inDegree[$neighbor] === 0) {
                    $queue[] = $neighbor;
                }
            }
        }

        // Append any remaining (cycle or missing manifest) at end
        $remaining = array_diff($slugs, $sorted);
        return array_merge($sorted, array_values($remaining));
    }

    // -- Install ----------------------------------------------------------------

    /**
     * Install a module by its slug:
     *  1. Validate slug and find the module directory
     *  2. Load App/Modules/{Dir}/Module.php and verify it implements ModuleInterface
     *  3. Run Module::install($db) inside a transaction
     *  4. Insert row in the modules table
     *  5. Deploy views from App/Modules/{Dir}/Views/ → App/Views/modules/{slug}/
     *  6. Refresh the module cache and clear the route cache
     */
    public static function install(string $slug): array
    {
        if (!self::validSlug($slug)) {
            return ['success' => false, 'message' => 'Invalid module slug.'];
        }

        // Check already installed via ORM
        if ((new \Core\Model('modules'))->select('id')->where('slug', $slug)->get(1)) {
            return ['success' => false, 'message' => "Module \"{$slug}\" is already installed."];
        }

        $info = self::findBySlug($slug);
        if (!$info) {
            return ['success' => false, 'message' => "No module with slug \"{$slug}\" found in App/Modules/."];
        }

        // Refuse if this slug is ambiguous - two+ directories in App/Modules/ declare
        // it. Without this guard, findBySlug() above silently picked whichever
        // directory glob() happened to enumerate first, meaning the wrong Module.php
        // could run with no indication why. Rename one module's slug to resolve.
        $claimants = self::scanManifestsBySlug()[$slug] ?? [];
        if (count($claimants) > 1) {
            $dirs = implode('", "', array_column($claimants, 'directory'));
            return ['success' => false, 'message' => "Ambiguous module slug \"{$slug}\": declared by multiple directories (\"{$dirs}\"). Rename the slug in one module's module.json before installing either."];
        }

        [$manifest, $modDir, $dirName] = $info;

        $error = self::requirementError($manifest);
        if ($error !== null) {
            return ['success' => false, 'message' => "Cannot install: {$error}"];
        }

        // Check module dependencies before attempting install
        $depCheck = self::checkModuleDeps($manifest);
        if (!$depCheck['ok']) {
            $missing = implode('", "', $depCheck['missing']);
            return ['success' => false, 'message' => "Cannot install: required module(s) are not installed: \"{$missing}\"."];
        }

        if (!self::validDirName($dirName)) {
            return ['success' => false, 'message' => 'Module directory name contains invalid characters.'];
        }

        $moduleFile = $modDir . DS . 'Module.php';
        if (!file_exists($moduleFile)) {
            return ['success' => false, 'message' => "Module.php is missing in \"{$dirName}\"."];
        }

        // Borrow one pool connection for the entire transaction so that the module's
        // DDL/DML and the modules-table insert all share the same connection handle.
        // $orm must stay in scope until the transaction is done - its destructor returns
        // the connection to the pool.
        $orm  = new \Core\Model('modules');
        $conn = $orm->db;

        $inTransaction = false;
        try {
            require_once $moduleFile;
            $className = "App\\Modules\\{$dirName}\\Module";

            if (!class_exists($className)) {
                return ['success' => false, 'message' => "Class {$className} not found after loading Module.php."];
            }
            if (!is_a($className, ModuleInterface::class, true)) {
                return ['success' => false, 'message' => "{$className} must implement App\\CMS\\ModuleInterface."];
            }

            $conn->beginTransaction();
            $inTransaction = true;

            (new $className())->install($conn);

            // Insert the module record on the same connection so it is part of the transaction.
            \Core\Model::on($conn, 'modules')->save([
                'name'        => $manifest['name']        ?? $dirName,
                'slug'        => $slug,
                'version'     => $manifest['version']     ?? '1.0.0',
                'description' => $manifest['description'] ?? '',
                'author'      => $manifest['author']      ?? '',
                'is_core'     => false,
                'status'      => 'enabled',
                'directory'   => $dirName,
            ]);

            $conn->endTransaction();
            $inTransaction = false;

        } catch (\Throwable $e) {
            if ($inTransaction) {
                $conn->cancelTransaction();
            }
            return ['success' => false, 'message' => $e->getMessage()];
        }

        // Deploy views and assets (outside transaction - filesystem ops are not rolled back)
        self::deployViews($modDir, $slug);
        self::deployAssets($modDir, $slug);

        ModuleLoader::refresh();
        self::clearRouteCache();
        self::syncCoreModuleVersions();

        $result = ['success' => true, 'name' => $manifest['name'] ?? $dirName];
        if (!empty($manifest['setup'])) {
            $result['setup_url'] = $manifest['setup'];
        }
        return $result;
    }

    // -- Uninstall --------------------------------------------------------------

    /**
     * Uninstall a module by its slug:
     *  1. Guard: slug valid, module installed, not core
     *  2. Run Module::uninstall($db) inside a transaction
     *  3. Delete row from modules table
     *  4. Remove deployed views
     *  5. Refresh module cache and route cache
     */
    public static function uninstall(string $slug): array
    {
        if (!self::validSlug($slug)) {
            return ['success' => false, 'message' => 'Invalid module slug.'];
        }

        $row = (new \Core\Model('modules'))
            ->select('id, name, is_core, directory')
            ->where('slug', $slug)
            ->get(1);

        if (!$row) {
            return ['success' => false, 'message' => "Module \"{$slug}\" is not installed."];
        }

        if ((bool) $row['is_core']) {
            return ['success' => false, 'message' => 'Core modules cannot be uninstalled.'];
        }

        // Block uninstall if other installed modules depend on this one
        // (disabled ones too: their tables may reference this module's tables)
        $dependents = self::checkDependents($slug, true);
        if (!empty($dependents)) {
            $names = implode('", "', $dependents);
            return ['success' => false, 'message' => "Cannot uninstall: \"{$names}\" depends on this module. Uninstall it first."];
        }

        $dirName = $row['directory'] ?? null;

        // Run Module::uninstall() if the class is available
        if ($dirName && self::validDirName($dirName)) {
            $moduleFile = self::MODULES_DIR . $dirName . DS . 'Module.php';
            if (file_exists($moduleFile)) {
                // Borrow one pool connection so the module's DROP/DELETE statements
                // all share the same transaction handle.
                $orm  = new \Core\Model('modules');
                $conn = $orm->db;

                $inTransaction = false;
                try {
                    require_once $moduleFile;
                    $className = "App\\Modules\\{$dirName}\\Module";

                    if (class_exists($className) && is_a($className, ModuleInterface::class, true)) {
                        $instance = new $className();

                        // Optional duck-typed hook: a message here refuses the uninstall,
                        // e.g. while the module holds records that must be kept
                        $refusal = method_exists($instance, 'canUninstall') ? $instance->canUninstall($conn) : null;
                        if (is_string($refusal) && $refusal !== '') {
                            return ['success' => false, 'message' => $refusal];
                        }

                        $conn->beginTransaction();
                        $inTransaction = true;
                        $instance->uninstall($conn);
                        $conn->endTransaction();
                        $inTransaction = false;
                    }
                } catch (\Throwable $e) {
                    if ($inTransaction) {
                        $conn->cancelTransaction();
                    }
                    return ['success' => false, 'message' => 'Uninstall script failed: ' . $e->getMessage()];
                }
            }
        }

        // Extra guard: is_core = FALSE in the WHERE prevents accidental core deletion
        (new \Core\Model('modules'))
            ->where('slug', $slug)
            ->whereQuery('is_core = FALSE')
            ->delete();

        Jobs::forgetModule($slug);

        if ($dirName) {
            self::removeViews($slug);
            self::removeAssets($slug);
        }

        ModuleLoader::refresh();
        self::clearRouteCache();
        self::syncCoreModuleVersions();

        return ['success' => true];
    }

    // -- Update -------------------------------------------------------------

    /**
     * Compare an on-disk manifest version against the installed DB version.
     * Returns null when there is nothing newer to offer.
     */
    public static function checkForUpdate(array $manifest, string $installedVersion): ?array
    {
        $manifestVersion = $manifest['version'] ?? null;
        if (!$manifestVersion || !version_compare($manifestVersion, $installedVersion, '>')) {
            return null;
        }
        return ['from' => $installedVersion, 'to' => $manifestVersion];
    }

    /**
     * Upgrade an installed module to the version declared in its module.json:
     *  1. Guard: slug valid, module installed, not core, manifest found, version actually newer
     *  2. Call Module::upgrade($db, $fromVersion) if the module defines it - this is a
     *     duck-typed, optional convention (see ModuleInterface's class docblock), not
     *     part of the interface itself, so existing modules need no changes to keep working
     *  3. Install modules the new version requires in addition
     *  4. Update the modules.version DB column
     *  5. Redeploy views/assets in case the new version ships updated ones
     */
    public static function upgrade(string $slug): array
    {
        if (!self::validSlug($slug)) {
            return ['success' => false, 'message' => 'Invalid module slug.'];
        }

        $row = (new \Core\Model('modules'))
            ->select('id, name, version, directory, is_core')
            ->where('slug', $slug)
            ->get(1);

        if (!$row) {
            return ['success' => false, 'message' => "Module \"{$slug}\" is not installed."];
        }

        if ((bool) $row['is_core']) {
            return ['success' => false, 'message' => 'Core modules update automatically with the CMS version.'];
        }

        $info = self::findBySlug($slug);
        if (!$info) {
            return ['success' => false, 'message' => "No module.json found for \"{$slug}\" in App/Modules/."];
        }
        [$manifest, $modDir, $dirName] = $info;

        $update = self::checkForUpdate($manifest, $row['version'] ?? '0.0.0');
        if (!$update) {
            return ['success' => false, 'message' => "\"{$slug}\" is already up to date."];
        }

        $error = self::requirementError($manifest);
        if ($error !== null) {
            return ['success' => false, 'message' => "Cannot update: {$error}"];
        }

        if (!self::validDirName($dirName)) {
            return ['success' => false, 'message' => 'Module directory name contains invalid characters.'];
        }

        $moduleFile = $modDir . DS . 'Module.php';
        if (!file_exists($moduleFile)) {
            return ['success' => false, 'message' => "Module.php is missing in \"{$dirName}\"."];
        }

        $added = [];
        $error = self::installRequired($manifest, $added);
        if ($error !== null) {
            return ['success' => false, 'message' => "Cannot update: {$error}"];
        }

        // Same borrowed-connection transaction pattern as install() above.
        $orm  = new \Core\Model('modules');
        $conn = $orm->db;

        $inTransaction = false;
        try {
            require_once $moduleFile;
            $className = "App\\Modules\\{$dirName}\\Module";

            if (!class_exists($className) || !is_a($className, ModuleInterface::class, true)) {
                return ['success' => false, 'message' => "{$className} must implement App\\CMS\\ModuleInterface."];
            }

            $instance = new $className();

            $conn->beginTransaction();
            $inTransaction = true;

            // Optional duck-typed hook - only runs if the module opts in; otherwise
            // this is a pure version-column sync with nothing to migrate.
            if (method_exists($instance, 'upgrade')) {
                $instance->upgrade($conn, $update['from']);
            }

            \Core\Model::on($conn, 'modules')
                ->where('slug', $slug)
                ->update(['version' => $update['to']]);

            $conn->endTransaction();
            $inTransaction = false;

        } catch (\Throwable $e) {
            if ($inTransaction) {
                $conn->cancelTransaction();
            }
            return ['success' => false, 'message' => $e->getMessage()];
        }

        // Filesystem redeploy is not transactional, same as install().
        self::deployViews($modDir, $slug);
        self::deployAssets($modDir, $slug);

        ModuleLoader::refresh();
        self::clearRouteCache();
        self::syncCoreModuleVersions();

        return ['success' => true, 'name' => $manifest['name'] ?? $dirName, 'from' => $update['from'], 'to' => $update['to'], 'installed' => $added];
    }

    /**
     * Install the modules a new version requires and that are not there yet, their own requirements first.
     *
     * @param array<string, string> $added Receives slug => name of each module that was installed
     * @return ?string Why it failed
     */
    private static function installRequired(array $manifest, array &$added): ?string
    {
        foreach ($manifest['requires']['modules'] ?? [] as $slug) {
            if ((new \Core\Model('modules'))->select('id')->where('slug', $slug)->get(1)) {
                continue;
            }
            $needed = self::findBySlug($slug);
            $error  = $needed === null ? null : self::installRequired($needed[0], $added);
            if ($error !== null) {
                return $error;
            }
            $result = self::install($slug);
            if (!$result['success']) {
                return "it needs the module \"{$slug}\". {$result['message']}";
            }
            $added[$slug] = $result['name'];
        }

        return null;
    }

    /**
     * Best-effort sync of core module rows to the live Version::APP constant.
     * Core modules have no on-disk manifest to re-read live the way addon modules
     * do (see ModulesController::index()'s display override), so this keeps the
     * stored value from drifting too far behind reality. Not the source of truth -
     * display always substitutes Version::APP regardless of what is stored here.
     */
    private static function syncCoreModuleVersions(): void
    {
        try {
            (new \Core\Model('modules'))
                ->whereQuery('is_core = TRUE')
                ->where('version', Version::APP, '!=')
                ->update(['version' => Version::APP]);
        } catch (\Throwable) {
            // Non-fatal - ModulesController::index() overrides the display value regardless.
        }
    }

    // -- Route loading ----------------------------------------------------------

    /**
     * Register routes for all enabled non-core modules into $router.
     * Called from Config/Routes.php on every request.
     * Skipped if CMS is not installed yet (setup wizard state).
     * Uses a per-request static flag so the DB is queried at most once.
     */
    public static function loadRoutes(\Core\Router $router): void
    {
        if (self::$routesLoaded) {
            return;
        }
        self::$routesLoaded = true;

        if (!Installer::isInstalled()) {
            return;
        }

        try {
            $modules = (new \Core\Model('modules'))
                ->select('slug, directory')
                ->whereQuery('is_core = FALSE')
                ->where('status', 'enabled')
                ->whereNotNull('directory')
                ->orderBy('name', 'ASC')
                ->get() ?: [];
        } catch (\Throwable $e) {
            return;
        }

        foreach ($modules as $mod) {
            $dirName = $mod['directory'];

            if (!self::validDirName($dirName)) {
                continue;
            }

            $moduleFile = self::MODULES_DIR . $dirName . DS . 'Module.php';
            if (!file_exists($moduleFile)) {
                continue;
            }

            try {
                require_once $moduleFile;
                $className = "App\\Modules\\{$dirName}\\Module";

                if (!class_exists($className) || !is_a($className, ModuleInterface::class, true)) {
                    continue;
                }

                (new $className())->registerRoutes($router);
            } catch (\Throwable $e) {
                // Non-fatal: one broken module must not prevent others from loading
                (new \Core\Log())->write("Module \"{$dirName}\" could not register its routes: " . $e->getMessage());
            }
        }
    }

    // -- Cache ------------------------------------------------------------------

    /**
     * Delete the route cache file.
     * The next request will fully re-evaluate Config/Routes.php,
     * re-registering all module routes including newly installed ones.
     */
    public static function clearRouteCache(): void
    {
        if (file_exists(self::ROUTE_CACHE)) {
            @unlink(self::ROUTE_CACHE);
        }

        // Also flush the ORM query cache so the next request reads the modules
        // table fresh from DB (the cached query would otherwise return stale results
        // for up to an hour after install/uninstall).
        $dbCacheDir = ROOT . 'Cache' . DS . 'database' . DS;
        if (is_dir($dbCacheDir)) {
            foreach (glob($dbCacheDir . '*.cache') ?: [] as $f) {
                @unlink($f);
            }
        }

        // Also flush compiled view templates - route changes (e.g. a module's
        // front-end base path) can be baked into cached nav/layout output.
        try {
            (new \Core\Cache\TemplateCache())->clear();
        } catch (\Throwable) {
            // Template cache dir may not exist yet - non-fatal.
        }
    }

    // -- Dependency helpers -----------------------------------------------------

    /**
     * Return per-slug install status for a module manifest's requires.modules list.
     * Used by the modules admin UI to show green/red dependency badges.
     *
     * @return array<int, array{slug: string, installed: bool}>
     */
    public static function getDependencyInfo(array $manifest): array
    {
        $required = $manifest['requires']['modules'] ?? [];
        if (empty($required)) {
            return [];
        }

        $installed = array_column(
            (new \Core\Model('modules'))->select('slug')->where('status', 'enabled')->get() ?: [],
            'slug'
        );

        $deps = [];
        foreach ($required as $slug) {
            $deps[] = ['slug' => $slug, 'installed' => in_array($slug, $installed, true)];
        }
        return $deps;
    }

    /**
     * Why this server cannot run a module, from its requires.vertext (">=0.1.9",
     * several conditions separated by commas) and requires.extensions
     * (["bcmath"]), or null when it can.
     */
    public static function requirementError(array $manifest): ?string
    {
        foreach (array_filter(array_map('trim', explode(',', (string) ($manifest['requires']['vertext'] ?? '')))) as $condition) {
            if (preg_match('/^(>=|<=|>|<|=)?\s*(\d+(?:\.\d+)*[a-z]?)$/', $condition, $m) !== 1) {
                return "its version requirement \"{$condition}\" is not valid.";
            }
            if (!version_compare(self::comparableVersion(Version::APP), self::comparableVersion($m[2]), $m[1] ?: '=')) {
                return "it needs Vertext {$condition}, this site runs " . Version::APP . '.';
            }
        }

        $missing = array_filter(
            (array) ($manifest['requires']['extensions'] ?? []),
            static fn ($extension) => !extension_loaded((string) $extension)
        );

        return $missing === []
            ? null
            : 'the PHP extension(s) "' . implode('", "', $missing) . '" are not enabled on this server.';
    }

    /** Patch letters rank above the release they patch: 0.1.8a becomes 0.1.8.1, which version_compare() orders right. */
    private static function comparableVersion(string $version): string
    {
        return (string) preg_replace_callback('/(?<=\d)[a-z]$/', static fn ($m) => '.' . (ord($m[0]) - 96), $version);
    }

    /**
     * Verify all module slugs listed in requires.modules are installed and enabled.
     * Returns ['ok' => bool, 'missing' => [slugs...]].
     */
    private static function checkModuleDeps(array $manifest): array
    {
        $required = $manifest['requires']['modules'] ?? [];
        if (empty($required)) {
            return ['ok' => true, 'missing' => []];
        }

        $installed = array_column(
            (new \Core\Model('modules'))->select('slug')->where('status', 'enabled')->get() ?: [],
            'slug'
        );

        $missing = array_filter($required, fn($dep) => !in_array($dep, $installed, true));
        return ['ok' => empty($missing), 'missing' => array_values($missing)];
    }

    /**
     * Why an installed module cannot be switched to $newStatus, or null when it can:
     * enabling needs its own requirements enabled, disabling needs nothing enabled
     * that still relies on it.
     */
    public static function statusChangeError(string $slug, string $newStatus): ?string
    {
        if ($newStatus === 'enabled') {
            $info  = self::findBySlug($slug);
            $error = $info ? self::requirementError($info[0]) : null;
            if ($error !== null) {
                return "Cannot enable: {$error}";
            }
            $deps = $info ? self::checkModuleDeps($info[0]) : ['ok' => true, 'missing' => []];

            return $deps['ok']
                ? null
                : 'Cannot enable: required module(s) are not enabled: "' . implode('", "', $deps['missing']) . '".';
        }

        $dependents = self::checkDependents($slug, false);

        return $dependents === []
            ? null
            : 'Cannot disable: "' . implode('", "', $dependents) . '" depends on this module. Disable it first.';
    }

    /**
     * The settings a module declares in module.json "install_settings", by key
     * (manifests spell that field either "name" or "key").
     *
     * @return list<string>
     */
    public static function installSettingKeys(string $slug): array
    {
        $info = self::findBySlug($slug);
        $keys = array_map(
            static fn ($field) => is_array($field) ? ($field['name'] ?? $field['key'] ?? null) : null,
            (array) ($info[0]['install_settings'] ?? [])
        );

        return array_values(array_filter($keys, static fn ($key) => is_string($key) && preg_match('/^[a-z0-9_]+$/', $key) === 1));
    }

    /**
     * Return the names of installed modules whose requires.modules list includes $slug.
     * Used to block uninstalling or disabling a module that others depend on.
     */
    private static function checkDependents(string $slug, bool $includeDisabled): array
    {
        $query = (new \Core\Model('modules'))
            ->select('name, directory')
            ->whereQuery('is_core = FALSE');
        if (!$includeDisabled) {
            $query->where('status', 'enabled');
        }
        $rows = $query->get() ?: [];

        $dependents = [];
        foreach ($rows as $row) {
            $dirName = $row['directory'] ?? null;
            if (!$dirName || !self::validDirName($dirName)) {
                continue;
            }

            $file = self::MODULES_DIR . $dirName . DS . 'module.json';
            if (!file_exists($file)) {
                continue;
            }

            $manifest = json_decode((string) file_get_contents($file), true);
            if (!is_array($manifest)) {
                continue;
            }

            if (in_array($slug, $manifest['requires']['modules'] ?? [], true)) {
                $dependents[] = $row['name'];
            }
        }

        return $dependents;
    }

    // -- Private helpers --------------------------------------------------------

    /** Slug: lowercase, starts with a letter, letters/digits/hyphens/underscores */
    private static function validSlug(string $slug): bool
    {
        return (bool) preg_match('/^[a-z][a-z0-9\-_]*$/', $slug);
    }

    /** Directory name: starts with a letter, alphanumeric + underscore only (no path traversal) */
    private static function validDirName(string $name): bool
    {
        return (bool) preg_match('/^[A-Za-z][A-Za-z0-9_]*$/', $name);
    }

    /**
     * Scan App/Modules/ for the first directory whose module.json slug matches.
     * Returns [manifest, absoluteDirPath, dirName] or null.
     */
    private static function findBySlug(string $slug): ?array
    {
        if (!is_dir(self::MODULES_DIR)) {
            return null;
        }

        foreach (glob(self::MODULES_DIR . '*', GLOB_ONLYDIR) as $modDir) {
            $file = $modDir . DS . 'module.json';
            if (!file_exists($file)) {
                continue;
            }

            $manifest = json_decode(file_get_contents($file), true);
            if (!is_array($manifest)) {
                continue;
            }

            if (($manifest['slug'] ?? '') === $slug) {
                return [$manifest, $modDir, basename($modDir)];
            }
        }

        return null;
    }

    /**
     * Remove an extracted module directory left behind after a failed install.
     * Only accepts absolute paths that start with MODULES_DIR to prevent mishaps.
     */
    public static function removeExtractedDir(string $absPath): void
    {
        $real = realpath($absPath);
        $base = realpath(self::MODULES_DIR);
        if ($real && $base && str_starts_with($real . DS, $base . DS)) {
            self::removeDir($real . DS);
        }
    }

    /**
     * Re-deploy views and assets for an already-installed module.
     * Use this when source views or assets change without a full reinstall.
     */
    public static function redeployViews(string $slug): bool
    {
        if (!self::validSlug($slug)) {
            return false;
        }

        $row = (new \Core\Model('modules'))
            ->select('directory')
            ->where('slug', $slug)
            ->where('status', 'enabled')
            ->get(1);

        if (!$row || empty($row['directory'])) {
            return false;
        }

        $modDir = self::MODULES_DIR . $row['directory'];
        self::deployViews($modDir, $slug);
        self::deployAssets($modDir, $slug);
        return true;
    }

    /**
     * Re-deploy only assets for an already-installed module.
     * Mirrors redeployViews() for the Public/assets/modules/{slug}/ tree.
     */
    public static function redeployAssets(string $slug): bool
    {
        if (!self::validSlug($slug)) {
            return false;
        }

        $row = (new \Core\Model('modules'))
            ->select('directory')
            ->where('slug', $slug)
            ->where('status', 'enabled')
            ->get(1);

        if (!$row || empty($row['directory'])) {
            return false;
        }

        $modDir = self::MODULES_DIR . $row['directory'];
        self::deployAssets($modDir, $slug);
        return true;
    }

    /**
     * Copy App/Modules/{Dir}/Views/ → App/Views/modules/{slug}/
     * Only called for trusted developer-authored module packages.
     */
    private static function deployViews(string $modDir, string $slug): void
    {
        if (!preg_match('/^[a-z0-9_\-]+$/i', $slug)) {
            throw new \RuntimeException("Invalid module slug '{$slug}' - must be alphanumeric/hyphens/underscores only.");
        }

        $src = $modDir . DS . 'Views' . DS;
        if (!is_dir($src)) {
            return;
        }

        self::copyDir($src, self::VIEWS_OUT . $slug . DS);
    }

    /** Remove App/Views/modules/{slug}/ when a module is uninstalled */
    private static function removeViews(string $slug): void
    {
        $dest = self::VIEWS_OUT . $slug . DS;
        if (is_dir($dest)) {
            self::removeDir($dest);
        }
    }

    /**
     * Copy App/Modules/{Dir}/Assets/ → Public/assets/modules/{slug}/
     * Makes module CSS/JS web-accessible without touching the global admin bundles.
     */
    private static function deployAssets(string $modDir, string $slug): void
    {
        if (!preg_match('/^[a-z0-9_\-]+$/i', $slug)) {
            throw new \RuntimeException("Invalid module slug '{$slug}' - must be alphanumeric/hyphens/underscores only.");
        }

        $src = $modDir . DS . 'Assets' . DS;
        if (!is_dir($src)) {
            return;
        }

        self::copyDir($src, self::ASSETS_OUT . $slug . DS, minifyCss: true);
    }

    /** Remove Public/assets/modules/{slug}/ when a module is uninstalled */
    private static function removeAssets(string $slug): void
    {
        $dest = self::ASSETS_OUT . $slug . DS;
        if (is_dir($dest)) {
            self::removeDir($dest);
        }
    }

    /**
     * $minifyCss: only ever passed true from deployAssets() - deployViews()
     * copies PHP templates, which must reach Public/ byte-for-byte untouched.
     * CSS only (not JS) - Core\Utilities\Text\JS::minify()'s whitespace
     * collapsing isn't string-literal-safe (its own processStrings()/
     * processRegexes() guards exist but are never actually called), so it
     * risks corrupting a JS file's string contents; Text\CSS::minifyCSS() has
     * no such gap. Falls back to a raw copy if minification throws for any
     * reason, so a bad file degrades to "unminified" rather than "missing".
     */
    private static function copyDir(string $src, string $dest, bool $minifyCss = false): void
    {
        if (!is_dir($dest)) {
            mkdir($dest, 0755, true);
        }

        // Resolve destination base for path traversal check (after directory exists)
        $destReal = realpath($dest);
        if ($destReal === false) {
            $destReal = $dest;
        }

        foreach (scandir($src) as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            // Skip entries that contain path traversal sequences
            if (str_contains($item, '..') || str_contains($item, '/') || str_contains($item, '\\')) {
                continue;
            }

            $s = $src  . $item;
            $d = $dest . $item;

            // Verify resolved destination stays within expected base
            if (is_dir($s)) {
                self::copyDir($s . DS, $d . DS, $minifyCss);
            } else {
                // Guard: resolved destination file must start with dest directory
                $dReal = realpath(dirname($d));
                if ($dReal !== false && !str_starts_with($dReal . DS, $destReal . DS)) {
                    continue; // Silently skip suspected traversal
                }

                if ($minifyCss && strtolower(pathinfo($item, PATHINFO_EXTENSION)) === 'css') {
                    try {
                        $minified = (new \Core\Utilities\Text\CSS())->minifyCSS((string) file_get_contents($s));
                        file_put_contents($d, $minified);
                        continue;
                    } catch (\Throwable) {
                        // Fall through to a raw copy below
                    }
                }

                copy($s, $d);
            }
        }
    }

    private static function removeDir(string $dir): void
    {
        foreach (scandir($dir) as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . $item;
            if (is_dir($path)) {
                self::removeDir($path . DS);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }
}
