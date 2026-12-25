# Vertext 0.1.9 - working anchor

**Milestone:** 0.1.9 "ERP". Done: CP0-CP3, CP4 ErpContacts. Next: CP5 ErpAccounting.
Order: CP5 Accounting, CP6 Inventory, CP7 Purchasing,
CP8 Sales, CP9 HR, CP10 Payroll, CP11 bundle and release. If scope must shrink, cut from the end.

## Invariants

- ERP money is NUMERIC(19,4), quantities NUMERIC(18,4); PHP uses bcmath strings, never floats.
- Posted documents are immutable; corrections are reversals or credit notes.
- One action writes through one connection and one transaction, its journal included.
- Status changes are conditional updates with a row-count check, so a double click posts once.
- Business dates are DATE; timestamps come from the PHP clock, never SQL NOW().
- Job and scheduler tables store UTC. Everything else stores the site's timezone.
- Modules talk through `Hooks` and `Jobs`, declared in module.json, not by naming each other.

## Next actions

- CP5: extend `ErpController`, use the services in docs/erp/core.md. `Ledger::post()` calls `Company::lockCurrency()` and `Period::assertOpen()`.
- A contact search endpoint for selects comes with the first document form (CP7).
- Build the `vtx-lines` item table and the print layout with their first user (CP7/CP8).
- Check PPh 21 and BPJS figures against official sources before entering any (CP10).

## Known traps

- `Model::where()` accepts string or int only; use 1/0 for booleans.
- Raw `INSERT/UPDATE ... RETURNING`: `query()` + `arrayBind()` + `single()`; `execute()` + `result()` runs it twice.
- Raw SQL writes do not clear the query cache; add such tables to `exclude_tables` in Config/Database.php.
- A controller's `$baseUrl` is only a path. Links in emails need `Site::url($this->baseUrl)`.
- Never edit App/Views/modules/; change the module source and redeploy.
