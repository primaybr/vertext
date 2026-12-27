# Module System

Vertext's module system lets you ship self-contained features (blog, media, e-commerce, etc.) as installable units. Each module owns its database tables, routes, permissions, views, and admin UI.

## Module Structure

Every module lives in `App/Modules/{ModuleName}/`:

```text
App/Modules/Blog/
├── Module.php          # ModuleInterface implementation
├── module.json         # Manifest (name, nav, permissions)
├── Controllers/
│   ├── Admin/
│   │   ├── PostsController.php
│   │   └── ...
│   └── Front/
│       └── BlogController.php
└── Views/
    ├── admin/
    │   └── posts/
    │       ├── index.php
    │       └── _form.php
    └── front/
        ├── index.php
        └── post.php
```

## ModuleInterface Contract

Every module must implement `App\CMS\ModuleInterface`:

```php
interface ModuleInterface {
    public function install(Connection $db): void;
    public function uninstall(Connection $db): void;
    public function registerRoutes(Router $router): void;
}
```

### install(Connection $db)

Called when admin installs the module. Create tables, seed permissions. **Always wrap in a transaction** - the manager handles this automatically.

```php
public function install(Connection $db): void
{
    $db->query("CREATE TABLE IF NOT EXISTS my_items (
        id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
        title VARCHAR(255) NOT NULL,
        created_at TIMESTAMP DEFAULT NOW()
    )");
    $db->execute();

    // Seed module permissions
    foreach (['items.view' => 'View Items', 'items.create' => 'Create Items'] as $slug => $name) {
        $db->query("INSERT INTO permissions (name, slug, module) VALUES (:name, :slug, 'my-module') ON CONFLICT (slug) DO NOTHING");
        $db->arrayBind([':name' => $name, ':slug' => $slug]);
        $db->execute();
    }
}
```

### uninstall(Connection $db)

Called when admin uninstalls the module. Drop tables and remove permissions. Should be the reverse of `install()`.

```php
public function uninstall(Connection $db): void
{
    $db->query('DROP TABLE IF EXISTS my_items');
    $db->execute();
    $db->query("DELETE FROM permissions WHERE module = 'my-module'");
    $db->execute();
}
```

### registerRoutes(Router $router)

Called on every request (when the module is enabled). Register all admin and public routes the module needs.

```php
public function registerRoutes(Router $router): void
{
    // Admin routes
    $adm = 'App\Modules\MyModule\Controllers\Admin\ItemsController';
    $router->get( '/admin/my-module',      $adm, 'index');
    $router->get( '/admin/my-module/form', $adm, 'createForm');
    $router->post('/admin/my-module/store',$adm, 'store');

    // Public routes
    $pub = 'App\Modules\MyModule\Controllers\Front\ItemsController';
    $router->get('/items',               $pub, 'index');
    $router->get('/items/([a-z0-9\-]+)', $pub, 'show');
}
```

### upgrade(Connection $db, string $fromVersion) - optional (0.1.1)

Not part of `ModuleInterface` - this is a duck-typed convention, checked with `method_exists()`, so existing modules need no changes. Add it only if a version bump needs to actually migrate something (new column, backfill, new table); if you don't define it, Module Manager still detects and offers the version bump, it just has nothing to run beyond updating the recorded version.

Module Manager compares the installed DB version against `module.json`'s `version` on every **Admin → Modules** load. When the manifest is newer, an "Update available" badge and button appear next to that module; clicking it runs `upgrade()` (if present) inside a transaction, then updates the stored version - same idempotency contract as `uninstall()`: safe to re-run if a previous attempt failed partway.

When the new manifest requires modules that are not installed yet, the update installs them first (0.2.0).

```php
public function upgrade(Connection $db, string $fromVersion): void
{
    // Only need to handle what actually changed since $fromVersion - keep this
    // idempotent (IF NOT EXISTS / ON CONFLICT) since retries call it again from scratch.
    $db->query('ALTER TABLE my_items ADD COLUMN IF NOT EXISTS archived BOOLEAN DEFAULT FALSE');
    $db->execute();
}
```

