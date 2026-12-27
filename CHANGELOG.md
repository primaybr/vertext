# Vertext CMS - Changelog

All notable changes to Vertext CMS are documented in this file.
Format follows [Keep a Changelog](https://keepachangelog.com/en/1.0.0/).

---

## [Upcoming]

## [0.2.0] - 2026-12-27

This release adds the online shop. Back up, clear the `Cache` folder after updating, and apply the pending module updates in Admin > Modules at once. There is no database migration to run. See `docs/upgrading.md`.

**Payroll has still not been reviewed by a payroll practitioner.** Do not pay real salaries by it until somebody who knows payroll has checked your setup and the first payslips.

### Added

- **An online shop.** Show your catalogue at `/shop`, with a page for each product, category and collection, search, filters, sorting and a comparison. Buttons lead to your products on Shopee, Tokopedia, TikTok Shop, Lazada and Blibli. It works with or without the ERP. Install the Online Shop package; see `docs/shop/overview.md`.
- **A customizer for the shop.** Put together the home page, the product lists and the product page from sections such as a slider, product rows, a sale countdown and your marketplaces, and choose how product cards look. Drag to sort, and click a section in the preview to edit it. See `docs/shop/customizer.md`.
- **Drafts and earlier versions in the Theme Customizer**, for the landing page and the shop. Prepare a page while visitors see the old one, go back to any of the last 20 versions, and take a design to another site as a file.
- **A setup for the shop.** After the installation it asks for the name, the currency and your marketplaces, and can add six sample products with pictures. One click removes them again.
- **Packages lead you to their setup.** After installing one, a button opens the setup of each module that has one, such as the company of the ERP. Until now you had to find it yourself.
- **Prices and sales for the shop.** Set a price for the shop only, put single products on sale with a beginning and an end, or give a whole category or collection a discount.
- **Marketplace links for many products at once**, as a CSV file. A link can stand for all variants of a product or for one of them.
- **Reports for the shop:** views and marketplace clicks per product, and products that still lack a price, an image or a link.
- **Roles for the shop:** Shop Manager, Shop Editor and Shop Designer. They come with the Shop module.
- **Links can open the contact form with a subject filled in**, such as `/contact?subject=Question`.
- **Catalog, a module for products, categories and units that works without the ERP.** The ERP builds on it and adds stock, cost and taxes. See `docs/catalog.md`.
- **Variants.** Enter options such as size and colour once and create a product for each combination, with its own code, price and stock. Products you already have can become variants too.
- **More about each product:** several images, brand, weight, dimensions and specifications.
- **Categories inside categories**, with an image, an order of your own and a name for web addresses. Filtering by a category includes those below it.
- **Import and export of products as CSV**, with variants and categories. A file with a mistake changes nothing and names the rows to correct.
- **An API to read the catalogue**, with the new scope `catalog.read`, and an event for webhooks when products change. See `docs/api.md`.
- **Announcement bar and header actions.** Modules can add both to every theme, without a change to the theme.
- **Themes can replace the view of any module**, so a design no longer needs changes in the module itself. See `docs/theme-system.md`.
- **A medium size of every image**, 800 pixels wide. Blog pages offer it to phones, and the catalogue API sends its address. Existing images get theirs in the background after the Media update.
- **Search, sitemap and media library work with any module** that names its content in `module.json`. See `docs/module-system.md`.
- **A currency setting** under Admin > Settings. The company profile decides instead while ERP Core is installed.
- **A "To complete" list in ERP Inventory** for products that were entered without the ERP and have no purchase price yet.
- **The Module Manager shows which permissions and roles a module or package adds** before you install it.
- **The next fiscal year is added on its own**, 60 days before the last one ends, so posting no longer stops on its first day.

### Changed

- **Products, categories and units of the ERP are now edited in the Catalog.** Your data stays as it is. Open Admin > Modules right after updating and apply the pending updates: until then, products cannot be edited and stock cannot be posted.
- **Editing products, categories and units needs the permission `catalog.manage`.** Roles that could edit products receive it. `erp.inventory.products` is now for the purchase price, taxes and reorder level, and `erp.settings` no longer covers units.
- **Updating a module also installs the modules it newly requires.**
- **The webhook for a paid invoice is sent once per invoice, however it was settled:** by a payment, a match in Accounting, or a credit note. Before, only the payment screen sent it.
- **The search index follows your content.** Publishing, editing, deleting and restoring update it at once, so "Reindex Now" is only needed after changes made directly in the database.
- **The sitemap settings show every enabled module with public content**, and a disabled module keeps its setting.
- **The landing page has an editor with a preview in the width of a phone, tablet or desktop.** Your landing pages stay as they are.
- **The Theme Customizer can leave the accent colour to the theme.** Sites that never chose one stay as they are.
- **Gallery now asks for the Media module** instead of failing with a database error during installation. Media cannot be uninstalled while Gallery needs it.

### Fixed

- **Structured data on public pages keeps its text as written.** Several spaces or line breaks in it could be lost when the page was compressed.
- **An open order can be finished after its product or its customer was deactivated or moved to the trash.** Delivery, invoice, credit note and payment were refused before, and so were goods receipts, bills and payments for a supplier.
- **Orders with free goods can be closed.** They waited for an invoice or bill that could not be written.
- **A new theme shows at once to all visitors.** Cached pages kept the old one for up to ten minutes.
- **Pages in a second language tell search engines the right address and language.** The canonical link left out the language and `<html lang>` was always English. Search results and the sitemap use the same addresses.
- **Your accent colour also applies when the visitor's system is in dark mode**, in a shade that can be read there. The navy of the default theme can now be chosen for the other themes too.
- **Two people can use the preview of the Theme Customizer at the same time.** Each saw the colours of whoever changed something last.
- **Colours, fonts and logo of the Theme Customizer disappear when the module is disabled.**
- **Transparent WebP images keep their transparency** in thumbnails. They got a black background.
- **Deleting an image warns about products and categories that use it.**
- **The admin follows a dark system from the first visit**, with matching scrollbars, and the first click on the theme button works.
- **Header buttons are back on the right on phones**, in all themes.
- **Low stock warnings no longer stop** when more than 1,000 products are already low.

## [0.1.9] - 2026-12-26

Run `php vertext migrate up` after updating, apply the pending module updates in Admin > Modules, and add the cron line from `docs/going-to-production.md`.

**Payroll has not been reviewed by a payroll practitioner.** Do not pay real salaries by it until somebody who knows payroll has checked your setup and the first payslips. Two wage limits in the Indonesian preset still need an official source; see `docs/erp/payroll.md`.

### Added

- **ERP Core, the first module of the ERP suite:** company profile with one base currency, taxes with dated rates, units, gapless document numbers, accounting periods, and approvals. A preset for Indonesia fills in rupiah and PPN. See `docs/erp/core.md`.
- **ERP Contacts:** customers, suppliers and leads with addresses, payment terms, notes and tasks with due dates, CSV import and export. The contact page and any form can create leads. See `docs/erp/contacts.md`.
- **ERP Accounting:** chart of accounts with a general and an Indonesian template, journals that cannot change once posted, cash and bank, open receivables and payables by age, trial balance, general ledger, profit and loss, and balance sheet. See `docs/erp/accounting.md`.
- **ERP Inventory:** products and services, several warehouses, goods in and out, transfers, stock counts, average cost, and warnings when stock runs low. The value of the stock is booked automatically. See `docs/erp/inventory.md`.
- **ERP Purchasing:** purchase orders with approval and a printable page, goods receipts and returns, supplier bills and credit notes, and payments for one or several bills. Stock and books follow each step. See `docs/erp/purchasing.md`.
- **ERP Sales:** quotes, orders with approval and credit limits, deliveries and returns, invoices and credit notes, and customer payments, all with printable pages. Stock and books follow each step. See `docs/erp/sales.md`.
- **ERP HR:** employees with contracts and encrypted personal data, attendance with clocking in and out, and leave with yearly quotas and approval. Employees see their own time and ask for leave themselves. See `docs/erp/hr.md`.
- **ERP Payroll:** monthly payrolls from contracts, attendance and leave, with allowances, social security, income tax, approval, payslips, and bookings. A preset fills in PPh 21 and BPJS for Indonesia. Not yet reviewed by a practitioner. Employees see their own payslips. See `docs/erp/payroll.md`.
- **An ERP Suite package** installs these modules in one step, with HR and Payroll as a choice. Start with `docs/erp/overview.md`, which also lists what the ERP does not cover.
- **Ready-made roles** for ERP managers, sales, purchasing, warehouse, accounting and HR come with the modules and can be changed like any other role.
- **An API for the ERP.** Other programs, such as a web shop, can read contacts, products, stock, sales orders and invoices, and add contacts and draft orders. See `docs/api.md`.
- **Background jobs and a scheduler.** `php vertext schedule:run`, called by cron every minute, publishes scheduled content and delivers webhooks. Without cron the same work is done in small portions while someone uses the admin.
- **Admin > Background Jobs** shows whether cron is running, when each scheduled task last ran, and which jobs failed, with buttons to try again or delete.
- **Webhooks are retried.** A delivery that fails is sent up to five times over about two and a half hours, always with the same delivery ID, and visitors no longer wait for it.
- **API keys can have scopes**, chosen when the key is created, for endpoints that go beyond published content. Existing keys stay read-only, and nobody can give a key more than their own role allows.
- **Admin > Trash** restores deleted posts, pages, albums, videos, events, forms, members and newsletter records, or deletes them for good.
- **A webhook event for contact page messages**, and form submission webhooks now name the fields next to the answers.
- **Members can reset a forgotten password** from the sign-in page.
- **Deleting media names the content that still uses the file.**
- **Sensitive values can be encrypted in the database.** The key is `Storage/encryption.key` or the `ENCRYPTION_KEY` environment variable; back it up. See `docs/security.md`.
- **For module authors:** modules can react to each other's events, declare a trash, declare their own webhook events, jobs, scheduled tasks and API scopes, require a Vertext version or PHP extension, choose a sidebar section, and refuse to be uninstalled while they hold records that must be kept.

### Changed

- **Updated the framework to Phuse 1.3.6.**
- **An item that other records still use stays in the trash** when you delete it permanently or empty the trash.
- **Newsletters are sent in the background** with live progress. A failed address is tried again and then listed on the campaign, and scheduled campaigns no longer wait for someone to open the Campaigns page.
- **Publish permissions are enforced** for posts, pages, albums and videos. Roles that can create or edit receive them during the upgrade; take them away to require a review.
- **Raising an event's attendee limit gives the new places to the waiting list.**
- **Changing a member's password signs them out on other devices.**
- **The webhook event list comes from the enabled modules** instead of a fixed list.
- **A module that needs a newer Vertext or a missing PHP extension is refused with the reason.** The version requirement was ignored before.
- **Backups leave out the job queue**, so a restore cannot send webhooks a second time.

### Fixed

- **The Full Stack package left out the Members module.**
- **Webhooks for posts, pages, and media were offered but never sent.**
- **Two people registering at the same moment could both take the last place at an event**, and people moved up from the waiting list were not always told.
- **Confirmation links in newsletter sign-up emails, and links in contact emails, had no site address and did not work.**
- **Restoring an older revision could publish or withdraw the post or page.**
- **Trashed events, forms, albums, videos and series kept their address reserved**, and on new installs a page could not have the same address in two languages.
- **Menus kept linking to pages of disabled modules.**
- **Deleting several media files reported a failure although it worked.**
- **The API rate limit could be exceeded by sending requests at the same moment.**
- **Revoking an API key replaced the page with raw text.**
- **Bulk publishing, unpublishing, or deleting posts left cached pages unchanged.**
- **Messages on the module, event, form, newsletter and theme customizer screens appeared as plain text** instead of coloured boxes.
- **Filter tabs in Events, Forms, and Newsletter had no styling when the Blog module was not installed.**

## [0.1.8a] - 2026-12-24

A security and data-safety release. Run `php vertext migrate up` after updating, apply the pending module updates in Admin > Modules, and clear old PHP error logs (see `docs/upgrading.md`).

### Security

- **Deactivated, banned, or deleted users are signed out at once**, and role changes apply on the next click instead of the next login. The same goes for suspended members.
- **Only an administrator can assign the Administrator role or change an administrator's account**, nobody can hand out permissions they do not have, and the last active administrator cannot be removed.
- **The two-factor code step locks after repeated wrong codes**, like the password step.
- **Visitors can no longer choose the IP address that rate limits and logs see.** Forwarded addresses count only when a trusted proxy sent them; see `TRUSTED_PROXIES` in `docs/security.md`.
- **Saved values, including password hashes and the mail password, are no longer written to the PHP error log.**
- **The audit log needs the new `audit.view` permission**, granted to administrators.
- **Spreadsheet formulas in exported CSV files are neutralised.**
- **Installing a module can only save the settings that module declares.**

### Changed

- **The sidebar and dashboard show only what the signed-in user may open**, and the profile menu shows their real role.
- **A module cannot be disabled while another enabled module needs it**, or uninstalled while any installed module does.
- **A newsletter segment cannot be deleted while an unsent campaign is addressed to it.**

### Fixed

- **Creating or editing a user crashed and left the account without a role**, and saving a role's permissions failed the same way.
- **The Error Logs page was missing from the release.**
- **Trashed pages, albums, and videos were still public**, and search listed scheduled, trashed, and withdrawn content.
- **Scheduled posts, pages, and campaigns went live hours early or late** when the site's timezone is not UTC. The Contact form's 10-minute limit had the same problem.
- **Campaigns could be sent twice**, failed emails counted as sent, and a campaign whose segment was deleted went to every subscriber.
- **Restoring a backup overwrote the mail password and other secrets with a placeholder**, and failed on nested menus. A restore now stops before changing anything if the site lacks tables that the backup needs.
- **Backups are one consistent snapshot**, and a backup that could not be written is reported instead of shown as complete.
- **On fresh installs, contact messages could not be opened and webhook deliveries were never logged.**
- **Checkbox answers in forms were always saved empty.**
- **The RSS feed returned "not found".**
- **The Search module could not be installed without the Pages and Blog modules, and settings entered while installing a module were lost.**
- **An error in the middle of a save could leave the database connection stuck**, and some pages showed values up to an hour old.

## [0.1.8] - 2026-12-24

Run `php vertext migrate up` after updating, then apply the pending module updates in Admin > Modules.

### Added

- **Error log viewer** (Admin > Error Logs) - read, filter, and clear the files under `Logs/` without server access. Requires `settings.manage`.
- **`?category=` and `?tag=` filters on `GET /api/v1/posts`.**
- **Admin sessions stay alive while a page is open** - long edits no longer end in a logout or an expired security token.
- **Searchable timezone select** in Settings, with validation of the submitted value.
- **`DB_WEB_STATEMENT_TIMEOUT`** - optional limit on how long a public page's query may run.
- **`http_sessions` table** for `SESSION_DRIVER=database`, which previously had no table to write to. Its rows are left out of backups.

### Changed

- **Updated the framework to Phuse 1.3.5.**
- **The admin has its own dark mode preference**, separate from the public site in the same browser.
- **The media picker shows thumbnails** instead of loading full-size images, and keeps the folder and selection while paging.
- **Module names and descriptions in the Module Manager come from the module's manifest**, so they are current after an update.
- **Footer text in all four themes has higher contrast.**
- **Theme and preview scripts are external files**, so the Content-Security-Policy no longer lists any inline script hash.
- **Analytics counts only successful page views** - error pages, assets, and probes for files like `/.env` are ignored.

### Fixed

- **The admin panel could not be clicked at all in current browsers** - the Content-Security-Policy blocked `style=""` attributes, so the hidden dialog backdrop covered every page. Admin, login, and setup pages now allow style attributes; scripts remain restricted to files.
- **Many admin features did nothing because the Content-Security-Policy blocked their inline scripts** - closing a notification, removing an event ticket row, selecting, searching, paging, and uploading in the media picker, automatic slugs in several forms, the Blog dashboard chart, and the video provider hint.
- **Editing a blog category or tag, event, form, or gallery failed on the slug uniqueness check.**
- **Only part of a blog series could be saved** when it contained several posts.
- **A trashed post kept its slug reserved, and a deleted member could not register again with the same email.**
- **The Locale panel never appeared in Settings, and saving the General tab blanked language, timezone, and date formats.** The upgrade restores blank values to their defaults.
- **Settings stored as `false` could be read as true.**
- **The Past tab on the public events page and hero block background images did not display.**
- **Public pages stayed cached after toggling a module, editing translations, or saving the theme or landing page.**
- **Several visitors hitting an expired cached fragment all rebuilt it at once** - one request rebuilds it now.
- **Failed emails and media uploads left no useful log entry.**
- **Two servers running migrations at the same time could apply the same one twice.**
- **The health endpoint exposed database error details**, and could hang when the database was unreachable.

## [0.1.7] - 2026-09-16

### Changed

- **Updated the framework to Phuse 1.3.4** - a large batch of Core fixes and additions found and fixed while working on Carikno, mirrored back through Phuse into Vertext. See below; full technical detail in Phuse's own changelog.

### Fixed

- **Session hijacking protection never actually triggered** - it compared the current request against values stored on the `Session` object itself, but a fresh `Session` instance is constructed on every request, so those values were always empty after the first request and the check silently no-op'd. Now reads the previously-stored values back out of the session, and a genuine mismatch invalidates the session and issues a clean one instead of throwing a 500 at the visitor. Ported from Phuse 1.3.4.
- **A dropped database connection (idle timeout, brief network blip) required a restart to recover from** - queries after that point simply failed. The connection pool now detects a dead connection and transparently reconnects and retries once, and validates connections lazily on checkout instead of pinging every one on check-in. Ported from Phuse 1.3.4.
- **A bulk write via `insertBatch()`/`updateBatch()`/`deleteBatch()` could leave stale rows visible through the query cache** - unlike a single-row save, these didn't clear the affected cache entries after committing. Fixed. Ported from Phuse 1.3.4.
- **The compiled SQL for any query could have an escaped quote silently un-escaped** - a leftover cleanup step collapsed every doubled single-quote in the final SQL string, which could corrupt an intentionally-escaped literal. Removed. Ported from Phuse 1.3.4.
- **A malformed request URI or a request with no Host header could trigger a PHP warning (heading toward a hard error in future PHP) in the router.** Hardened. Ported from Phuse 1.3.4.
- **The fallback class autoloader threw an exception on any class it couldn't resolve**, which broke any legitimate `class_exists()`-style existence check on a genuinely-missing class instead of just returning false. Fixed. Ported from Phuse 1.3.4.
- **A very large uploaded image could crash the whole PHP process with an out-of-memory fatal** before its dimensions were ever checked. Dimensions and estimated memory footprint are now checked cheaply before decoding, with a clear error instead of a crash if the image is too large. Ported from Phuse 1.3.4.
- **A failed file upload gave no indication of why** - now reports the concrete reason (missing directory, permissions, PHP upload error code, etc). Ported from Phuse 1.3.4.
- **Pagination logged to a file on nearly every setter call and every render** - up to several disk writes per paginated page view. Removed. Ported from Phuse 1.3.4.
- **A JSON API response could silently come back empty** if any string in the payload contained invalid UTF-8 bytes (a routine risk with scraped or externally-sourced data), with no error surfaced anywhere. Fixed. Ported from Phuse 1.3.4.

### Added

- **A Postgres session timezone pin (`SET TIME ZONE 'UTC'`)** so timestamp columns have a known, consistent source timezone regardless of the database server's own configuration. Ported from Phuse 1.3.4.
- **CIDR support for trusted reverse-proxy IPs** (e.g. `10.0.0.0/8`), not just exact-IP matches - needed for any deployment where the proxy's address varies within a pod network range. Ported from Phuse 1.3.4.
- **Configurable session driver and lifetime** (`SESSION_DRIVER`, `SESSION_LIFETIME_SECONDS` env vars), session-fixation hardening, and an optional Postgres-backed distributed session store for deployments running multiple app instances behind a load balancer. A production environment can no longer be silently misconfigured onto ephemeral local-disk sessions. Ported from Phuse 1.3.4.
- **Pages can now be served as Markdown to a requester that explicitly asks for it** (e.g. an AI agent/LLM tool sending `Accept: text/markdown`) - the page content converts cleanly to Markdown with frontmatter, with no HTML markup in the way. Off by default for normal browser requests. Ported from Phuse 1.3.4.
- **The database connection pool's default sizing increased** (from 2-10 connections to 1-50) and is now tunable via `DB_POOL_MAX_CONNECTIONS`, better matching real concurrent load. Ported from Phuse 1.3.4.

## [0.1.6] - 2026-08-11

### Added

- **`vtx-select` supports true remote search** (`data-searchable data-ajax-url`) - queries the server per keystroke (debounced 220ms) instead of preloading the full option list once and filtering client-side. Use it for any select whose option list can reach into the thousands (a brand/product/user picker over a large table); render only the currently-selected option inline (if any) so its label shows without waiting on a fetch. See `docs/javascript-components.md`'s vtx-select section for the endpoint contract.
- **`ModuleLoader::frontAssets()` now accepts an ordered array of module slugs, not just a single one** - lets one page load combined front CSS/JS from several modules that share its markup (e.g. a tabbed member workspace mixing several modules' own widgets), instead of being limited to the page's single auto-derived "owning" module. `ThemeEngine::render()` reads an optional `front_asset_modules` data key to drive this; the existing automatic single-module derivation from the view path (`modules/{slug}/front/...`) is unchanged and still applies whenever that key isn't set. Ported from Carikno, where it was needed for a workspace page combining Members with two other modules. `App/CMS/ModuleLoader.php`, `App/Theme/ThemeEngine.php`.
- **15 new icon glyphs**: `pi-bolt`, `pi-eye-slash`, `pi-map-marker`, `pi-play`, `pi-refresh`, `pi-sparkles`, `pi-spinner`, `pi-unlink`, plus `pi-envelope`, `pi-equals`, `pi-exclamation-triangle`, `pi-info-circle`, `pi-times`, `pi-warning`, `pi-warning-circle`. `Public/assets/css/icons.css` bumped to `?v=3`. Ported from Phuse 1.3.3.
- **New test: `tests/App/CMS/IconAssetCoverageTest.php`** - fails if any `pi-*` class referenced in `App`/`Core`/`Public` has no matching glyph defined in `icons.css`. Ported from Carikno. It immediately caught a real pre-existing gap here: `pi-envelope` (mail settings/contact-reply views), `pi-equals` (nav builder drag handle), `pi-exclamation-triangle`/`pi-warning` (SEO notice, 2FA backup codes), `pi-info-circle` (nav builder hint), `pi-times` (webhook log status), and `pi-warning-circle` (mail settings notice) were all referenced with no glyph ever defined for them, so they rendered invisible. Fixed by adding the missing glyphs above rather than leaving the test red.

### Changed

- **Updated the framework to Phuse 1.3.3** - pulls in the admin/AJAX query-cache staleness fix and 15 new icon glyphs called out below.

### Fixed

- **Admin and AJAX screens could serve stale query-cache results** - `Core\Model::initializeQueryCache()` built its cache config from hardcoded `CACHE_LIFETIME`/`CACHE_DIRECTORY` constants plus an inline array, with no way for a request to opt out - every `SELECT`/`SHOW`/`DESCRIBE`/`EXPLAIN` query was cached for a flat 1 hour regardless of context. Confirmed on a consuming application (Carikno): admin list screens kept showing content up to an hour stale after a write from a background worker or another pod. `Config\Database::getCacheConfig()` now accepts the current request URI (defaulting to `$_SERVER['REQUEST_URI']`) and disables caching whenever the path contains a complete `/admin/` segment. `Core\Model` now pulls its cache config from `Config\Database::getCacheConfig()` instead of the removed hardcoded constants. Ported from Phuse 1.3.3.
- **A `vtx-select` field with a blank-value placeholder option (e.g. "- None -") had no way to be cleared back to blank once a real value was selected** - `readNativeOptions()` unconditionally dropped any `<option value="">` from the list it renders, on the assumption a blank option only ever exists to show placeholder text, never to be actively re-selected. Confirmed on Carikno: Categories' "Parent Category" field couldn't be reset to top-level after already having a parent. The blank option is now kept in the rendered list like any other entry (clickable, or disabled if the option itself is disabled) - affects every optional-relation dropdown built this way, not just one form.
- **The admin HTML minifier could crash rendering any sufficiently large page** - `TypeError: preg_replace(): Argument #3 ($subject) must be of type array|string, null given`. `Core\Utilities\Text\HTML::minifyWhitespace()` (and several sibling methods) chain multiple `preg_replace()`/`preg_replace_callback()` calls over the full rendered page; on large-enough input one of those calls can hit PHP's internal PCRE backtrack limit and return `NULL` rather than throwing, and every following call in the chain then crashed trying to use that `NULL` as its subject. Confirmed on Carikno: a form with two dropdowns totaling ~13,000 `<option>` tags. Every such call now falls back to its unmodified input on `NULL`, so an oversized page degrades (slightly less compact whitespace) instead of crashing outright.
- **A `[data-ajax-panel]` form declaring `method="POST"` was silently resubmitted as GET** - `admin.js`'s generic ajax-nav handler (built for GET filter/search forms) intercepted the submit of ANY form carrying `data-ajax-panel`, regardless of its actual `method`, and rewrote the request into a GET query string - a POST-only action route (e.g. a "Sync"/"Run now" button) would 404. The handler now yields to forms also marked `data-ajax-form`, which already POST correctly via `VtxAjax.postForm()`. Confirmed live on Carikno (Shipping Estimator's "Sync Stale" button).
- **`Router::match()` logged "Accessing route: ..." and "Route matching took: ... seconds" on every single successfully-matched request** - unconditional, regardless of environment or outcome, drowning out real errors in the shared log file on any site with meaningful traffic. Now only logs on the failure path ("No matching route found..."), which is the case actually worth knowing about. `Core/Router.php`.
- **`Core\Base`'s own copy of the config object could never read a plain top-level config value** (e.g. `$this->config->timezone`) - `Container::get('config')` resolves `Config::class` via reflection, which just instantiates the service directly rather than calling its `get()` method, so `Base`'s `$this->config` ends up being the raw service object (only `getEnv()`/`get()`/`set()`), not the processed data object every other class gets via `(new Config)->get()` (`Core\Controller`). Property reads on it silently returned `null` instead of erroring, so the gap stayed invisible until Carikno's `Asia/Jakarta` timezone setting depended on it and was found live to always resolve to UTC instead. `Core\Config` now proxies direct property reads to its underlying config array, so a raw service instance works either way. `Core/Config.php`.

## [0.1.4g-beta] - 2026-07-24

### Fixed

- **`ModuleLoader::frontAssets()` returned an unconditional union of every enabled module's front CSS/JS, injected identically into every page** regardless of which module actually owns that page. Now accepts the current page's owning module slug and scopes its result to just that module plus a small always-global set - `theme-customizer` (site-wide accent-color/font/custom-CSS overrides) and `forms`/`newsletter` (their widgets can be embedded into *any* Pages/Blog body via a `[form slug="..."]`/`[newsletter_signup]` shortcode - `App\CMS\Shortcodes::render()` - and the embedded partial renders only markup with no `<link>`/`<script>` tags of its own, so excluding them would have silently broken every embedded form/signup box's styling and behavior on any page other than their own dedicated route). `ThemeEngine::render()` derives the current module automatically from the view path convention every front controller already follows (`modules/{slug}/front/...`), so no controller changes were needed; falls back to the old union-of-everything behavior for anything that doesn't resolve to a single module (error pages). All 4 bundled themes' `layout.php` updated to pass the new parameter through. `App/CMS/ModuleLoader.php`, `App/Theme/ThemeEngine.php`, `App/Themes/*/layout.php`.
- **Module CSS was never minified despite the codebase already having a CSS minifier** (`Core\Utilities\Text\CSS::minifyCSS()`, previously only wired into inline `<style>` blocks via `HTML::minify()`). Now applied to every module's CSS at asset-deploy time (`ModuleManager::deployAssets()`), so `Public/assets/modules/*/*.css` ships minified with zero runtime cost - falls back to a raw copy if minification throws for any file. Deliberately CSS only, not JS: `Core\Utilities\Text\JS::minify()`'s whitespace-collapsing pipeline never calls its own `processStrings()`/`processRegexes()` string-literal-safety guards (dead code, defined but never called), so it isn't safe to apply blindly to arbitrary module JS without risking corrupting a string literal's internal whitespace; left for a follow-up once that gap is fixed. `App/CMS/ModuleManager.php`.

## [0.1.4f] - 2026-07-24

### Fixed

- **Regression from 0.1.4e: `??` vs `?:` - the meta-description fallback used `$data['page_description'] ?: $siteDesc`, which still triggers an "Undefined array key" warning when the key is genuinely absent (`?:` evaluates the array access before falling back; only `??` suppresses that).** Fixed to `($data['page_description'] ?? '') ?: $siteDesc`. `App/Theme/ThemeEngine.php`.
- **Editing any user in Admin > Users could silently wipe their role assignment and lock them out of the admin panel** - `UsersController::update()` unconditionally deleted all of a user's `user_roles` rows before conditionally re-inserting only if the submitted `roles[]` array was non-empty, so an incomplete/empty submission left the user with zero roles and zero permissions, with no way back in short of direct database access. Both `update()` and `store()` now reject a submission with no roles selected - there's no valid "no role" state in this app's permission model (use the existing `status` field to deactivate an account instead). `App/Controllers/Admin/UsersController.php`.

## [0.1.4e] - 2026-07-24

### Fixed

- **`<meta name="description">` was omitted from every page that didn't set its own page-specific description** (e.g. the homepage on a site whose front controller doesn't pass `page_description`), even when the admin had configured a site-wide description in Admin > Settings. `ThemeEngine::render()` computed `$pageDesc` from `$data['page_description']` with no fallback at all - the site-wide `$siteDesc` was extracted into the layout's scope separately but never consulted. `$pageDesc` now falls back to `$siteDesc` when the page doesn't supply its own. `App/Theme/ThemeEngine.php`.

## [0.1.4d] - 2026-07-24

### Added

- **Google Analytics (gtag.js) support**, off by default. New "Analytics" panel in Admin > Settings holds a Measurement ID (`ga_measurement_id`, e.g. `G-XXXXXXXXXX`); leaving it blank disables tracking entirely, no code change needed either way. Loaded via a new static `Public/assets/js/ga.js`, which reads the Measurement ID from its own `data-ga-id` attribute rather than an inline `<script>` body - keeps `App/Views/_shared/theme-init.php`'s existing CSP `script-src` hash-allowlisting approach intact (the ID is admin-configurable, so a per-value inline-script hash would need constant recomputation; an external file with a data attribute needs none) and follows this codebase's standing no-inline-JS convention. `Core\Middleware\SecurityHeadersMiddleware`'s CSP extended to allow `googletagmanager.com`/`google-analytics.com`/`analytics.google.com` for the script load and its outbound hit tracking (`connect-src`); harmless when no ID is configured since `ga.js` loads nothing in that case. Fires on front-end pages only (`ThemeEngine::render()`'s `$site` data) - the admin panel renders through a separate path that never populates `$site`, so the conditional check is safely false there with no separate CSP carve-out needed. Ported from Carikno, which shipped this first.

