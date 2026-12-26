# ERP Core

ERP Core holds what the other ERP modules share: the company profile and its currency, taxes, document
numbers, accounting periods, and approvals. Install it from Admin > Module Manager. It needs the
PHP extension `bcmath` and appears in the sidebar under **ERP > Company**.

The [ERP Suite](overview.md) page shows the modules that build on it, the ready-made roles, and what the ERP does
not cover.

## First setup

Open **ERP > Company > Overview** and press **Start**. You enter the company name, tax number, and fiscal
year, and choose a preset:

| Preset | Currency | Taxes |
|--------|----------|-------|
| General | US dollar, change it under Company Profile | None |
| Indonesia | Rupiah without decimals, written 1.234.567 | PPN, PPN luxury goods, PPN export |

Both add the twelve months of the fiscal year. Everything can be changed afterwards, with these exceptions:

- The currency and its decimals are fixed once an amount has been posted. There is one currency per site:
  while ERP Core is installed, the company profile decides it instead of **Admin > Settings**.
- The start of the fiscal year is fixed once accounting periods exist.

## Taxes

A tax has one or more rates, each with a start date. A document uses the rate that applies on its own date
and stores the resulting amounts, so a later change does not affect it.

A rate has a percentage and a taxed share of the price. Most taxes use 1/1. PPN on goods and services other
than luxury goods is 12% of 11/12 of the price, so 1.000.000 is taxed with 110.000.

