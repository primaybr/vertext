# Upgrading

Vertext has no self-update mechanism (see [Known Limitations](known-limitations.md)) - upgrades
are git-pull-based, and always require running pending migrations.

## Before you upgrade

- **Back up first.** Run `php vertext backup` (see [Backup & Restore](backup-restore.md)) before
  touching anything. There is no automated rollback if an upgrade goes wrong.
- Check `CHANGELOG.md` for the versions between your current install and the one you're upgrading
  to, for anything version-specific called out below.

## Standard upgrade steps

1. Fetch the new version:
   ```
   git fetch
   git checkout <tag-or-branch>
   ```
   (or `git pull` if you're tracking a branch directly).
2. Install/update dependencies:
   ```
   composer install --no-dev --optimize-autoloader
   ```
3. Run any pending database migrations:
   ```
   php vertext migrate up
   ```
   This is safe to run even if there's nothing pending - `migrate up` only applies migrations not
   already recorded as applied.
4. Clear the cache directory (compiled templates/queries are versioned, but a stale entry lingering
   past an upgrade is not worth debugging):
   ```
   rm -rf Cache/*
   ```
5. If your server uses PHP opcache, restart PHP-FPM (or your web server's PHP process) so it picks
   up the new code.

## Version-specific notes

### Upgrading to 0.2.0

- There is no migration to run for this version. If you come from a version before 0.1.9, run them as usual.
- With the ERP installed, open Admin > Modules right after updating the files and apply the pending updates. Until then,
  products cannot be edited and stock cannot be posted.
- The update of ERP Inventory also installs the new [Catalog](catalog.md) module. It takes over your products, categories
  and units with everything in them. The ready-made ERP roles receive its permissions.
- Without the ERP nothing is installed on its own. For the shop, install the Online Shop package under Admin > Module
  Manager; see [Online Shop](shop/overview.md). PHP needs the extension `bcmath`.
- A role you made yourself keeps seeing products. To edit them it now needs `catalog.manage`, which the update gives to
  roles that had `erp.inventory.products`. Units need it too, instead of `erp.settings`.
- The Media update creates a medium size of every existing image in the background, 20 at a time. Without
  [cron](going-to-production.md#4-cron) this happens in small portions while someone uses the admin.
- If you wrote a theme, print the two slots for modules, use `$lang` for `<html lang>`, and remove your own hreflang links:
  `seo-meta.php` prints them now. See [Theme System](theme-system.md#slots-for-modules).
- If you wrote a module with public content, replace `PageCache::flushPages()` by `Publication::changed($table, $ids)`. The
  interface `App\Modules\Sitemap\SitemapProvider` is gone, see [Sitemap Module](sitemap-module.md#adding-addresses-from-a-module).

### Upgrading to 0.1.9

- Run `php vertext migrate up`. Webhooks are not sent until the `jobs` table it creates exists.
- Apply the pending updates in Admin > Modules.
- Add the cron line from [Going to Production](going-to-production.md#4-cron).
- Set the Site URL under Admin > Settings if it is empty.
- Publish permissions are now enforced. The migration grants them to every role that can create or edit
  the same content, so nobody loses access. Review your roles if some should only write drafts.
- Members are signed out once, because sessions are now tied to the password.
- Webhook endpoints subscribed to post, page or media events start receiving them. Earlier versions
  offered these events but never sent them.
- If your own module calls `WebhookDispatcher::dispatch()`, it keeps working and is now retried, but
  its events are only offered for subscription once declared under `"events"` in its `module.json`.
- The ERP is not installed by the update. To use it, install the ERP Suite under Admin > Module Manager and read
  [ERP Suite](erp/overview.md) first. PHP needs the extension `bcmath`.

### Upgrading to 0.1.8a

- Run `php vertext migrate up`. It adds missing columns and the `audit.view` permission, which is
  granted to administrators only. Grant it to other roles that should keep seeing the audit log.
- **Clear old PHP error logs.** Earlier versions wrote every saved value to PHP's `error_log`,
  including password hashes and the mail password. Delete those log files and their copies, and
  change the mail password if anyone else could read them.
- If a proxy or CDN reaches your server from public addresses, set `TRUSTED_PROXIES`
  (see [Security](security.md#ip-address-detection)).
- Check Admin > Users for accounts without a role. In 0.1.8, creating or editing a user could
  fail after removing the roles.

### Upgrading to 0.1.0-beta

- If you installed an earlier 0.0.x release, your `Storage/app.php` predates the `env` config key
  entirely. After upgrading, open `Storage/app.php` and add `'env' => 'production'` (assuming this
  is a real, public-facing install) if it's not already there - see
  [Going to Production](going-to-production.md) for what this controls. New installs get this set
  automatically by the setup wizard; existing installs need it added by hand, since Vertext won't
  silently rewrite a config file you may have hand-edited.
- Security headers (CSP, X-Frame-Options, etc.) now apply to the public front-end and REST API, not
  just the admin panel - see [Security: Security Headers](security.md#security-headers). No action
  needed, but if you've built a custom theme with inline `<script>`/`<style>` blocks, the front-end's
  stricter CSP (no `unsafe-inline`) may block them; move inline styles/scripts to your theme's CSS/JS
  files.

Future releases will add their own subsection here.

## Rolling back

There's no automated rollback. If an upgrade breaks something, restore from the backup you took in
step 0 (`php vertext restore <archive>`) and investigate before retrying. This is a real limitation
for this release - see [Known Limitations](known-limitations.md).