## [0.1.4c] - 2026-07-23

### Fixed

- **Auto-registered header navigation had no ordering concept - purely alphabetical by module slug.** With the Navigation module not installed on a site, `NavHelper::buildFromModuleRoutes()` builds the menu straight from each enabled module's `nav_routes` declaration in `modules.slug ASC` order, which produces a nav sequence with no relationship to actual priority. Added an optional `priority` field to `nav_routes` entries (lower sorts first; omitting it sorts a module after every module that sets one) - see the "Public Navigation Auto-Registration" section of `docs/module-system.md`. Once the Navigation module is installed for a site, this stops mattering - the DB-backed, admin-reorderable `sort_order` column takes over entirely, unaffected by this change.

## [0.1.4b] - 2026-07-23

### Added

- **`I18n::getDefaultLocale()`** - returns the site's configured default locale (`settings.default_locale`) independent of the current visitor's session override, for themes using a no-prefix-for-default URL scheme (bare path = default locale, `/xx/` = everything else). `resolveLocale()` now delegates to it instead of duplicating the same settings lookup inline.
- **Pages can now have a translated version of the same slug.** `pages.slug` was globally unique, so the same slug (e.g. `about`) couldn't have both an `id` and `en` row side by side. Migrated to a composite `(slug, lang)` unique index, and the front-end `PageController` now serves the visitor's locale when a translated row exists for a slug, falling back to any language instead of a 404 when it doesn't - the same graceful-degradation shape `Blog\Controllers\Front\BlogController`'s listing page already used.
- **`I18n::path($baseUrl, $path)` / the global `site_path()` helper** - the one place every internal same-site page link should now be built: bare path for the default locale, `/xx/` prefix for everything else, matching the current visitor's locale (session-sticky, via `I18n::getLocale()`). Themes/modules building internal links should always route through this instead of raw `$baseUrl . '/...'` concatenation - asset URLs (CSS/JS/images) must still bypass it and stay unprefixed.
- **`PageCache::serve()` now takes an optional `$ttl` parameter** (defaults to the existing `DEFAULT_TTL`) - lets a page whose content ages faster than the 10-minute default (e.g. a trending/ranking page) use a shorter staleness window without a separate caching mechanism. Fully backward-compatible; every existing bare `PageCache::serve();` call is unaffected.

