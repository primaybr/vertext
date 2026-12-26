# ERP Sales

Quotes, sales orders, deliveries, invoices and customer payments. What leaves is taken from
[stock](inventory.md), and everything is booked into [ERP Accounting](accounting.md) as it happens, so the
module requires both. Install it from Admin > Module Manager; it appears under **ERP > Sales**.

## First steps

1. Finish the company setup and load a chart of accounts. **Accounting > Accounts > Default Accounts** needs
   an account for customer receivables, sales, tax charged to customers, cost of goods sold, inventory and
   rounding; both charts choose them.
2. Under **Company > Company Profile**, fill in **How customers pay**, for example your bank account. It is printed
   on every invoice.
3. Mark your customers as such under **Contacts**, with their payment terms, addresses and, if you like, a
   credit limit.
4. Add products with a sales price and sales tax. Quotes and orders take both from the product when left empty.

## From quote to payment

| Step | Where | What is booked |
|------|-------|----------------|
| Write a quote or an order | Quotes and Orders > Add Quote or Order | Nothing |
| Send a quote | **Make Quote**, then **Print** | Nothing |
| Confirm the order | **Confirm** on the draft or quote | Nothing |
| Deliver goods | **Deliver** on the order | Cost of goods sold against inventory |
| Write the invoice | **Write Invoice** on the order, then **Post** | Receivables against sales and tax |
| Receive the money | **Enter Payment** on the invoice | Cash or bank against receivables |

A quote is optional; a draft can be confirmed right away. Mark a quote as declined when the customer does not
want it. A quote whose date has passed is not closed on its own.

Goods can leave in parts and be invoiced in parts, and the invoice may come before the goods. Never more than
was ordered can be delivered or invoiced; write another order for the rest. Goods that are not in stock cannot
be delivered.

As long as nothing was entered for an order, **Change** makes it a draft again and it keeps its number.
**Close** an order when nothing more will follow. That needs the same quantity delivered and invoiced for all goods.

### Printing

Quotes, order confirmations, delivery notes, invoices and credit notes have a **Print** button. It opens a page
made for paper; choose "Save as PDF" in the print window of your browser to send it. Name, address and tax
number of the customer stay on the document as they were when it got its number.

### Credit limit

An order is refused when the customer would owe more than the credit limit of the contact. That counts everything
open in the books and all confirmed orders that are not invoiced yet. Whoever has `erp.sales.credit` can confirm
it anyway. A contact without a limit is never refused, and invoices without an order are not checked.

### Approval

Set a rule under **Company > Approvals** to have orders from a certain amount approved first. Whoever has
`erp.sales.approve` decides. A rejected order is a draft again.

### Invoices

- When the due date is empty, it follows from the customer's payment terms.
- Services and other income need no order: use **Invoices > Add Invoice**. Goods kept in stock always need an order.
- A line is booked to the default sales account unless you choose another one.
- The filter **Overdue** lists what should have been paid by now.

### Payments

The form lists every open invoice of the customer, so one transfer can pay several. Enter less than the open amount
for a payment in parts. Money that is not for an invoice, such as an advance, is entered under
**Accounting > Cash and Bank** and matched later under **Accounting > Receivables**.

## Returns and mistakes

**Return** on the order puts goods back into stock at the cost they left with. Write a **Credit Note** for them; it is
matched with the open invoices of the same order. Match any other credit note under **Accounting > Receivables**.

A product or customer that was deactivated or moved to the trash cannot be used for anything new, but what was
ordered before can still be delivered, returned, invoiced, credited and paid. Goods that were ordered for free need no
invoice before the order is closed.

Posted documents cannot be changed. **Reverse** takes one back, in stock and in the books. Go backwards: an
invoice that is paid needs its payment reversed first.

Not available: sending documents by email, price lists per customer, tax withheld by the customer, other
currencies, and e-Faktur.

## Permissions

| Permission | Allows |
|------------|--------|
| `erp.sales.view` | See all sales documents |
| `erp.sales.orders` | Write, confirm, cancel and close quotes and orders |
| `erp.sales.approve` | Approve orders that need it |
| `erp.sales.credit` | Confirm orders above a customer's credit limit |
| `erp.sales.deliver` | Deliver goods and take them back, and reverse that |
| `erp.sales.invoices` | Write, post and reverse invoices and credit notes |
| `erp.sales.payments` | Enter customer payments and reverse them |

To choose customers and products in a form, a role also needs `erp.contacts.view` and `erp.inventory.view`.

## Uninstalling

Once a quote, order or invoice has a number, the module refuses to be uninstalled. Disable it instead.

---

## For module authors

| Webhook event | Sent when |
|---------------|-----------|
| `erp.sales.confirmed` | An order is confirmed |
| `erp.invoice.posted` | An invoice or credit note is posted; `kind` tells which |
| `erp.invoice.paid` | Nothing is left to pay of an invoice, after a payment, a match in Accounting or a credit note. Once per invoice, even if a payment is reversed and entered again |

Each carries the id, number, date, customer and totals. `Orders`, `Deliveries`, `Invoices` and `Payments` in
`App\Modules\ErpSales` do all the work inside `Tx::run()`; the controllers only read the forms.
