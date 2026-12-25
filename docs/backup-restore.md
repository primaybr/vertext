# Backup & Restore

Vertext ships a CLI backup/restore tool: a single archive containing your database data,
`Public/uploads/`, and your `Storage/` config files.

```
php vertext backup [--include-secrets] [--output=path]
php vertext restore <archive-path> [--force]
```

## What's in a backup archive

A `.zip` file containing:

- `db/{table}.jsonl` - one file per database table, one JSON object per row
- `uploads/` - a full copy of `Public/uploads/`
- `storage/db.php`, `storage/app.php` - copies of your config files
- `storage/encryption.key` - only with `--include-secrets`: the key for encrypted values, such as employees' bank accounts
- `manifest.json` - Vertext version, PHP version, creation time, and whether secrets were included

## Data-only, not a schema clone

This is a **data-only** database backup: it does not attempt to reconstruct table structure (column
types, constraints, indexes). Restoring assumes the target database already has the right schema -
either a fresh install that has run `php vertext migrate up`, or the same Vertext version that made
the backup, with the same modules installed. If the backup holds rows for a table the site does not
have, `restore` stops before changing anything and lists the missing tables and modules.

After restoring a backup from an older version, run `php vertext migrate up` again: the restored
database also carries that version's record of applied migrations and its permissions.

This keeps the backup mechanism entirely PHP/PDO-based - no dependency on the `pg_dump` binary being
installed or on `PATH`, which can't be assumed on every self-hosted server. The trade-off: this is
not a substitute for a full `pg_dump`-style database dump if you need one for other purposes.

## Secrets

By default (no `--include-secrets`), credential-shaped values are redacted before being written to
the archive:

- `Storage/db.php`'s `password` field
- Any `settings` table row whose `key` ends in `_password`, `_secret`, or `_token` (e.g.
  `mail_password`)

Redacted values are replaced with the literal string `__REDACTED__`. This means a backup made
without `--include-secrets` is safe to move off the server (e.g. to cloud storage) without leaking
plaintext credentials - but it also means `restore` will **not** overwrite your live
`Storage/db.php`/`Storage/app.php` from a redacted archive (that would break the site's DB
connection); it restores database data and uploads only, and prints a message saying your current
config was left alone. Redacted settings such as `mail_password` keep the value the site already has.
Where it has none, the setting is left empty and `restore` lists it so you can enter it again.

Pass `--include-secrets` when you want a fully self-contained archive (e.g. for moving to a new
server) - understand that the resulting `.zip` then contains plaintext credentials and should be
treated with the same care as `Storage/db.php` itself.

If the site has a `Storage/encryption.key`, keep a copy of it in a safe place of its own. The database holds the encrypted
values, and a backup without `--include-secrets` leaves out the key that opens them.

## Restoring

```
php vertext restore Storage/backups/vertext-backup-2026-07-07_120000.zip
```

Restore **truncates every table the archive has data for** before reinserting rows - this is
destructive to whatever is currently in those tables, and in any table whose rows reference them. You'll be prompted to confirm unless you pass
`--force` (for scripted/cron use). There is no automated rollback if you restore the wrong archive;
take a fresh backup first if you're unsure.

`Public/uploads/` is copied on top of the existing directory (files with the same name are
overwritten; nothing is deleted first).

A module whose tables are protected by database triggers has to let a restore through: triggers fire
during it as usual, and `current_setting('vertext.restoring', true) = 'on'` tells them that it is running.

## What's not backed up

- `Cache/` - regenerable, not included
- Login sessions, background jobs and scheduler state - a restored job would send its webhook a
  second time. Jobs waiting at the time of the backup are not carried over.
- Application source code - this backs up your data and config, not your Vertext install itself;
  that comes from your own git checkout/deployment

## Scheduling

Vertext does not schedule backups for you. Run `php vertext backup` on a recurring basis yourself
(e.g. a cron job) and decide how many backups to keep - there's no built-in retention policy. See
[Going to Production](going-to-production.md).