### Fixed

- **Blog posts never actually appeared in the sitemap** - `SitemapController` queried a table called `blog_posts`, which doesn't exist (the real table is `posts`); the query silently failed inside its own `catch` block, so `sitemap.xml` quietly omitted every post with no visible error.
- **A translated page contributed the same sitemap URL twice** - with Pages now supporting one row per locale, `SitemapController` still emitted a bare `/{slug}` URL for every row regardless of language, so a page with an `id` and `en` version listed the identical URL twice instead of once each. Now builds the URL the same way `Config/Routes.php`'s own prefix-stripping does: bare path for the default locale, `/xx/` prefix for everything else.
- **A site with locale-prefixed URLs (e.g. Carikno's `/en/`) could show the wrong-locale nav to a visitor sharing the cache window** - `NavHelper::getMenu()`'s 5-minute fragment cache was keyed only by menu slug, but its resolved item URLs are locale-dependent once a theme adopts `site_path()`; now keyed by locale too. `resolveUrl()`'s `page`/`module` branches and `buildFromModuleRoutes()`'s auto-generated items now route through `I18n::path()` instead of raw `$baseUrl` concatenation, so nav links carry the current visitor's locale prefix like every other internal link (`custom`-type links, which may be external, are left untouched).
- **The shared 404 page's "Go to Homepage" link ignored the visitor's locale** - `App/Views/error/_404-content.php` built its link from a bare `$baseUrl`; now routes through `site_path()`.
- **Blog's front-end links (post/category links, pagination, comment form actions, series navigation, related posts, the reading-list share URL, and the legacy-base-path 301 redirect) all ignored the visitor's locale** - every one of them concatenated `$baseUrl` directly; now route through `site_path()`.
- **A write through `Core\Model` wiped the entire file-based query cache, not just the entries a write could actually affect** - `Core\Cache\QueryCache`'s cache filenames were keyed only by an MD5 of the SQL+params, with no table name embedded, so the already-existing `clearTableCache($table)` method was silently a no-op for any real table and `Model::clearQueryCache()` fell back to wiping everything on every `save()`/`update()`/`delete()`. Cache filenames now embed every table a query touches (`FROM`/`JOIN` identifiers, which `Core\Model`'s query builder never quotes, so they're safely extractable), and `clearQueryCache()` now calls `clearTableCache($this->table)` instead of a blanket `clear()`. New test coverage: `tests/Core/Cache/QueryCacheTest.php`. Synced to Phuse v1.3.0.
- GD's WebP decoder can hit an unrecoverable, uncatchable "gd-webp cannot allocate temporary buffer"
  fatal error on certain animated WebP images - crashed the whole PHP process even though
  `getimagesizefromstring()` reported perfectly reasonable dimensions (found via a real crawled
  Carikno marketplace image). GD only ever supports a WebP's first static frame anyway, so
  `Core/Utilities/Image/ImageTrait.php` now detects the RIFF/WEBP container's `ANIM` chunk signature
  and rejects gracefully before ever calling the crashing function, instead of relying on GD to fail
  safely. Synced to Phuse v1.3.0.

---

## [0.1.1b] - 2026-07-12

### Fixed

- The 404 page didn't adhere to the active theme and looked visibly broken - `App/Views/error/404.php`
  hand-duplicated the site header/nav/footer instead of rendering through `ThemeEngine`, so it never
  picked up theme/CSS changes, and its content used inline `style="..."` attributes and an
  `onclick="history.back()"` handler, both silently blocked by the site's CSP (`style-src`/`script-src
  'self'`, no `unsafe-inline`) - the page rendered unstyled and its "Go Back" button didn't work.
  Rewritten to render through `ThemeEngine::render()` like every other front-end page (so it now gets
  the real theme's header/nav/footer/accent color, automatically, forever) with real CSS classes and
  an external script for the back-button, verified live via Playwright (console errors 8 -> 1, the
  remaining one being the 404 response itself).
- `styles.css`/`theme.css`/`theme.js` cache-busted on `?v=<hash of Version::APP>` - a value that only
  changes on a release cut, so any edit made between releases (like this session's Landing Blocks
  CSS) never invalidated already-cached copies. A tab left open, or reloaded without a hard-refresh,
  kept serving pre-edit CSS indefinitely, while the Theme Customizer's live-preview iframe (which
  force-reloads with its own timestamp on every edit) always showed the current file - the two could
  drift apart and look different for no reason other than one tab being staler than the other. Now
  cache-busts on the file's own mtime instead, so any edit is immediately visible on next load.
- The GitHub Actions test run failed outright - `Config/Config.php` is gitignored (it can hold a
  developer's local site settings) so a fresh CI checkout never has one, and every test touching
  `Core\Config`/`Controller`/`Router`/`Template\Parser` failed with "Configuration file not found"
  (25+ errors across `ConfigTest`, `ControllerTest`, `RouterTest`, `TemplateTest` and others).
  `tests/bootstrap.php` now writes a throwaway test config on the fly when none exists (mirroring
  the same backup/write/restore pattern already used for `Storage/db.php`), leaving a developer's
  real local config untouched while giving CI exactly what it needs.
- The test suite still exited non-zero on GitHub Actions even after the above fix, despite every
  test passing - PHPUnit 10 defaults `failOnPhpunitWarning` to `true`, and a stale `phpunit.xml`
  (`<coverage><include>`/`<exclude>`, moved to a top-level `<source>` block several PHPUnit versions
  ago) was triggering an XML-schema-validation warning on every run, which counts as exactly that
  kind of warning. Fixed the schema (added `<source>`, `<coverage>` now only holds `<report>`), added
  `failOnPhpunitWarning="false"` next to the existing `failOnWarning`/`failOnDeprecation` flags, and
  added `--no-coverage` to the CI run step since no coverage report is consumed by the pipeline.
  Verified the causation directly: with the flag removed, the exact same all-green test output flips
  from exit 0 to exit 1, and back again with it restored.

## [0.1.1-beta] - 2026-07-11

Real module and theme versioning, per-theme landing pages, and finished-out SEO essentials.

### Module Versioning

- Core/system modules (Authentication, Dashboard, Users, Roles, Module Manager, CMS Settings, Theme
  Manager) no longer show a version frozen at whatever the CMS version was on the day the site was
  first installed - they now always display the CMS's actual running version.
- Installed modules whose on-disk `module.json` version is newer than what's actually installed now
  show an "Update available" badge and button in **Admin -> Modules**. Clicking it runs the module's
  own migration logic (if it defines one) and records the new version - no action needed for modules
  that don't define one, the version is simply brought up to date.

### Theme Landing Pages

- Each of the 4 built-in themes can now show a real, content-rich homepage instead of the generic
  "you have a CMS" placeholder - toggle it on under **Theme Customizer -> Homepage**. Default shows
  a Business Suite layout, Clean a Marketplace layout, Field a Coffee Shop layout, and Frame a
  Product Showcase layout, each shipped with its own starter copy.
- New **Landing Blocks** tab in Theme Customizer: add, reorder, and edit Hero, Feature Grid,
  Testimonials, Gallery, CTA Banner, Rich Text, and Stats blocks via drag-and-drop. Content is
  independent per theme - switching themes switches which set of blocks is shown.
- Added live preview to the Landing Blocks tab: it's now a two-column layout (builder left, preview
  right) matching Appearance, updating ~350ms after you stop editing - text fields, item add/
  reorder/delete, block add/reorder/delete, and Rich Text content all trigger it. Pending edits are
  staged server-side (session, sanitized identically to Save) rather than round-tripped through the
  preview URL directly - a blocks payload (rich text, multiple items, image URLs) is far too large
  for a query string the way the Appearance tab's color/font/corner-style overrides work.
- Fixed two bugs found while building the above, both of which meant Landing Blocks editing was
  more broken than it looked:
  - **Save Blocks never actually worked.** `$this->input->post('blocks')` sanitizes with
    `htmlspecialchars()` by default, which mangles every double-quote in the JSON-encoded payload
    into `&quot;` before `json_decode()` ever sees it - decoding then fails on any non-trivial
    payload, so every real save attempt hit "Invalid blocks payload." Same root cause as the
    Theme Customizer font-family bug above; same fix (read raw, validate after).
  - **Rich Text block edits were never captured for saving.** The block editor (Quill, via
    `VtxEditor`) syncs its content into a hidden textarea via plain JS property assignment
    (`textarea.value = ...`), which does not fire a native `input` event - so the generic
    field-change listener that populates the in-memory blocks array never ran for it. Whatever was
    in a Rich Text block when its card was built is what got saved, not what was actually typed.
    Now re-read directly from the textarea right before it matters (staging or saving).

### SEO Essentials

- `/sitemap.xml` now includes Events, Gallery, and Videos alongside Pages and Blog, each with its
  own on/off toggle under the new **Admin -> Sitemap** settings screen.
- New `/robots.txt`, always blocking `/admin/`, with an admin-configurable list of additional
  disallowed paths.
- Every page now includes a canonical URL and Twitter Card tags alongside the existing Open Graph
  tags, via one shared `seo-meta.php` partial included by all 4 themes.

### Security

- Fixed a stored XSS bypass in rich-text sanitization, found by automated review of the new Landing
  Blocks Rich Text block and traced back to an identical flaw in Blog's post body sanitizer
  (`PostsController::sanitizeHtml()`, the code this session's `LandingBlocksHelper` copy was modeled
  on). The `strip_tags()` + regex approach had two bypasses that let attacker-controlled markup
  survive unescaped into a page rendered directly to visitors: an **unquoted attribute value**
  (`<img onerror=alert(1)>` - no quotes at all, so neither regex matched) and a **single-quoted
  `javascript:` href** (`<a href='javascript:alert(1)'>` - only the double-quoted form was
  neutralized). Both call sites now delegate to a new shared `App\CMS\HtmlSanitizer`, which parses
  into a real DOM tree and rebuilds every surviving tag's attributes from an explicit allowlist
  instead of regex-stripping the raw string - closes the whole bypass class rather than one instance
  of it. Also tightened URL validation everywhere it's used (this sanitizer, Landing Blocks'
  link/image fields, and Theme Customizer's logo URL) to reject protocol-relative `//host` URLs,
  previously treated as a safe relative path.
- Fixed a worse, related gap found while auditing the above: Pages' `content` field (also a Quill
  rich-text body) was saved with **no sanitization call at all** on both create and update, despite
  a code comment on the front-end view claiming it was "sanitized on save." Now runs through the
  same `App\CMS\HtmlSanitizer`.