The Indonesian rates were checked on 25 December 2026 against
[PMK 131/2024 as explained by the tax office](https://www.pajak.go.id/id/artikel/pmk-1312024-tarif-ppn-sebelas-dua-belas).
**Have your tax adviser confirm them before you issue invoices**, and add a new rate when the rules change.
Luxury sales tax (PPnBM), goods with their own rules, e-Faktur, and withholding taxes are not covered.

## Document numbers

A document gets its number when it is confirmed. The number belongs to the same transaction, so a failed
confirmation leaves no gap, and two people confirming at once cannot get the same number.

| Placeholder | Example |
|-------------|---------|
| `{YYYY}` `{YY}` | 2026, 26 |
| `{MM}` `{ROMAN}` | 03, III |
| `{SEQ}` `{SEQ:5}` | 42, 00042 |

Year and month come from the document date. If counting restarts every year or month, the pattern has to
contain the year or month. How often it restarts is fixed once a number has been issued.

## Accounting periods

Documents can be posted only in an open period. Periods close in order, and the last closed one can be
reopened. The next fiscal year is added on its own 60 days before the last one ends, and **Add Fiscal Year** adds
one earlier. The overview warns when today is in no period.

## Approvals

Modules declare which documents can need approval. Under **Approvals > Rules**, someone with
`erp.settings` switches it on for each type, from any amount or a minimum. The person who asked cannot
approve their own document unless the rule allows it. A rejection needs a reason.
Some types, such as leave, always need approval; for those the rule only decides about people's own requests.

## Permissions

| Permission | Allows |
|------------|--------|
| `erp.view` | Overview, and the approvals the person may decide |
| `erp.settings` | Company profile, taxes, document numbers, approval rules |
| `erp.periods` | Add fiscal years, close and reopen periods |

Administrators receive all three on installation. The other ERP modules add their own, and
[ready-made roles](overview.md#roles) combine them.

## Uninstalling

Once a number was issued, an amount posted, or a period closed, ERP Core refuses to be uninstalled. Disable
it instead.

---

## For module authors

Require `"erp-core"` in `requires.modules`, set `"section": "ERP"` in `nav`, and prefix tables with `erp_`,
which keeps them out of the query cache. Controllers extend
`App\Modules\ErpCore\Controllers\Admin\ErpController`; its `act()` checks permission and token, runs the
work in one transaction, and answers with JSON. Most of it comes from `App\Controllers\Admin\CrudController`, and
`Money`, `Tx` and `Roles` extend the classes of the same name in `App\CMS`. A module that works without the ERP uses
those directly.

```php
use App\Modules\ErpCore\{Approvals, Money, Period, Sequence, Tax, Tx};
use Core\Model;

$number = Tx::run(function (\Core\Database\Connection $db) use ($id, $date, $price, $taxId): string {
    Period::assertOpen($db, $date);                        // throws when closed
    $amounts = Tax::calculate($price, Tax::rateOn($db, $taxId, $date)); // net, base, tax, gross
    $number  = Sequence::next($db, 'sales-invoice', $date);
    Tx::advance($db, 'erp_invoices', $id, 'draft', 'posted', ['number' => $number, 'total' => $amounts['gross']]);

    return $number;
});
```

- **Use the connection you are given** for everything inside `Tx::run()`: `Model::on($db, 'erp_...')`.
- **`Money`** works on strings and never on floats: `add()`, `sub()`, `mul()`, `div()`, `cmp()`, `round()`.
  `Money::parse()` reads what a user typed with the company's separators, and `format()`, `plain()` and
  `withSymbol()` write it.
- **`Tx::advance()`** changes a status only if it is still the expected one, so a double click acts once.
- **`Sequence::register()`** belongs in `install()`. It keeps a pattern the administrator changed.
  `Sequence::remove()` belongs in `uninstall()`, if that deletes the numbered records.
- **`act()` runs `after`**, an optional callable in the returned array, once everything is saved. Dispatch
  events there, so nobody hears of a record that was undone. Deeper in the code, `Tx::afterCommit()` does the same.
- **`query('name')`** reads a filter from the address as trimmed text, and `csv()` sends rows as a download
  that is safe to open in a spreadsheet.
- **`rows(['product_id', 'quantity'])`** reads the rows of a [vtx-lines](../javascript-components.md#vtx-lines)
  table. End the form with a hidden field `form_end` with the value 1; a form cut off by PHP is then refused.
- **`Totals::calculate($db, $date, $lines)`** adds up a document: net per line after its discount, one rounded
  amount per tax, and the total. Lines need `quantity`, `unit_price`, `discount` and `tax_id`.
- **`pager($total, $perPage)`** with the view `erp-core/admin/_pager.php` gives a list its page numbers.
- **`askReversal($text, $minDate, $action)`** shows the form that asks for the date and reason of a reversal.
- **`ask($action, $fields)`** answers with a form for a modal: each field has a label, a type, a value and a width.
- **`printDocument([...])`** shows a document on a page made for printing, with the company as its sender. `footer` is text
  for the end of the page, such as `Company::current()['payment_details']`.
- **Shared views** in `erp-core/admin/`: `_search.php` (search box above a list), `_step.php` (button for the next
  step), `_totals.php` (net, taxes and total) and `_reversed.php` (when and why it was reversed).
- **Refuse with `\DomainException`.** The message is shown to the user and the transaction is undone.

- **`Roles::grant($db, 'erp-sales')`** at the end of `install()` gives the ready-made roles their share of the
  module's permissions. A module declares its roles, and what each may do in the other ERP modules, under `roles`
  in its [`module.json`](../module-system.md#modulejson-manifest).
- **API controllers** extend `App\Modules\ErpCore\Controllers\Api\ErpApiController`. Its `write()` checks the scope,
  refuses unknown fields, runs the work in one transaction, and logs it with the name of the key. Read numbers with
  `number()`, because `Money::parse()` alone expects the company's separators. Put `ErpApiController::ID` in the route.

Figures for the ERP overview are declared as `"erp_cards": "Orders::cards"` in `module.json`. The handler
returns a list of `['label' => ..., 'value' => ..., 'url' => '/admin/...']` and leaves out what the user may
not see.

Approvals are declared in `module.json`:

```json
"approvals": { "purchase-order": {
  "label": "Purchase orders", "permission": "erp.purchasing.approve", "decided": "Orders::approvalDecided"
} }
```

Call `Approvals::isNeeded($db, 'purchase-order', $total)` when the document is submitted, then
`Approvals::request()`. The handler receives `(Connection $db, array $approval, bool $approved)` in the
transaction that records the decision. It may return a callable, which runs once everything is saved.
