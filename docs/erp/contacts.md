# ERP Contacts

Customers, suppliers and leads in one list, with addresses, payment terms, notes and tasks. It requires
[ERP Core](core.md). Install it from Admin > Module Manager; it appears in the sidebar under **ERP > Contacts**.

## Contacts

A contact is a customer, a supplier, or both. A lead is somebody who is neither yet: **Make Customer** and
**Make Supplier** on its page end that.

- The code, such as C00001, is given out by the system and stays the same. Its pattern is under
  **Company > Document Numbers**. Use "Your own reference" for a number from another system.
- For Indonesian contacts the tax number has to be an NPWP of 15 or 16 digits.
- "Payment due after" and "Credit limit" are stored for the sales and purchasing modules, which are still
  being built. Nothing checks them yet.
- If a new contact has the same email address or tax number as another, it is saved and you are told which one.

A contact has any number of addresses. One is used for invoices and one for deliveries; the first address
gets both until you choose otherwise.

## Activities

Notes, calls, emails, meetings and tasks are kept on the page of the contact. One with a due date also
appears under **ERP > Contacts > Activities** until it is marked as done. The ERP overview counts yours
that are due.

## Leads from the website

Under **Lead Sources** you choose which forms create leads. None does at first.

- The [contact page](../contact-module.md) and every form of the [Forms module](../forms.md) can be chosen.
- A form needs a field for the email address or phone number. The module recognises name, email, phone and
  company by the field type and by English or Indonesian labels, such as "Nama" or "No. HP".
- The whole message is added to the lead as a note. If the email address, or without one the phone number,
  belongs to an existing contact, the note goes there and no lead is created.

## Import and export

**Import** reads a CSV file of at most 5 MB and 2,000 contacts. The first row names the columns, in any order:

| Column | Content |
|--------|---------|
| `name` | Required |
| `kind` | `company` or `person`; company when empty |
| `roles` | `customer`, `supplier` or both, or `lead`; the choice in the form applies when empty |
| `reference`, `contact_person`, `email`, `phone`, `website`, `tax_number`, `notes` | Text |
| `country` | Two-letter code, such as ID |
| `payment_terms_days` | 0 to 365 |
| `credit_limit` | Written the way the company profile writes numbers, without a currency symbol |
| `address`, `city`, `postal_code` | One address |

Commas and semicolons both work as separators, so a CSV saved by Excel can be used as it is. Contacts that are already there,
by email address, tax number, or (without either) name, are skipped and not changed. If any row has a
mistake, nothing is imported and the message names the rows.

**Export** writes all contacts with the same columns, the code, and the invoice address.

## Permissions

| Permission | Allows |
|------------|--------|
| `erp.contacts.view` | See contacts and activities |
| `erp.contacts.manage` | Create, edit and import contacts, addresses and activities |
| `erp.contacts.delete` | Move contacts to the trash, restore them, delete them for good |
| `erp.contacts.export` | Download all contacts |
| `erp.settings` (ERP Core) | Choose the lead sources |

## Uninstalling

Uninstalling deletes all contacts, addresses and activities. Export them first, or disable the module instead.

---

## For module authors

```php
use App\Modules\ErpContacts\Contacts;

$id      = Contacts::save($db, null, ['name' => 'PT Maju', 'is_customer' => 1]); // inside Tx::run()
$contact = Contacts::lock($db, $id); // throws when it is missing or in the trash; pass true to finish an existing order
```

- For a contact select, use `data-ajax-url="{{baseUrl}}/admin/erp/contacts/search"` with `data-searchable`. It
  needs `erp.contacts.view`. Add `?role=supplier` or `?role=customer` to offer only those.
- Refer to a contact with `REFERENCES erp_contacts(id) ON DELETE RESTRICT`. A contact that your records use
  then stays in the trash when somebody deletes it for good.
- Copy names and addresses into a document when it is issued, so later changes do not alter it.
- The event `erp.contact.created` is sent for contacts added by hand and from the website, not for imports.
  It is also available to [webhooks](../webhooks-module.md).