- Synced Phuse framework to v1.2.9, a security-focused core update:
  - The template engine's `{% if %}`/`{% while %}` conditions no longer run through `eval()` -
    replaced with a small expression parser that understands comparisons and boolean logic only,
    closing off a structural code-execution risk in condition handling.
  - `{{ variable }}` output is now HTML-escaped by default everywhere in the template engine.
    Views that intentionally render pre-built HTML through a plain `{{ }}` (rather than the
    existing `{!! !!}` raw-output syntax) will now see it escaped - none were found in Vertext's
    own views, but this is worth a visual pass after upgrading a customized install.
  - A new `CSRFMiddleware` now double-checks CSRF tokens on every non-GET request as a
    framework-level backstop, on top of Vertext's existing per-action checks. Requests
    authenticated via the REST API's Bearer key are exempted, since that flow was never
    CSRF-exposed in the first place.
  - The session cookie's `Secure` flag is now set based on the actual request scheme instead of
    being hardcoded `true` - fixes session/login persistence on non-HTTPS installs (most local dev
    setups).
- Added `Core\Env` (`.env` file loading) and `Core\Template\SafeHtml` (marks a string as
  pre-rendered, trusted HTML so the new output-escaping skips it) from the same sync - unused by
  Vertext today, available for modules that need them.
