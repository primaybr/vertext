# Vertext CMS

![Version](https://img.shields.io/badge/version-0.2.0-blue)
![Status](https://img.shields.io/badge/status-public%20beta-orange)
![PHP](https://img.shields.io/badge/PHP-8.2%2B-777BB4)
![License](https://img.shields.io/badge/license-MIT-green)

**Modular PHP CMS built for developers.**

Vertext is a lightweight, extensible content management system written in PHP 8.2+. It provides a professional admin panel, role-based access control, and a clean module system so you can ship exactly the features you need - nothing more.

> Vertext 0.2.0 is a **public self-host beta** - good enough for real use, but not
> enterprise-hardened. Read [Known Limitations](docs/known-limitations.md) before deploying, and
> [Going to Production](docs/going-to-production.md) before inviting real users.

> **ERP Payroll has not been reviewed by a payroll practitioner.** Do not pay real salaries by it until
> somebody who knows payroll has checked your setup and the first payslips. See [ERP Payroll](docs/erp/payroll.md).

> **Built on [Phuse 1.3.6](https://github.com/primaybr/phuse)** - Vertext is powered by the Phuse framework, which provides the ORM, router, session manager, input helpers, validator, and core utilities.

---

## Features

- **Modular architecture** - install, enable, disable, and uninstall modules without touching core code; modules declare inter-dependencies enforced at install/uninstall time
- **Role-based access control** - fine-grained permissions per resource and action; custom roles
- **Admin panel** - responsive sidebar UI with dark/light theme, flash messages, and audit trail
- **Public theme system** - `ThemeEngine` wraps all front-end module views in a shared theme layout; 4 bundled themes (Default, Clean, Field, Frame) support dark/light mode with OS preference detection and a toggle button
- **Email notifications** - built-in Mailer (PHP mail + SMTP); contact notifications, comment approvals, auto-replies, welcome emails
- **Slug auto-generation** - `vtx-slug` component generates URL slugs from titles across all module forms
- **Navigation module** - build front-end menus with custom links, page slugs, module routes, and dropdown support; modules auto-register nav items on install; renders automatically in theme layouts via `NavHelper`
- **Admin profile page** - any logged-in user can update their own name, email, and password at `/admin/profile`
- **Blog module** - posts, categories, tags, comment moderation, Quill editor, SEO fields, dynamic URL routing, RSS feed, scheduled/expired publishing, content revisions
- **Analytics module** - privacy-friendly page-view tracking; unique visitors; device breakdown; date range filter; period comparison; CSV export
- **Search module** - full-text ILIKE search across indexed pages and posts; `GET /search`; admin reindex dashboard
- **Theme Customizer module** - accent color, font family, logo, and freeform custom CSS overrides injected into all theme layouts
- **Media module** - file upload with image resizing + thumbnail generation; grid browser; bulk delete; reusable picker modal
- **Pages module** - static page CRUD with front-end rendering via ThemeEngine; scheduled/expired publishing; content revisions
- **Sitemap module** - automatic `/sitemap.xml` and `/robots.txt`; every module can add its own addresses
- **Webhooks module** - outgoing webhooks with HMAC-SHA256 signed payloads and automatic retries; admin UI for endpoint management and delivery logs
- **Background jobs and scheduler** - `php vertext schedule:run` from cron, with a status page in the admin
- **Gallery module** - photo albums backed by Media library; drag-to-reorder; CSS lightbox
- **Contact Form module** - public contact form, admin inbox, email notifications, auto-reply
- **Videos module** - YouTube/Vimeo embed management; poster thumbnail caching; lazy iframe player
- **Theme Manager** - dedicated admin section (`/admin/themes`) to switch the active front-end theme; promoted from a settings tab to a first-class system module
- **Setup wizard** - guided 5-step installation with DB connection testing
- **Security** - CSRF protection, Argon2id passwords (auto-upgrade from bcrypt), password reset, active-session management, session hardening, login rate limiting, audit logs
- **PostgreSQL** - full native support via PDO with connection pooling and query caching
- **vtx-* component library** - chart, datatable, rich-text editor, media picker, tag input, upload, slug, and more
- **Two-factor authentication (2FA)** - TOTP (RFC 6238) via the TwoFactor module; QR code setup; backup codes; trusted-device cookie (30 days)
- **Forms Builder module** - drag-to-reorder field builder; conditional logic; multi-step forms; file uploads; email notifications; math challenge + optional reCAPTCHA v3; `[form]` shortcode; CSV export
- **Newsletter module** - subscribers with double opt-in; audience segments; background sending with retries; scheduled campaigns; open/click tracking; welcome email; `[newsletter_signup]` shortcode; CSV import/export
- **Events module** - event listings with per-attendee RSVP, capacity + waiting list, ticket types, recurring events, iCal export, Canvas calendar sidebar, and attendee admin with CSV export
- **Bundle packages** - install groups of related modules in one click; custom bundle builder in the Module Manager
- **Module Marketplace** - install a module from any HTTPS URL via the Module Manager; SSRF-safe, SHA-256 verified
- **Module scaffold CLI** - `php vertext make:module Foo` and `php vertext make:bundle Foo` generate boilerplate files
- **i18n** - `__()` translation helper; locale path-prefix routing (`/id/...`); per-content Language field; admin Translations editor with locale scaffolding; `I18n::date()` with `IntlDateFormatter` support
- **Members module** - front-end visitor accounts with email verification, password reset, member profiles, and admin moderation
- **Trash** - restore or permanently delete posts, pages, albums, videos, events, forms, members and newsletter records
- **Online Shop** - your catalogue as a shop with variants, prices, sales, collections, filters and buttons to Shopee, Tokopedia, TikTok Shop, Lazada and Blibli; no cart or online payment
- **Shop customizer** - design the shop from sections with a live preview, drafts, earlier versions, export and import
- **Catalog module** - products, variants, images, a category tree and CSV import, shared by the shop and the ERP; each works without the other
- **ERP Suite** - contacts, double-entry accounting, inventory, purchasing, sales, HR and payroll in one package, with approvals, ready-made roles, and presets for Indonesia (payroll not yet reviewed by a practitioner)
- **REST API** - JSON API for published content and, with scoped Bearer keys, for ERP contacts, products, stock, orders and invoices; rate limited
- **Performance** - opt-in full-page cache for public renders, nav fragment cache, version-fingerprinted assets, lazy-loaded images

---

## Requirements

| Requirement | Version |
| ----------- | ------- |
| PHP | 8.2 or higher |
| PostgreSQL | 13 or higher |
| PHP extensions | PDO, pdo_pgsql, json, mbstring, fileinfo; bcmath for the catalogue, the shop and the ERP; openssl for the ERP; gd for images |
| Web server | Apache (mod_rewrite) or Nginx |

---

## Quick Start

```bash
# 1. Clone the repository
git clone https://github.com/primaybr/vertext.git
cd vertext

# 2. Point your web server document root to: /path/to/vertext/Public/

# 3. Open the setup wizard in your browser
#    http://your-domain/setup
#    Follow the 5 steps to configure the database and create an admin user.

# 4. Log in
#    http://your-domain/admin/login
```

---

## Directory Structure

```text
vertext/
├── App/                  # Application code (your work lives here)
│   ├── CMS/              # Auth, Installer, ModuleManager, NavHelper, I18n
│   ├── Controllers/      # Admin, Setup, Web controllers
│   ├── Lang/             # Translation files (App/Lang/{locale}/{file}.php)
│   ├── Mail/             # Mailer, MailMessage, MailTemplate + Templates/
│   ├── Models/           # Database models
│   ├── Modules/          # Installable modules (Blog, Media, Pages, ...)
│   ├── Theme/            # ThemeEngine - wraps front-end views in a theme layout
│   ├── Themes/           # Theme source files (default/, clean/, field/, frame/)
│   └── Views/            # Templates (admin + deployed module views)
├── Core/                 # Framework internals - do not modify
├── Config/               # Routes, Database, Paths config
├── Public/               # Web root - only this is web-accessible
│   ├── assets/           # CSS, JS, images (styles.css = Phuse framework base)
│   ├── themes/           # Deployed theme assets (auto-generated)
│   └── index.php         # Front controller
├── Storage/              # Runtime config (gitignored: db.php, app.php)
├── Migrations/           # Database schema files
├── Cache/                # Query and template cache
└── Logs/                 # Application logs
```

---

## Module System

Vertext modules are self-contained units that own their database tables, routes, permissions, and views.

```text
App/Modules/YourModule/
├── Module.php          # Implements ModuleInterface (install, uninstall, registerRoutes)
├── module.json         # Manifest: name, slug, version, category, nav links, permissions
├── Controllers/
├── Views/
└── Assets/             # Per-module CSS/JS, deployed to Public/assets/modules/{slug}/
```

Install a module: **Admin → Module Manager → Install**

### Bundled Modules

| Module | Version | Category | Description |
| ------ | ------- | -------- | ----------- |
| Blog | 0.1.6 | Content | Posts, categories, tags, threaded comments, post series with prev/next nav, related posts, reading list (localStorage), dynamic URL routing, RSS feed, scheduled/expired publishing, content revisions |
| Pages | 0.0.9 | Content | Static page CRUD, page templates (default/full-width/sidebar/landing), custom fields, scheduled/expired publishing, content revisions |
| Media | 0.1.2 | Media | File uploads, folders, browser image editor (crop/rotate/flip), thumbnails and a medium size, bulk move/delete |
| Gallery | 0.0.8 | Media | Photo albums with lightbox, backed by Media library |
| Videos | 0.0.8 | Media | YouTube/Vimeo embed management with poster thumbnails |
| Contact | 0.0.8 | Communication | Public contact form with admin inbox and email notifications |
| Navigation | 0.0.4 | Navigation | Front-end menu builder; Module Route type; auto-registration of module nav routes on install |
| Analytics | 0.0.7 | Analytics | Privacy-friendly page-view tracking; unique visitors; device breakdown; date range filter; search term tracking; CSV + JSON export |
| Search | 0.0.4 | Content | Search at `/search` across the content of all enabled modules; the index follows every change |
| Theme Customizer | 0.0.7 | Design | Accent color, font, logo and custom CSS for the public theme; landing page and shop pages made of sections, with drafts and versions |
| Sitemap | 0.0.5 | SEO | Automatic `/sitemap.xml` from the public content of all enabled modules |
| Webhooks | 0.0.5 | Integration | Outgoing webhooks with HMAC-SHA256 signing and delivery logs |
| Forms | 0.1.0 | Communication | Form builder with conditional logic, multi-step pages, file uploads, email notifications, anti-spam (honeypot/math/reCAPTCHA v3), shortcode embed, CSV export |
| Newsletter | 0.0.8 | Communication | Subscribers, segments, scheduled campaigns, open/click tracking, welcome email, signup shortcode, CSV import/export |
| Events | 0.0.9 | Community | Per-attendee RSVP with capacity + waiting list, ticket types, recurring events, iCal export, attendee admin |
| Members | 0.0.6 | Community | Front-end visitor accounts: registration, email verification, profiles, admin moderation |
| Catalog | 0.0.4 | Commerce | Products and services with variants, images and specifications, category tree, units, CSV import and export, read API; shared by the ERP and the shop |
| Shop | 0.0.3 | Commerce | Product pages with variants, prices and sales, collections, filters, comparison, links to Shopee, Tokopedia, TikTok Shop, Lazada and Blibli, visit reports, first setup with removable sample products; works without the ERP |
| ERP Core | 0.1.2 | ERP | Company profile and currency, taxes with dated rates, gapless document numbers, accounting periods, approvals; Indonesia preset |
| ERP Contacts | 0.0.5 | ERP | Customers, suppliers and leads with addresses, terms, activities, CSV import and export, and leads from website forms |
| ERP Accounting | 0.0.6 | ERP | Chart of accounts, journals, cash and bank, open receivables and payables, trial balance, general ledger, profit and loss, balance sheet |
| ERP Inventory | 0.0.8 | ERP | Warehouses, stock movements, transfers and counts, moving-average cost, low-stock warnings |
| ERP Purchasing | 0.0.4 | ERP | Purchase orders with approval, goods receipts and returns, supplier bills and credit notes, payments |
| ERP Sales | 0.0.3 | ERP | Quotes, orders with approval and credit limits, deliveries and returns, invoices and credit notes, payments |
| ERP HR | 0.0.3 | ERP | Employees, contracts, encrypted personal data, attendance, leave with quotas and approval |
| ERP Payroll | 0.0.3 | ERP | Monthly payrolls with allowances, social security, income tax, approval, payslips and bookings; Indonesia preset with PPh 21 and BPJS. Not yet reviewed by a practitioner |
| Two-Factor Auth | 0.0.1 | Security | TOTP authenticator app support; backup codes; trusted-device cookie |

See [docs/module-system.md](docs/module-system.md) and [docs/creating-a-module.md](docs/creating-a-module.md) for the full guide.

---

## Documentation

| Document | Description |
| -------- | ----------- |
| [Getting Started](docs/getting-started.md) | Installation, requirements, first steps |
| [Going to Production](docs/going-to-production.md) | Pre-launch checklist: env, permissions, HTTPS, backups |
| [Upgrading](docs/upgrading.md) | Git-pull upgrade steps, running migrations, version notes |
| [Backup & Restore](docs/backup-restore.md) | `vertext backup`/`restore`, secret redaction, limitations |
| [Troubleshooting](docs/troubleshooting.md) | Install issues, DB connection problems, blank pages |
| [Known Limitations](docs/known-limitations.md) | What this beta explicitly does not cover yet |
| [Configuration](docs/configuration.md) | Config files, settings, mail keys, trusted proxies |
| [Admin Guide](docs/admin-guide.md) | Users, roles, permissions, settings, modules, themes |
| [Security](docs/security.md) | CSRF, RBAC, sessions, audit logs, uploads |
| [Module System](docs/module-system.md) | How modules work, lifecycle, ModuleLoader |
| [Creating a Module](docs/creating-a-module.md) | Step-by-step module scaffold guide |
| [ORM Guide](docs/orm-guide.md) | Query builder, CRUD, pagination, raw queries |
| [Template System](docs/template-system.md) | `{{var}}`, `{!! raw !!}`, adminRender, flash |
| [Theme System](docs/theme-system.md) | ThemeEngine, dark/light mode, custom themes, asset deployment |
| [Mail System](docs/mail-system.md) | Mailer, MailMessage, templates, SMTP config |
| [JS Components](docs/javascript-components.md) | vtx-chart, vtx-editor, vtx-slug, vtx-media-picker, etc. |
| [Blog Module](docs/blog-module.md) | Posts, categories, tags, comments, RSS feed |
| [Media Module](docs/media-module.md) | Upload, image resizing, thumbnails, bulk delete, picker modal |
| [Analytics Module](docs/analytics-module.md) | Page-view tracking, date range filter, period comparison, CSV export |
| [Sitemap Module](docs/sitemap-module.md) | Auto XML sitemap, adding addresses from a module |
| [Webhooks Module](docs/webhooks-module.md) | Outgoing webhooks, HMAC signing, delivery logs |
| [Pages Module](docs/pages-module.md) | Static page CRUD and public rendering |
| [Gallery Module](docs/gallery-module.md) | Photo albums, lightbox, drag-to-reorder |
| [Contact Module](docs/contact-module.md) | Public form, admin inbox, email notifications |
| [Videos Module](docs/videos-module.md) | YouTube/Vimeo embeds, poster thumbnails |
| [CLI](docs/cli.md) | Module scaffold and bundle creation commands |
| [2FA Module](docs/2fa.md) | TOTP setup, backup codes, trusted devices |
| [Forms Module](docs/forms.md) | Form builder, submissions, honeypot, CSV export |
| [Newsletter Module](docs/newsletter.md) | Subscriber management, double opt-in, HTML campaigns |
| [Events Module](docs/events.md) | Event listings, RSVP, Canvas calendar |
| [i18n Guide](docs/i18n.md) | Translation files, `__()` helper, locale routing, Translations admin |
| [Members Module](docs/members.md) | Front-end accounts, email verification, SiteAuth |
| [Catalog](docs/catalog.md) | Products, variants, categories and units, with or without the ERP; import and export; currency |
| [Online Shop](docs/shop/overview.md) | Showing the catalogue as a shop, prices and sales, marketplace links, collections, reports |
| [Shop Customizer](docs/shop/customizer.md) | Designing the shop: sections, look, drafts, versions, export and import |
| [ERP Suite](docs/erp/overview.md) | What the ERP covers, installing it, ready-made roles, limits |
| [ERP Core](docs/erp/core.md) | Company, currency, taxes, document numbers, periods, approvals |
| [ERP Contacts](docs/erp/contacts.md) | Customers, suppliers, leads, activities, import and export |
| [ERP Accounting](docs/erp/accounting.md) | Accounts, journals, cash and bank, open items, financial reports |
| [ERP Inventory](docs/erp/inventory.md) | Warehouses, stock movements, counts, stock value |
| [ERP Purchasing](docs/erp/purchasing.md) | Purchase orders, goods receipts, supplier bills, payments |
| [ERP Sales](docs/erp/sales.md) | Quotes, orders, deliveries, invoices, payments |
| [ERP HR](docs/erp/hr.md) | Employees, contracts, attendance, leave |
| [ERP Payroll](docs/erp/payroll.md) | Payrolls, payslips, tax and social security |
| [REST API](docs/api.md) | Endpoints, API keys, rate limits, response envelope |
| [Caching](docs/caching.md) | Full-page cache, fragment cache, asset fingerprinting |

---

## Examples

| File | Description |
| ---- | ----------- |
| [examples/hello-module.php](examples/hello-module.php) | Minimal module scaffold with module.json and Module.php |
| [examples/using-auth.php](examples/using-auth.php) | Auth::check, Auth::can, requirePermission |
| [examples/custom-settings.php](examples/custom-settings.php) | Reading/writing site settings |
| [examples/orm-queries.php](examples/orm-queries.php) | Common ORM query patterns |
| [examples/media-picker-integration.php](examples/media-picker-integration.php) | Adding a media picker to a module form |
| [examples/sending-mail.php](examples/sending-mail.php) | Sending email with Mailer and MailTemplate |
| [examples/using-themes.php](examples/using-themes.php) | ThemeEngine, dark/light mode, custom theme layout |
| [examples/dispatching-webhooks.php](examples/dispatching-webhooks.php) | Dispatching webhook events from a module controller |
| [examples/sitemap-provider.php](examples/sitemap-provider.php) | Adding the addresses of a module to /sitemap.xml |

---

## Latest Changes

The main changes per release. See [CHANGELOG.md](CHANGELOG.md) for full details.

### 0.2.0 (2026-12-27)

- **Online Shop** - show your products with prices, sales and collections, and send customers to your marketplaces to buy. It works with or without the ERP, and can begin with sample products.
- **Shop customizer** - put the pages together from sections next to a live preview, with drafts and the last 20 versions. The landing page has the same editor.
- **Catalog** - variants, several images, specifications, categories inside categories, CSV import and export. The products of the ERP move there on their own.
- **Themes and modules** - themes can replace any view, modules can add an announcement bar, search results and sitemap addresses, and images have a size for phones.
- **Fixes** - open orders can be finished after a product or customer was deactivated, the next fiscal year is added in time, and a new theme shows at once.

### 0.1.9 (2026-12-26)

- **ERP Suite** - contacts, accounting, inventory, purchasing, sales, HR and payroll, installed as one package with ready-made roles and an API. Payroll is not yet reviewed by a practitioner.
- **Background jobs and scheduler** - newsletters, webhooks and scheduled content run from cron, with retries and a status page.
- **Trash** - restore deleted content, or delete it for good.
- **API key scopes**, password reset for members, and a warning before deleting media that is in use.
- **Fixes** - overbooked events, broken links in newsletter emails, and webhooks for posts, pages and media that were never sent.

### 0.1.8a (2026-12-24)

- **Security** - deactivated accounts are signed out at once, nobody can give themselves the Administrator role, two-factor codes cannot be guessed, and rate limits cannot be avoided with a forged address.
- **Passwords no longer reach the PHP error log** - clear old logs after updating.
- **Trashed content is no longer public**, and restoring a backup keeps your saved passwords.

---

## Security

Found a security issue? Please report it privately before disclosing publicly.

See [docs/security.md](docs/security.md) for a full description of Vertext's security model.

---

## License

MIT License - see `LICENSE` file for details.
