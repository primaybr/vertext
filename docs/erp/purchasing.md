# ERP Purchasing

Purchase orders, goods receipts, supplier bills and payments. What arrives goes into
[stock](inventory.md), and everything is booked into [ERP Accounting](accounting.md) as it happens, so the
module requires both. Install it from Admin > Module Manager; it appears under **ERP > Purchasing**.

## First steps

1. Finish the company setup and load a chart of accounts. **Accounting > Accounts > Default Accounts** needs
   an account for supplier payables, goods received but not billed, tax paid to suppliers, purchase price
   differences and rounding; both charts choose them.
2. Mark your suppliers as such under **Contacts**, with their payment terms.
3. Add products with a purchase price and purchase tax. Orders take both from the product when left empty.

## From order to payment

| Step | Where | What is booked |
|------|-------|----------------|
| Write an order and confirm it | Purchase Orders > Add Order | Nothing |
| Receive goods | **Receive** on the order | Inventory against goods received, not billed |
| Enter the supplier's bill | **Enter Bill** on the order, then **Post** | Goods received, tax and price differences against payables |
| Pay | **Pay** on the bill | Payables against cash or bank |

Goods can arrive in parts and be billed in parts, and the bill may come before the goods. Never more than was
ordered can be received or billed; write another order for the rest.

An order gets its number when it is confirmed. As long as nothing was entered for it, **Change** makes it a
draft again and it keeps the number. **Print** opens a page made for paper or for saving as PDF.

**Close** an order when nothing more will come. That needs the same quantity received and billed for all goods.

### Approval

Set a rule under **Company > Approvals** to have orders from a certain amount approved first. Whoever has
`erp.purchasing.approve` decides. A rejected order is a draft again.

### Bills

- Enter the number on the supplier's document. The same number of the same supplier is accepted only once.
- When the due date is empty, it follows from the supplier's payment terms.
- If the price differs from the order, the difference is booked to purchase price differences. The cost of the
  goods in stock stays at the price of the order.
- Use **Rounding** if the supplier's total differs by a small amount.
- Services and other costs, such as rent, need no order: use **Supplier Bills > Add Bill** and choose the
  account. Goods kept in stock always need an order.

### Paying

The form lists every open bill of the supplier, so one transfer can pay several. Pay less than the open amount
to pay in parts. Money that is not for a bill, such as an advance, is entered under **Accounting > Cash and Bank**.

## Returns and mistakes

**Return** on the order takes goods out of the stock again, at their average cost. Enter the supplier's credit
note with **Credit Note** when it arrives; it is matched with the open bills of the same order. Match any other credit
note under **Accounting > Payables**.

A product or supplier that was deactivated or moved to the trash cannot be used for anything new, but what was
ordered before can still be received, returned, billed and paid. Goods that were ordered for free need no bill before
the order is closed.

Posted documents cannot be changed. **Reverse** takes one back, in stock and in the books. Go backwards: a bill
that is paid needs its payment reversed first.

Prices in other currencies, freight added to the cost of goods, and price lists per supplier are not available.

## Permissions

| Permission | Allows |
|------------|--------|
| `erp.purchasing.view` | See all purchasing documents |
| `erp.purchasing.orders` | Write, confirm, cancel and close orders |
| `erp.purchasing.approve` | Approve orders that need it |
| `erp.purchasing.receive` | Receive and return goods, and reverse that |
| `erp.purchasing.bills` | Enter, post and reverse bills and credit notes |
| `erp.purchasing.pay` | Pay bills and reverse payments |

To choose suppliers and products in a form, a role also needs `erp.contacts.view` and `erp.inventory.view`.

## Uninstalling

Once an order or bill has a number, the module refuses to be uninstalled. Disable it instead.

---

## For module authors

The webhook event `erp.purchase.confirmed` is sent when an order is confirmed, with its id, number, date,
supplier and totals. `Orders`, `Receipts`, `Bills` and `Payments` in `App\Modules\ErpPurchasing` do all the
work inside `Tx::run()`; the controllers only read the forms.