- Fixed Theme Customizer's live-preview iframe failing to render at all. Its preview action renders
  straight through `ThemeEngine::render()` rather than `adminRender()`, so it never picked up
  `BaseController`'s CSP override and was left with `SecurityHeadersMiddleware`'s global baseline -
  `X-Frame-Options: DENY` and `frame-ancestors 'none'`, both of which block *any* framing, including
  the same-origin `<iframe>` on the Theme Customizer page one route over that embeds this exact URL.
  The preview action now re-emits its own header pair with framing relaxed to `SAMEORIGIN`/
  `frame-ancestors 'self'` only - still blocks framing from any other origin, everything else in the
  policy stays as strict as the front-end baseline.
- Fixed Theme Customizer's accent color / font / corner style / custom CSS never actually applying
  anywhere - not just in the preview above, but on the live public site too, likely since the
  strict site-wide CSP went live (0.1.0-beta). `ThemeCustomizerHelper` injected its computed CSS as
  an inline `<style>` block, but the CSP sends `style-src 'self'` with no `unsafe-inline` - browsers
  silently refuse to apply an inline `<style>` tag CSP doesn't cover, so the override was always
  present in the HTML and always ignored. Switched to writing a real file and linking it
  (`<link rel="stylesheet">`, CSP-compliant with no policy changes needed): a regenerated-on-Save
  `Public/assets/generated/theme-custom.css` for the live site, and an always-fresh
  `theme-preview.css` for the customizer's live preview.
