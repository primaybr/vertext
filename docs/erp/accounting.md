# ERP Accounting

Double-entry bookkeeping: chart of accounts, journals, cash and bank, open receivables and payables, and
the usual reports. It requires [ERP Core](core.md) and [ERP Contacts](contacts.md). Install it from
Admin > Module Manager; it appears in the sidebar under **ERP > Accounting**.

## First steps

1. Finish the company setup under **ERP > Company**, with the accounting periods.
2. Open **Accounting > Accounts** and load a chart of accounts: General (English) or Indonesia (Bahasa
   Indonesia). It can be loaded only while there are no accounts yet, and everything in it can be changed.
   **Have your accountant look at it first.** Both are a small general chart, not an official one.
3. Enter your opening balances as one journal on the day before you start.

## Accounts

The category of an account decides where it appears in the reports. Accounts of the categories Receivables
and Payables need a contact on every line, which is what makes the open items lists possible.

Once an account has entries, it can change only to a category of the same type, and it cannot be deleted.
Deactivate it instead.

**Default Accounts** says where documents of the other ERP modules are booked, for example sales, tax, and
stock.

## Journals

A journal is a draft until it is posted. Drafts may be incomplete and do not appear in any report.

Posting needs equal debit and credit and an open period. The journal then gets its number, such as
JV/2026/00001, and never changes again; the database refuses it too. To correct a mistake, **reverse** the
journal and enter a new one. Reversing books the opposite on a date you choose and asks for a reason.

## Cash and bank

**Money In**, **Money Out** and **Transfer** book a simple payment without debit and credit. When money
comes from a customer or goes to a supplier, it can be matched with their oldest open items at once.

Comparing the books with a bank statement (reconciliation) is not available yet.

## Receivables and payables

The list shows what each contact owes, or is owed, on any date, by how long it is overdue. An item without a
due date counts as due on its own date. Payments that belong to no invoice yet are in the column "Not matched".

On the page of a contact you match a payment with an invoice, fully or in part, and undo a match. When a
payment is reversed, the invoices it had paid are open again from that day.

## Reports

| Report | Shows |
|--------|-------|
| Trial balance | Opening balance, movements and closing balance of every account |
| General ledger | Every entry of one account with a running balance |
| Profit and loss | Income and expenses of a period, with gross profit |
| Balance sheet | Assets, liabilities and equity on a day |

Each can be downloaded as CSV. Nothing has to be booked at the end of a fiscal year: the balance sheet
calculates "Result of this year" and "Result of earlier years" itself. A draft never counts.

## Permissions

| Permission | Allows |
|------------|--------|
| `erp.accounting.view` | See journals, open items and reports |
| `erp.accounting.draft` | Write, edit and delete drafts |
| `erp.accounting.post` | Post and reverse journals, book cash, match items |
| `erp.accounting.accounts` | Chart of accounts and default accounts |

Give a colleague only `view` and `draft` to have somebody else check their journals before they count.

## Uninstalling

Once a journal has been posted, the module refuses to be uninstalled. Disable it instead.

---

## For module authors

```php
use App\Modules\ErpAccounting\{Accounts, Ledger};

// Inside Tx::run(), together with the document itself
$journalId = Ledger::post($db, [
    'date' => $date, 'description' => "Invoice {$number}", 'reference' => $number,
    'source_type' => 'sales-invoice', 'source_id' => $invoiceId, 'source_url' => "/admin/erp/sales/invoices/{$invoiceId}",
], [
    ['account_id' => Accounts::forRole($db, 'receivable'), 'debit' => $gross, 'contact_id' => $customerId, 'due_on' => $dueOn],
    ['account_id' => Accounts::forRole($db, 'sales'), 'credit' => $net],
    ['account_id' => Accounts::forRole($db, 'output_tax'), 'credit' => $tax], // left out when zero
]);
```

- A source can be posted once per `kind` (`entry` when left out), so a document is never booked twice.
- Check the contact of your document yourself: only journals written by hand are refused for a contact in the trash.
- The event `erp.items.matched` is sent for every match, with the two journal lines in `line_ids`. Listen to it to
  learn that something was paid, however it was settled.
- `Ledger::reverse($db, $journalId, $date, $reason)` undoes it. `Ledger::settle()` matches two lines.
- `Booking::post($db, $entry, [[$accountId, $amount, $extra], ...])` is shorter for documents: a positive amount is a
  debit, a negative one a credit, and zeros are left out.
- `Accounts::forRole()` throws a message for the user when no default account is chosen.
- Refer to a journal with `REFERENCES erp_journals(id) ON DELETE RESTRICT`.
- Posted rows are protected by triggers. Never switch them off; a restored backup passes on its own.
