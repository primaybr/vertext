# Vertext 0.2.0 - working anchor

**Milestone:** 0.2.0 "Online Shop", checkpoints CP0-CP8. Done: CP0 (reuse rule, ERP Suite installed on this site, permissions and roles in module.json), CP1 (six ERP fixes, Gallery requires Media), CP2 (`Catalog` owns products, categories and units; currency setting), CP3 (variants, images and details, category tree, CSV, event and read API in `Catalog`), CP4 (`search`, `sitemap`, `media_usage` and `layout` keys in module.json, theme views, medium images, theme and dark mode fixes), CP5 (module `Shop`, package `online-shop`, `docs/shop/overview.md`), CP6 (shop customizer: `App\Theme\Fields` and `Sections`, `customizer` key, drafts and versions, `shop.customize`, Shop Designer; `docs/shop/customizer.md`), CP7 (`setup` key also for packages, first setup of the shop in `Shop\Setup`, sample products in `Shop\Samples`). Next: CP8, release.
Outside work: payroll review of sample payslips; official sources for the BPJS JP limit 2026 and Perpres 59/2024. On hold: marketplace connection, shop stock, CRM.

## Invariants

- Extend what exists: no new module, table or component with the same or a similar purpose. Shared data moves into one shared module.
- ERP Suite and Online Shop each install without the other; both require `catalog`. The shop shows no stock.
- ERP money is NUMERIC(19,4), quantities NUMERIC(18,4); PHP uses bcmath strings, never floats.
- Posted documents are immutable; corrections are reversals or credit notes.
- One action writes through one connection and one transaction, its journal included.
- Status changes are conditional updates with a row-count check, so a double click posts once.
- Business dates are DATE; timestamps come from the PHP clock, never SQL NOW().
- Job and scheduler tables store UTC. Everything else stores the site's timezone.
- Modules talk through `Hooks` and `Jobs`, declared in module.json, not by naming each other.

## Next actions

- At release: raise `requires.vertext` to `>=0.2.0` together with `Version.php` for Catalog, the ERP modules, Blog, Pages, Media, Search, Sitemap, Gallery, Events, Videos, Newsletter, Theme Customizer, Contact and Shop. After changing public content call `Publication::changed($table, $ids)`. Write products only through `Products::save()` and `Groups`; product fields of another module go through the `catalog` handlers in its module.json, see `docs/catalog.md`.
- New ERP permission: list it under `permissions` in module.json, and in the `roles` there that need it. A test compares it with install().
- Document forms: `vtx-lines` for items, `rows()` with `form_end`, `/admin/erp/contacts/search`, `/admin/erp/inventory/products/search`. Never name a line field like a header field: PHP merges `x` and `x[]`.
- `DocumentLines` and `Money::parse()` read numbers as typed; pass database values through `Money::plain()`.

## Known traps

- `Model::where()` accepts string or int only; use 1/0 for booleans. Call `whereIn()` once per query, with all columns: a second call builds invalid SQL.
- Raw `INSERT/UPDATE ... RETURNING`: `query()` + `arrayBind()` + `single()`; `execute()` + `result()` runs it twice. Raw writes do not clear the query cache; add such tables to `exclude_tables` in Config/Database.php.
- A controller's `$baseUrl` is only a path. Links in emails need `Site::url($this->baseUrl)`. Every POST needs a CSRF token, and a page with one is not cached. PHPUnit does not run this middleware; test new endpoints over HTTP.
- Never edit App/Views/modules/; change the module source and redeploy.