- Fixed font-family choices being corrupted before they were ever validated. `$this->input->post()`/
  `->get()` sanitize with `htmlspecialchars()` by default, which turns the `'` in e.g.
  `"Georgia, 'Times New Roman', serif"` into `&apos;` - every built-in font option except "system"
  has a quote in its CSS value, so 3 of 4 font choices silently broke. The same default sanitization
  was also mangling any logo URL with a `&` in its query string, and quietly corrupting the custom
  CSS textarea (which isn't HTML - running it through an HTML-escaper was never correct to begin
  with). All four fields are now read raw and validated/allowlisted immediately after, same pattern
  already used elsewhere in the codebase for Quill body content.
- Fixed nav links inside the Theme Customizer's live-preview iframe going blank when clicked. A
  clicked link navigates the iframe to a normal front-end page, which - unlike the one preview route
  above - has no `frame-ancestors` override, so it hit the identical CSP block. Preview pages now
  intercept and cancel all link clicks (matching how other CMS theme customizers with live preview
  behave - the iframe is a snapshot of the current page's styling, not a browsable copy of the site).

### Admin UI

- New `vtx-tooltip` component (`data-vtx-tooltip="Label"` on any element) - the admin panel's first
  real tooltip system, replacing ad-hoc native `title="..."` attributes. Delegated on `document` so
  it works on AJAX-loaded content automatically, shows on hover and keyboard focus, and sets
  `aria-label` on icon-only triggers that don't already have one.
- **Module Manager -> Modules (a la carte)**: Enable/Disable, Sync Views, Uninstall, and Install are
  now icon-only buttons with tooltips instead of mixed text/icon buttons - less visual clutter in a
  dense card grid. Update is unchanged (icon + text), since it's the one action worth calling out
  explicitly rather than leaving to icon recognition alone.

## [0.1.0-beta] - 2026-07-07

Vertext's first public self-host beta: safe production defaults, a general database migration
system, backup/restore tooling, security headers extended to the public site and API, an
automated test suite with CI, and new guidance docs for self-hosters. Scoped for people
comfortable running their own PHP/PostgreSQL server, not enterprise environments - see
[Known Limitations](docs/known-limitations.md) for what this release does not cover.

### Safe defaults on install

- The setup wizard now sets `env => production` by default when installation completes, instead of
  silently leaving new installs in `development` mode (which shows detailed error output, including
  file paths, to any visitor who triggers an error). An "Enable debug mode for this install"
  checkbox is available for those who genuinely want a dev/staging install.
- The requirements check now also verifies the `gd`, `fileinfo`, `intl`, and `zip` extensions -
  `gd`/`fileinfo` block installation if missing (Media uploads and image resizing depend on them),
  `intl`/`zip` warn without blocking (both degrade gracefully).
- New [Going to Production](docs/going-to-production.md) checklist, linked from the wizard's final
  step - environment, file permissions, HTTPS, backups, and known limitations in one place.

### Migrations, backups, and upgrading

- General-purpose database migrations: `php vertext migrate up` and `php vertext migrate status`
  discover and run any file under `Migrations/`, tracked in a new `schema_migrations` table - no
  more hardcoded, two-file install step. Existing installs and fresh ones now go through the exact
  same runner.
- `php vertext backup` and `php vertext restore` - a single archive of your database data,
  `Public/uploads/`, and config, with credentials redacted by default (`--include-secrets` to
  include them). No `pg_dump`/shell dependency - pure PHP, works anywhere PHP can reach your
  database. See [Backup & Restore](docs/backup-restore.md).
- New [Upgrading](docs/upgrading.md) doc covering the git-pull + `migrate up` upgrade path.

### Security

- CSP, X-Frame-Options, X-Content-Type-Options, and Referrer-Policy headers - previously admin-only
  - now apply to the public front-end and the REST API too, via a new shared
  `Core\Middleware\SecurityHeadersMiddleware` (Phuse v1.2.8d). The front-end and API get a stricter
  policy than admin (no `unsafe-inline`); the bundled themes' one remaining inline style attribute
  was moved to a CSS class to comply with it.
- `Strict-Transport-Security` (HSTS) is now sent automatically whenever `'https' => true` is set in
  config.
- Fixed a real bug in two-factor authentication: backup codes could never actually be redeemed,
  regardless of what was typed, because the code was hashed with its display-format dash still
  attached while verification stripped it before comparing. Anyone who lost their authenticator app
  and needed a backup code to get back in would have been locked out.

### Testing & CI

- Vertext now has an automated test suite covering both the underlying framework and representative
  CMS flows - setup install, admin login/2FA, Blog CRUD and public routing, Forms submission, and
  the REST API's rate limiting - run automatically on every push via GitHub Actions (PHP 8.2 and
  8.3, against a real PostgreSQL service). `composer install && vendor/bin/phpunit` now works
  locally too, which it never could before (no `composer.json` existed).

