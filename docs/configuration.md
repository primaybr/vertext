# Configuration

Vertext uses layered configuration. Base settings live in `Config/`, and runtime overrides (written by the setup wizard) live in `Storage/`.

## Config Files

### Config/Config.php - Application Settings

The main config file. **Do not commit** user-specific overrides here; use `Storage/app.php` instead.

```php
return [
    'env'         => 'development',       // 'development' | 'production'
    'https'       => false,               // true if site uses HTTPS
    'baseUrl'     => 'http://localhost',  // base URL (no trailing slash)
    'siteName'    => 'Vertext',
    'description' => '',
    'assetUrl'    => '/assets',
    'version'     => '0.0.2-alpha',
];
```

| Key | Description |
|-----|-------------|
| `env` | `development` shows stack traces; `production` hides them |
| `https` | Enables HTTPS session cookies and `Secure` flag |
| `baseUrl` | Used by `URI::redirect()` and link generation |
| `version` | CMS version string (shown in admin footer) |

### Storage/app.php - Runtime Site Settings

Written by the setup wizard. Merges over `Config/Config.php`. Do not hand-edit unless necessary.

```php
return [
    'site' => [
        'title'   => 'My Site',
        'baseUrl' => 'https://mysite.test',
    ],
];
```

### Storage/db.php - Database Credentials

Written by the setup wizard. Never commit this file (already in `.gitignore`).

```php
return [
    'driver'   => 'pgsql',
    'host'     => 'localhost',
    'port'     => '5432',
    'database' => 'vertext',
    'username' => 'vertext_user',
    'password' => 'secret',
    'charset'  => 'utf8',
    'prefix'   => '',
];
```

### Config/Routes.php - Route Definitions

Registers all application routes. Core admin routes are here. Module routes are loaded dynamically via `ModuleManager::loadRoutes($router)`. Add custom public routes at the bottom.

```php
// Add a custom route
$router->get('/contact', 'Web\ContactController', 'index');
```

### Config/Database.php - Database Config Loader

Loads `Storage/db.php` when installed, or falls back to defaults. You generally never touch this file.

## Runtime Settings (Database-Stored)

Site-wide settings managed through **Admin → Settings** are stored in the `settings` table and accessed anywhere via:

```php
use App\Models\SettingModel;

$setting = new SettingModel();
$value = $setting->get('site_name');
$setting->set('site_name', 'My New Title');
```

### Default Settings Keys

**General** (`grp = 'general'`):

| Key | Description |
|-----|-------------|
| `site_name` | Site display name |
| `site_url` | Canonical site URL |
| `site_description` | Meta description |
| `admin_email` | Admin contact email |
| `default_language` | Language code (e.g. `en`) |
| `timezone` | PHP timezone string (e.g. `Asia/Jakarta`) |
| `date_format` | Date display format |
| `time_format` | Time display format |
| `maintenance_mode` | `1` or `0` - enables/disables the site for non-admins |
| `active_theme` | Active public theme slug (default: `default`) |

**Mail** (`grp = 'mail'`):

| Key | Description |
| --- | ----------- |
| `mail_driver` | `mail` (PHP mail()) or `smtp` |
| `mail_host` | SMTP server hostname |
| `mail_port` | SMTP port (default: `587`) |
| `mail_username` | SMTP username |
| `mail_password` | SMTP password |
| `mail_encryption` | `tls`, `ssl`, or empty |
| `mail_from_address` | Sender email address |
| `mail_from_name` | Sender display name |

### Adding Custom Settings

1. Register them via a migration in `Migrations/` or your module's `install()` method.
2. Insert a row into the `settings` table with your key/value/type/group.
3. Optionally add a UI field in `App/Views/admin/settings/index.php`.
4. Whitelist the key in `SettingsController::ALLOWED_KEYS` (in `App/Controllers/Admin/SettingsController.php`).

## Trusted Proxy Configuration

If your server sits behind a load balancer or Cloudflare, configure trusted proxy IPs so that `getIpAddress()` reads forwarding headers correctly:

```php
// In Public/index.php (bootstrap) or a middleware
use Core\Http\Client;
Client::setTrustedProxies(['10.0.0.1', '192.168.1.100', '10.0.0.0/8']);
```

Entries can be an exact IP or a CIDR range (IPv4 or IPv6) - useful when the proxy's
address varies within a pod/container network range rather than being one fixed IP.

Without this, `REMOTE_ADDR` is always used (the secure default).

Note this is separate from HTTPS detection: the `Secure` session cookie flag and the
`Strict-Transport-Security` header both key off the `'https'` config flag directly (see
[Going to Production](going-to-production.md)), not off proxy headers. If TLS is terminated by a
proxy in front of this server, set `'https' => true` yourself - trusted-proxy config above only
affects IP address logging/rate limiting, not the HTTPS signal.

## Sessions

Sessions are configured via environment variables (read with `getenv()`, so set them
in your web server/process manager, not `Config/Config.php`):

| Variable | Default | Purpose |
|---|---|---|
| `SESSION_DRIVER` | `files` | `files`, `redis`, or `database`. Production refuses to start on `files` (non-durable) - use `redis` or `database` when running more than one app instance behind a load balancer. |
| `SESSION_LIFETIME_SECONDS` | 1440 (24 min) | Clamped to a sane range internally. |
| `DB_POOL_MAX_CONNECTIONS` | 50 | Overrides the database connection pool's max size (default range is 1-50). |
| `DB_WEB_STATEMENT_TIMEOUT` | not set | Cancels a public web request's query after this long, e.g. `10s` or `2500ms` (a bare number is milliseconds). CLI and `/admin` requests are never limited. |

`SESSION_DRIVER=database` uses a built-in Postgres-backed session store
(`Core\Http\PostgresSessionStore`) - no external session backend needed for a
multi-pod deployment, just the app's existing database connection.
Its `http_sessions` table is created by `php vertext migrate up`, and is left out of backups.

## Cache

The cache directory is `Cache/`. Clear it after any view, CSS, or JS change:

```
Admin → Settings → Clear Cache
```

Or manually delete all files in `Cache/` (leave the directory itself in place).
