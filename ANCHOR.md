# Vertext 0.1.9 - working anchor

**Milestone:** 0.1.9 "ERP". Done: CP0 groundwork, CP1 platform services. Next: CP2 remaining fixes.
Order: CP2 fixes, CP3 ErpCore, CP4 Contacts, CP5 Accounting, CP6 Inventory, CP7 Purchasing,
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

- CP2: newsletter sending through jobs with one record per recipient; event capacity lock;
  publish permissions; trash restore; media usage check; member password reset.
- Build the `vtx-lines` item table and the print layout with their first user (CP7/CP8).
- Check PPN, PPh 21 and BPJS figures against official sources before entering any (CP3, CP10).

## Known traps

- `Model::where()` accepts string or int only; use 1/0 for booleans.
- Raw `INSERT/UPDATE ... RETURNING`: `query()` + `arrayBind()` + `single()`; `execute()` + `result()` runs it twice.
- Raw SQL writes do not clear the query cache; add such tables to `exclude_tables` in Config/Database.php.
- Never edit App/Views/modules/; change the module source and redeploy.