### Documentation

- New: [Going to Production](docs/going-to-production.md), [Upgrading](docs/upgrading.md),
  [Backup & Restore](docs/backup-restore.md), [Troubleshooting](docs/troubleshooting.md), and
  [Known Limitations](docs/known-limitations.md) - clearer guidance for self-hosters running into
  install or runtime issues, and an honest list of what this beta doesn't cover yet.

## [0.0.9d-alpha] - 2026-07-07

Front-end performance parity with the admin panel, plus two framework-level fixes in the
underlying Phuse engine (now v1.2.8c).

### Front-end now gets the same output optimization the admin panel already had

- **HTML minification** - admin pages have always been minified for free via the Phuse template
  engine (`Core\Template\Parser`); the public front-end never went through that engine at all, so
  100% of front-end HTML shipped unminified. Fixed by minifying the final rendered output in
  `App\Theme\ThemeEngine::render()` using the same framework minifier, with no new config surface.
- **Full-page caching extended to every front-end module** - `App\CMS\PageCache` (a real HTTP
  output cache with a 10-minute TTL) was only wired into Blog and Pages. Extended to Videos,
  Events, Gallery, Search, Contact, Forms, and the Members register/login pages, with matching
  cache-invalidation (`flushPages()`) added to the Videos/Events/Gallery admin controllers so
  edits show up immediately instead of waiting out the TTL. Remains **opt-in** (Admin > Settings,
  off by default) - unchanged for existing installs. Found and fixed a subtler bug while wiring
  this in: Events, Forms, and Contact each replace their form with a one-time "thank you" message
  after a successful submission (no CSRF token present in that state), which meant the page cache's
  usual CSRF-token safety check couldn't catch it - that personalized one-time message could have
  been cached and shown to the next visitor. Those three now skip caching outright whenever a flash
  message was just consumed.

### Framework fixes (Phuse v1.2.8c)

- **The admin "template cache" never actually cached anything.** `Core\Template\Parser::render()`
  computed a cache key, immediately deleted any existing cache file for it, and always re-rendered
  from scratch - the methods to actually serve a valid cached copy (`TemplateCache::hasValidCache()`
  / `getCached()`) were fully implemented but never called from anywhere. Fixed so a matching,
  unexpired cache entry is served directly, skipping the template-compile and minify work; still
  auto-invalidates whenever the template file or its data changes (both are part of the cache key).
- **No response compression anywhere.** Added transparent gzip compression for every response -
  admin, front-end, and the REST API - via a single `ob_gzhandler` output buffer, so clients that
  support it get a substantially smaller response with no per-route changes.

