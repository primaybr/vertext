# Security

Vertext implements multiple layers of security. This document describes each mechanism and how to use it correctly in your modules and controllers.

## CSRF Protection

All state-changing requests (POST, PUT, DELETE) must include a valid CSRF token. Tokens are cryptographically secure (32 random bytes, hex-encoded), stored in the session, and validated with timing-safe comparison.

### In Forms

Use the `csrf_field()` helper or directly use the CSRF class:

```php
<!-- In any HTML form -->
<form method="POST" action="/admin/my-module/store">
    <?= csrf_field() ?>
    <!-- ... -->
</form>

<!-- Or manually -->
<?= \Core\Security\CSRF::getTokenInput() ?>
```

### In Controllers

Call `$this->validateCsrf()` at the top of every POST handler:

```php
public function store(): void
{
    $this->validateCsrf(); // aborts with 419 if token is invalid
    // ... safe to process
}
```

`BaseController::validateCsrf()` handles this automatically. Tokens expire after 1 hour.

## Role-Based Access Control (RBAC)

### Checking Permissions in Controllers

```php
// Abort with 403 if the authenticated user lacks the permission
$this->requirePermission('posts.create');

// Check without aborting
if (Auth::can('posts.publish')) {
    // show publish button
}

// Check role
if (Auth::hasRole('editor')) { ... }
```

### Checking in Views

```php
<?php if (Auth::can('posts.delete')): ?>
    <button class="btn btn-danger">Delete</button>
<?php endif; ?>
```

### How Permissions Are Loaded

The first `Auth::check()` of a request reads the account's status, roles, and effective permissions (the union of all assigned roles) from the database. `Auth::can()` then answers from that result without further queries. Deactivating a user or changing a role therefore takes effect on that user's next click.

### Who May Grant What

`App\CMS\RoleGuard` applies on top of the permissions above:
- Only an administrator can assign the Administrator role or change an administrator's account.
- Nobody can assign a role, or grant a permission, that exceeds their own permissions.
- The last active administrator cannot be deactivated, deleted, or stripped of the role.

## Authentication

### Login Security

- Passwords are hashed with bcrypt (cost 12) via `password_hash()` / `password_verify()`.
- `LoginRateLimiter` blocks accounts after repeated failures, on the password step and on the two-factor step.
- On successful login, `session_regenerate_id(true)` prevents session fixation.

### Session Security

Sessions are configured with:
- `HttpOnly` cookie - not accessible via JavaScript
- `Secure` cookie - only sent over HTTPS (when `https => true` in config)
- `SameSite=Lax` - blocks cross-site POST/subrequests (the actual CSRF vector); `Strict` was tried first but silently breaks any third-party OAuth redirect back into the app
- Session hijacking detection: stores user-agent and IP; mismatches are logged

### Auth Helper Methods

```php
use App\CMS\Auth;

Auth::check()        // bool - is any user logged in?
Auth::user()         // stdObject|null - current user record
Auth::id()           // int|null - current user ID
Auth::can('slug')    // bool - has permission?
Auth::hasRole('slug')// bool - has role?
Auth::logout()       // destroy session, redirect to login
```

## Input Sanitization

All user input is sanitized by default via `htmlspecialchars()` with `ENT_QUOTES | ENT_HTML5`:

```php
// Sanitized (default - safe for HTML output)
$title = $this->input->post('title');

// Raw - only when you need unescaped content (e.g. Quill rich text)
$body = $this->input->post('body', false);
```

Never output raw user input directly into HTML without using the template system's `{{var}}` escaping.

## SQL Injection Prevention

All database queries use PDO prepared statements with bound parameters. The ORM query builder parameterizes all values.

**Always use the ORM or parameterized queries:**

```php
// Safe - ORM parameterizes automatically
(new \Core\Model('posts'))->where('slug', $slug)->get(1);

// Safe - manual prepared statement
$db->query('SELECT * FROM posts WHERE id = :id');
$db->arrayBind([':id' => $id]);
$post = $db->single();

// NEVER do this
$db->query("SELECT * FROM posts WHERE slug = '{$slug}'"); // DANGER
```

## File Upload Security

When handling file uploads (via the Media module or custom code):

- File MIME type is validated against an allowlist
- File extension is validated separately from MIME type
- Uploaded files are stored with randomized names (`timestamp_randombytes.ext`)
- Upload directory contains an `.htaccess` that blocks PHP execution
- Files are organized by `year/month/` to limit directory size

## Audit Logging

Every state-changing operation should call `$this->audit()`:

```php
$this->audit(
    'post.created',        // action string
    'post',                // resource type
    $newPostId,            // resource ID (or null)
    ['title' => $title]    // extra context (stored as JSONB)
);
```

Audit logs are stored in the `audit_logs` table. Viewing them, in Admin > Audit Log or on the Dashboard, requires `audit.view`.

## Security Headers

`Core\Middleware\SecurityHeadersMiddleware` applies a baseline to every response - admin, public
front-end, and the REST API alike:

```
Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data: blob:; font-src 'self' data:; frame-ancestors 'none'
X-Frame-Options: DENY
X-Content-Type-Options: nosniff
Referrer-Policy: strict-origin-when-cross-origin
```

`Strict-Transport-Security: max-age=31536000; includeSubDomains` is added on top of this when
`'https' => true` in config - the same flag that activates the `Secure` session cookie above.

No surface allows inline scripts or `<style>` blocks. Admin, login, and setup pages get their own
policy without the Google Analytics hosts the public site allows; it adds
`style-src-attr 'unsafe-inline'` because their views still use `style=""` attributes. Put
JavaScript in a file under `Public/assets/js/` or a module's `Assets/`, and pass values from PHP
through `data-*` attributes.

## IP Address Detection

Use `App\CMS\ClientIp::get()` for the visitor's address. Rate limits, sessions, analytics, and the audit log all do. It returns `REMOTE_ADDR` (the direct TCP connection) unless that address is a trusted proxy. In that case it reads `X-Forwarded-For` from the right and returns the first address that is not a trusted proxy, because anything further left can be forged. `CF-Connecting-IP` is not read.

Loopback and private ranges are trusted by default, which covers a reverse proxy on the same host or network. If your proxy or CDN connects from public addresses, list all of its ranges, and any internal proxies, in the environment. The list replaces the default:

```
TRUSTED_PROXIES=10.0.0.0/8,198.51.100.0/24
```

Without it, every visitor behind that CDN shares the CDN's address, so one visitor's failed logins can lock out others.

## Encrypting Values

`App\CMS\Vault` encrypts single values, such as a bank account, with AES-256-GCM:

```php
$sealed = Vault::seal($number, 'employee.bank_account'); // store this in a TEXT column
$number = Vault::open($sealed, 'employee.bank_account'); // null when the key does not fit
```

The key is the environment variable `ENCRYPTION_KEY` (at least 32 characters), or else `Storage/encryption.key`, made on
first use. Losing it means losing the values, so back it up. Encrypted columns cannot be searched. There is no
tool yet to change the key.

## Configuration Secrets

`Storage/db.php`, `Storage/app.php` and `Storage/encryption.key` contain secrets and are gitignored. Never commit them. In production:
- Use strong PostgreSQL passwords
- Set `env => 'production'` in `Config/Config.php`
- Ensure `Logs/` and `Cache/` are not web-accessible
- Remove or disable the `/setup` route after installation (it's automatically blocked once `installed.lock` exists)