### canUninstall(Connection $db) - optional (0.1.9)

Also duck-typed. Return a message to refuse the uninstall, for example while the module holds records
that must be kept, or `null` to allow it.

```php
public function canUninstall(Connection $db): ?string
{
    return $this->hasPostedInvoices($db) ? 'Posted invoices exist and must be kept.' : null;
}
```

## module.json Manifest

```json
{
    "name": "My Module",
    "slug": "my-module",
    "version": "1.0.0",
    "description": "Does something useful.",
    "author": "Your Name",
    "category": "Content",
    "requires": { "vertext": ">=0.0.1" },
    "permissions": {
        "items.view": { "label": "View Items", "description": "See the list of items" },
        "items.settings": { "label": "Item Settings", "description": "Change the settings" }
    },
    "nav": {
        "label": "My Module",
        "icon": "pi-grid",
        "path": "/admin/my-module",
        "active": "my-module",
        "permission": "items.view",
        "subnav": [
            { "label": "Items",    "path": "/admin/my-module",          "active": "my-module/items",    "permission": "items.view" },
            { "label": "Settings", "path": "/admin/my-module/settings", "active": "my-module/settings", "permission": "items.settings" }
        ]
    }
}
```

| Field | Description |
| --- | --- |
| `slug` | Unique identifier used in routes, DB, and filesystem. Lowercase, hyphenated. |
| `category` | Groups the module in the Module Manager UI (e.g. Content, Media, Communication, Analytics, Navigation). Defaults to "Other" if omitted. |
| `permissions` | What `install()` adds to the Roles page, as `"items.view": { "label": "View Items", "description": "..." }`. Shown in the Module Manager before installation. Declaring it does not create the permission; `install()` does. |
| `roles` | Ready-made roles, as `"slug": { "label", "description", "permissions": [...] }`, where `*` ends a prefix. `Roles::grant()` creates them during installation. |
| `catalog` | Handlers that add fields to the product form and take part in saving, see [Catalog](catalog.md#for-module-authors). |
| `currency` | Handler that returns the currency of the site in place of the one under Admin > Settings. Only ERP Core uses it. |
| `setup` | Admin path of a page where a new module asks for its first settings, such as `/admin/shop`. The Module Manager leads there after the installation, and after that of a package with a button for each module that has one. |
| `nav.icon` | CSS class from the `pi-*` icon system. Always check existing icons in `styles.css` before choosing; add missing ones to grow the icon library. |
| `nav.active` | String matched against the current URL to highlight the nav item |
| `nav.section` | Sidebar heading the item appears under. Defaults to "Modules". |
| `nav.permission` | If the user lacks this permission, the nav item is hidden |
| `nav.subnav` | Array of sub-navigation items with the same structure. With `"module": "slug"`, an item shows only while that module is enabled |

## Public Navigation Auto-Registration

Modules that expose public front-end routes can declare them via `nav_routes` in `module.json`. Two things happen automatically:

1. **On install** - the module's `install()` method reads the primary navigation menu and inserts a nav item for each declared route (if one with that URL does not already exist).
2. **Navigation builder** - the builder page lists all `nav_routes` from enabled modules as "Module Route" type items, so editors can add them to any menu without typing the path manually.

```json
{
    "name": "My Module",
    "slug": "my-module",
    "nav_routes": [
        { "label": "My Module", "path": "/my-module" }
    ]
}
```

The `nav_routes` array supports multiple entries (for modules with more than one public page). Each entry needs `path` (required) and `label` (used as the default menu label), and may optionally set `priority` (int, default `1000` if omitted). Nav items inserted this way have `type = 'module'` in the `nav_items` table.

**`priority` only matters for `NavHelper::buildFromModuleRoutes()`'s fallback** (i.e. sites with no Navigation module installed, so there's no `nav_items` DB table to order by `sort_order` yet) - without it, item order there is purely `modules.slug ASC`, an alphabetical accident rather than intent. Lower numbers sort first; a module that omits `priority` sorts after every module that sets one. There's no fixed scale - pick a number that reads sensibly next to whatever else already declares `nav_routes` in your install. Once the Navigation module is installed, `priority` stops mattering for that site - `sort_order` (admin-reorderable) takes over entirely.

