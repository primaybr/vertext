# ERP Suite

Eight modules for running the business behind the site, on top of the [Catalog](../catalog.md). They share one set of contacts, products and books, and
each step is booked as it happens: a delivery lowers the stock, an invoice raises what the customer owes.

| Module | For | Needs |
|--------|-----|-------|
| [Catalog](../catalog.md) | Products, categories, units; also works without the ERP | - |
| [ERP Core](core.md) | Company, currency, taxes, document numbers, periods, approvals | - |
| [ERP Contacts](contacts.md) | Customers, suppliers and leads | Core |
| [ERP Accounting](accounting.md) | Accounts, journals, cash and bank, reports | Core, Contacts |
| [ERP Inventory](inventory.md) | Warehouses, stock and its value | Catalog, Core, Accounting |
| [ERP Purchasing](purchasing.md) | Orders, receipts, bills and payments to suppliers | Contacts, Accounting, Inventory |
| [ERP Sales](sales.md) | Quotes, orders, deliveries, invoices, customer payments | Contacts, Accounting, Inventory |
| [ERP HR](hr.md) | Employees, contracts, attendance, leave | Core |
| [ERP Payroll](payroll.md) | Payrolls, payslips, tax and social security | Accounting, HR |

## Installing

1. Check that PHP has the extensions `bcmath` and `openssl`.
2. Under **Admin > Module Manager > Packages**, install **ERP Suite**. Untick HR and Payroll if you have no employees;
   they can be added later.
3. Press **Set up ERP Core** after the installation, or open **ERP > Company > Overview**. Press **Start** and choose a preset.
4. Load a chart of accounts under **ERP > Accounting > Accounts**.
5. Give your people [roles](#roles).
6. Set up [cron](../going-to-production.md#4-cron) and [backups](../backup-restore.md). From now on the database holds
   your books. Personal data and salaries also need the key file `Storage/encryption.key`: keep a copy of it apart from the backups.

Try the whole way from order to payment on a test site first. Posted documents cannot be deleted, only reversed.

## Roles

Each module brings the role for its job, and gives the other roles their share. Assign them under **Admin > Users**;
one person can have several.

| Role | Can |
|------|-----|
| ERP Manager | Everything in the ERP: settings, approvals, credit limits, salaries, paying payrolls |
| ERP Sales | Manage contacts, see stock, write quotes and sales orders |
| ERP Purchasing | Manage contacts and products, write purchase orders |
| ERP Warehouse | Post stock movements and counts, receive goods, deliver |
| ERP Accountant | Accounting and its periods, invoices, supplier bills, payments in and out |
| ERP HR | Employees with private data and salaries, attendance, leave, preparing payrolls |

- Everybody with one of these roles can clock in, ask for leave and see their own payslips.
- The HR role prepares a payroll, and the ERP Manager approves and pays it. Nobody can approve their own request
  unless you allow it under **Approvals > Rules**.
- The roles are ordinary roles. A right you take away or a role you delete does not come back, and a role you
  rename still receives its share of modules installed later.
- If the site already had a role with the same name, it is left alone and nothing is added.

## API

Other programs, such as a web shop, can read contacts, products, stock, sales orders and invoices, and add contacts
and draft orders. See [REST API](../api.md#erp).

## What it does not do

- **Currency and company:** one company and one currency per site. No branches, and no consolidation.
- **Tax filing:** no e-Faktur, no Coretax files, no withholding tax on purchases and sales. See
  [Taxes](core.md#taxes) and [Payroll](payroll.md) for the rest.
- **Accounting:** no fixed assets with depreciation, no budgets, no bank import. Enter depreciation as a journal.
- **Stock:** one average cost per product. No serial numbers, batches, expiry dates or production.
- **Selling:** no online ordering, card payments or point of sale. The [Online Shop](../shop/overview.md) shows products and
  leads to marketplaces; orders there are not entered here. No price lists; a discount is given per line.
- **PDF and email:** documents are printed, or saved as PDF, from the browser. They are not emailed.

The presets for Indonesia are a starting point, not advice. Have an accountant look at the taxes and accounts, and
somebody who knows payroll at the first payslips.

## Removing

Modules are removed in the opposite order, Payroll and Sales first. A module that holds posted records refuses;
disable it instead. The ready-made roles go together with ERP Core, except those somebody still has.
The Catalog and its products stay until you uninstall it as well.