**If your module's path is user-configurable at runtime** (like Blog's base path setting), the static `path` in `module.json` is only a *default* - it is not re-read automatically. Both auto-registration paths (`NavHelper::buildFromModuleRoutes()`'s fallback and `NavigationController::syncModules()`/`builder()`) must resolve the live path instead of trusting the manifest; see `resolveModuleRoutePath()` in `NavigationController` and the `blog` special-case in `NavHelper` for the pattern to follow. Your module's settings-save handler is also responsible for calling something equivalent to `Blog\Module::syncNavItem()` to keep the existing nav item's URL (and visibility) in sync when the path changes.

**Install snippet** - add this at the end of `Module::install()`:

```php
try {
    $pm = \Core\Model::on($db, 'nav_menus')->select('id')->where('slug', 'primary')->get(1);
    if ($pm) {
        $exists = \Core\Model::on($db, 'nav_items')
            ->where('menu_id', $pm['id'])->where('url', '/my-module')->get(1);
        if (!$exists) {
            $order = (int) (\Core\Model::on($db, 'nav_items')
                ->where('menu_id', $pm['id'])->whereRaw('parent_id IS NULL', [])->totalRows() ?: 0);
            \Core\Model::on($db, 'nav_items')->save([
                'menu_id'     => $pm['id'],
                'type'        => 'module',
                'label'       => 'My Module',
                'url'         => '/my-module',
                'sort_order'  => $order,
                'open_in_new' => false,
            ]);
        }
    }
} catch (\Exception) {}
```

The entire block is wrapped in `try/catch` so it is safe when the Navigation module is not installed.

## Module Dependencies

Modules can declare dependencies on other modules via `requires.modules` in `module.json`. The install/uninstall lifecycle enforces these automatically.

```json
{
    "name": "My Newsletter",
    "slug": "newsletter",
    "requires": {
        "vertext": ">=0.0.5",
        "modules": ["media"]
    }
}
```

### Install-time enforcement

`ModuleManager::checkModuleDeps()` runs before `Module::install()`. If a required module is not installed **and enabled**, installation is blocked with a clear error:

> "Cannot install: required module(s) are not installed: \"media\""

The Module Manager UI shows a disabled Install button with a tooltip listing missing dependencies.

### Uninstall-time protection

`ModuleManager::checkDependents()` runs before `Module::uninstall()`. If any installed module declares a dependency on the module being removed, uninstallation is blocked:

> "Cannot uninstall: \"newsletter\" depends on this module. Uninstall it first."

### Dependency status in the UI

`ModuleManager::getDependencyInfo(array $slugs): array` returns per-slug install+enabled status. The Module Manager passes this to the card view to render green/red dependency badges on module cards.

### No circular dependency detection

The system does not check for circular dependencies (A → B → A). Module authors are responsible for avoiding cycles.

### Version and extension requirements (0.1.9)

`requires.vertext` is checked when a module is installed, updated or enabled. It takes a version with
an optional operator, or several separated by commas: `">=0.2.0"`, `">=0.2.0, <0.4.0"`. List PHP
extensions the module cannot work without in `requires.extensions`:

```json
"requires": { "vertext": ">=0.2.0", "extensions": ["bcmath"] }
```

## Events, Jobs and Scheduled Tasks

Since 0.1.9 modules can work together without naming each other in code. All of it is declared in
`module.json`. Handlers are written as `Class::method`, relative to the module's own namespace
(`App\Modules\MyModule`), and must be public static methods.

```json
"events":     { "item.sold": "Item Sold" },
"listeners":  { "form.submitted": "Leads::fromForm" },
"jobs":       { "import": "Importer::run" },
"schedule":   [ { "name": "low-stock", "handler": "Stock::warn", "every_minutes": 60 } ],
"api_scopes": { "items.write": "Create and change items" }
```

**Events.** `Hooks::dispatch('item.sold', $payload)` calls every listener with `(array $payload, string
$event)`. The listener key `"*"` receives all events. Dispatch after the change is committed: inside `Tx::run()`,
`Tx::afterCommit($callback)` waits for that, and `Tx::collect($name, $item, $callback)` does it once for all items
collected under a name, so that an import of a thousand records is one event. A
listener that throws is written to the PHP error log and does not affect the caller. Listeners run
inside the request, so queue a job for anything slow.

**Jobs.** `Jobs::push('my-module.import', ['file' => $path])` queues work for later; the type is the
module slug, a dot, and the name from `"jobs"`. The handler receives the payload. If it throws, the
job is tried again, up to five times by default. Write handlers so that running twice does no harm.
Optional arguments: `delay` in seconds, `maxAttempts`, `uniqueKey` to skip work that is already
queued, and `on` to queue within an open transaction. Keep a job under 15 minutes: after that it is
considered lost and started again.

**Scheduled tasks** run at the given interval, never twice at the same time.

**API scopes** appear in the API key form. An API controller asks for one with
`$this->requireScope('items.write')`. To let only people with a permission give out a scope, write
`"items.write": { "label": "Create and change items", "permission": "items.edit" }`.

Both jobs and tasks need [cron](going-to-production.md#4-cron) to run on time. Jobs of a disabled
module wait until it is enabled; uninstalling it removes them.

## Trash

List the tables whose rows your module soft-deletes, and they appear under Admin > Trash:

```json
"trash": [ {
  "table": "my_items", "label": "Items", "title": "title", "permission": "items.delete",
  "slug": true, "restored": "Items::restored"
} ]
```

`table`, `label`, `title` (the column shown to the user) and `permission` are required. The table needs
`deleted_at` and `deleted_by`. Optional keys:

| Key | Meaning |
|-----|---------|
| `slug` | The slug is unique among live rows; a restored row gets a new one if its own was taken |
| `scope` | Columns within which the slug is unique, such as `["lang"]` |
| `unique` | Columns no other live row may share, such as `["email"]`; a conflict refuses the restore |
| `children` | `{"table": "foreign_key"}`: rows trashed together with their parent, restored with it |
| `related` | `{"table": "column"}`: rows without a foreign key, deleted for good with the parent |
| `restored` | Handler that receives the row after it was restored |

## Search, Sitemap and Media Usage

Since 0.2.0 a module tells the rest of the system about its content in `module.json`:

```json
"search":      [ { "type": "item", "table": "my_items", "label": "Items", "items": "SearchSource::items" } ],
"sitemap":     { "label": "Items", "handler": "SitemapProvider::urls" },
"media_usage": [ { "label": "Item", "table": "my_items", "title": "title", "id": "image_id", "text": ["body"] } ]
```

**Call `Publication::changed('my_items', [$id])`** whenever such content is created, changed or trashed. It clears the
cached pages and sends the event `content.changed`, which keeps the search index up to date. Leave out the ids when
everything changed, such as all addresses. `App\CMS\Trash` and `Publication::releaseDue()` call it themselves.

**Search.** `items` receives `(Connection $db, array $ids)` and returns the entries with these ids, or all for an empty
list, as `id`, `title`, `body` (HTML is fine) and `url` without the base URL. Include scheduled content: whether an entry
is public is checked at the time of the search, with `Publication::live()`. If your table has no `status`,
`published_at`, `expire_at` and `deleted_at`, name a handler under `visible` that receives the alias of the table and
returns `[condition, binds]`. `type` has at most 20 letters.

**Sitemap.** See [Sitemap Module](sitemap-module.md#adding-addresses-from-a-module).

**Media usage** lets the media library warn before a file is deleted that your content still shows. `label`, `table`
and `title` (a column) are required, and at least one of these:

| Key | Meaning |
|-----|---------|
| `id` | Column with the id of a media file |
| `ids` | Columns with a JSON list of ids, such as `["images"]` |
| `text` | Columns that can contain the address of a file, such as HTML |
| `items` | Rows below the content: `{"table": "my_photos", "parent": "item_id", "id": "media_file_id"}`, with a `deleted_at` |

## Pages in the Customizer

With `customizer` a module gets an editor of its own for pages made of sections, inside the Theme Customizer:

```json
"customizer": { "label": "Items", "permission": "items.customize", "schema": "Customizer::schema", "preview": "Customizer::preview" }
```

`schema()` returns the types of sections and the templates, which are the pages people can design. The fields of a type
decide what its form looks like, what may be saved, and what the view gets as `$block`:

```php
return [
    'types' => [
        'banner' => [
            'label' => 'Banner', 'icon' => 'pi-flag', 'view' => 'modules/my-module/front/sections/banner',
            'fields' => ['headline' => Fields::text('Headline'), 'image' => Fields::image('Picture')],
        ],
        'list' => ['label' => 'Items', 'icon' => 'pi-list', 'view' => 'modules/my-module/front/sections/list', 'fields' => [], 'once' => true],
    ],
    'templates' => [
        'home' => ['label' => 'Items', 'sections' => ['banner', 'list', '*'], 'required' => ['list'], 'default' => [['type' => 'list']]],
    ],
];
```

`'*'` adds the sections of the landing page. All keys are described in `App\Modules\ThemeCustomizer\Contexts`, the fields
in `App\Theme\Fields`. A closure cannot be part of the schema.

On your page, read the sections with `Templates::sections('my-module', 'home')` and print them with `Sections::html()`.
The result is null until somebody has saved the page, so fall back to your default. Do the same while the Theme Customizer
is disabled. `preview($template, $page, $baseUrl)` renders that page for the editor; `Templates::sections()` returns the
draft then. Call `Templates::forget($db, 'my-module')` in `uninstall()`. The Shop module is a complete example.

**Layout.** With `layout` a module adds an announcement bar or header actions to every theme, see
[Theme System](theme-system.md#slots-for-modules).

---

## Module Lifecycle

### Discovery

`ModuleManager::discover()` scans `App/Modules/*/module.json`. Found modules are listed in the Module Manager but are **not** installed yet.

### Installation

When admin clicks **Install**:

1. `Module.php` is loaded and `install($db)` is called inside a DB transaction.
2. A record is inserted into the `modules` table.
3. Views are deployed from `App/Modules/MyModule/Views/` to `App/Views/modules/my-module/`.
4. Route cache is cleared.

### Route Loading

On every request (after install), `ModuleManager::loadRoutes($router)`:

1. Queries `modules` table for enabled modules.
2. Instantiates each module's `Module.php`.
3. Calls `registerRoutes($router)`.

This is cached per-request via `ModuleLoader`.

### Enable / Disable

Toggles `status` in the `modules` table. Disabled modules have their routes and nav items hidden. No data is lost.

### View Deployment

Module views are copied to `App/Views/modules/{slug}/` during install. This is what templates render. To update views after editing source files, use **Sync Views** in the Module Manager. **Never edit `App/Views/modules/` directly** - those files are owned by the install lifecycle.

### Uninstallation

When admin clicks **Uninstall**:

1. `Module::uninstall($db)` is called (drop tables, remove permissions).
2. Module record is deleted from the `modules` table.
3. Deployed views in `App/Views/modules/{slug}/` are deleted.
4. Route cache is cleared.

## ModuleLoader Helper

`App\CMS\ModuleLoader` provides static access to runtime module state:

```php
use App\CMS\ModuleLoader;

// Check if a module is currently enabled
if (ModuleLoader::isEnabled('blog')) { ... }

// Get all enabled module slugs
$enabled = ModuleLoader::getEnabled(); // ['blog', 'media']

// Get nav items for the sidebar
$navItems = ModuleLoader::navItems();

// Refresh the per-request cache (call after toggle/install)
ModuleLoader::refresh();
```

## Using Module-Specific Views

From a module controller:

```php
// With base admin layout
return $this->adminRender('modules/my-module/admin/items/index', $data, 'Items', 'my-module');

// Partial (no layout - for AJAX modal responses)
return $this->renderPartial('modules/my-module/admin/items/_form', $data);
```

---

## Bundle Packages

Bundles let you install a curated set of modules in one click from the Module Manager's **Packages** tab.

### Bundle Directory

```text
App/Bundles/
    content-portal/
        bundle.json
    media-showcase/
        bundle.json
    business-site/
        bundle.json
    full-stack/
        bundle.json
```

### bundle.json Schema

```json
{
  "name":        "Content Portal",
  "slug":        "content-portal",
  "version":     "1.0.0",
  "description": "Full content publishing: blog, search, analytics, contact, navigation.",
  "icon":        "pi-globe",
  "category":    "Publishing",
  "modules": [
    { "slug": "blog",       "required": true  },
    { "slug": "search",     "required": true  },
    { "slug": "navigation", "required": true  },
    { "slug": "analytics",  "required": false },
    { "slug": "contact",    "required": false },
    { "slug": "sitemap",    "required": false }
  ]
}
```

`required: true` - module is pre-checked and locked in the install modal.
`required: false` - module is pre-checked but can be unchecked before installing.

### Install API

**`ModuleManager::getBundles(): array`**

Scans `App/Bundles/*/bundle.json`. Annotates each module entry with `installed` (bool) and `enabled` (bool). Computes `installed_count`, `total_count`, and `status` (`installed` / `partial` / `none`) per bundle.

**`ModuleManager::installBatch(array $slugs): array`**

1. Resolves install order using Kahn's topological sort over `requires.modules` from each manifest.
2. Installs each module in order; already-installed modules are skipped.
3. Returns a per-slug map: `['slug' => ['success' => bool, 'name' => str, 'message' => str, 'skipped' => bool]]`.

### Built-in Bundles

| Bundle | Slug | Modules |
| ------ | ---- | ------- |
| Content Portal | `content-portal` | Blog, Search, Navigation (req); Analytics, Contact, Sitemap (opt) |
| Media Showcase | `media-showcase` | Media, Gallery, Videos, Navigation (req); Analytics (opt) |
| Business Site | `business-site` | Pages, Contact, Navigation (req); Analytics, Sitemap (opt) |
| Full Stack | `full-stack` | All website modules except the shop (all req) |
| ERP Suite | `erp-suite` | Catalog and all ERP modules (req), HR and Payroll (opt) |
| Online Shop | `online-shop` | Catalog, Shop, Media, Navigation, Theme Customizer (req); Contact, Search, Sitemap, Analytics, Newsletter, Webhooks (opt) |

### Creating a Custom Bundle

1. Create `App/Bundles/my-bundle/bundle.json` following the schema above.
2. The bundle appears automatically in the Packages tab on next page load (no cache clear needed - bundles are scanned at runtime).
3. There is no CLI or API required to register a bundle.

---

## Module author notes added in 0.0.8

- **Database writes must go through `Core\Model`** (`save()` / `update()` / `delete()`), never
  raw `$connection->query()` + `execute()` for INSERT/UPDATE/DELETE. The PDO layer runs without
  autocommit and only `Model` wraps writes in a transaction commit - raw DML executes but is
  silently rolled back at the end of the request. Raw statements are fine for DDL
  (`CREATE TABLE IF NOT EXISTS`, `ALTER TABLE`).
- **Shortcodes** - `App\CMS\Shortcodes::render($html, $baseUrl)` resolves `[form slug="..."]`
  and `[newsletter_signup]` inside trusted content bodies. Front controllers that render
  admin-authored HTML can call it before passing the body to the view.
- **Changed public content** - call `Publication::changed($table, $ids)` after saving, deleting or restoring it. That
  empties the page cache and brings the search index up to date.
- **Webhooks** - declare your events under `"events"` in `module.json`, and they can be chosen for an endpoint. See
  [Events, Jobs and Scheduled Tasks](#events-jobs-and-scheduled-tasks).
