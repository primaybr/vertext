# Catalog

Products and services, their categories, and the units they are counted in. The module works on its own; the
[ERP](erp/overview.md) builds on it and adds stock, cost and taxes. Install it from **Admin > Module Manager**, or with
the ERP Suite package. It needs the PHP extension `bcmath` and appears in the sidebar as **Catalog**.

## Products

A product is either goods or a service. Its code, such as P00001, is given out when you leave it empty. The barcode is
optional and belongs to one product only.

Untick **Active** for something you no longer offer. Deleting a product moves it to **Admin > Trash**.

With ERP Inventory installed, the same form also asks for taxes, purchase price and reorder level, for people with the
permission `erp.inventory.products`. Products that were there before are listed under **ERP > Inventory > Products > To
complete** until somebody has entered their purchase price. Type and unit are fixed once a product has stock movements, and
a product that is still in stock cannot be deleted.

## Categories and units

A category can be deleted when no product uses it, including those in the trash. The common units, such as pieces and
kilograms, are there from the start. The decimals of a unit decide how finely it can be counted: 0 for pieces, 3 for
kilograms.

## Currency

Prices are written in the currency under **Admin > Settings > Currency**. While ERP Core is installed, its company profile
decides instead. A new company profile begins with the currency of the site, and when ERP Core is uninstalled, the site keeps
the currency of the company.

## Permissions

| Permission | Allows |
|------------|--------|
| `catalog.view` | See products, categories and units |
| `catalog.manage` | Create, edit and delete them |

## Uninstalling

Catalog cannot be uninstalled while another module, such as ERP Inventory, requires it. Uninstalling it deletes all products.
Uninstalling the ERP leaves them in place.

---

## For module authors

Require `"catalog"` in `requires.modules`. The tables are `erp_products`, `erp_product_categories` and `erp_units`; the
names are from the time when they belonged to the ERP.

```php
use App\CMS\Tx;
use App\Modules\Catalog\Products;

$id = Tx::run(fn($db) => Products::save($db, null, ['name' => 'Coffee', 'unit_id' => $unitId, 'sales_price' => '25000']));
Tx::run(fn($db) => Products::save($db, $id, ['is_active' => 0])); // what is left out keeps its value
```

A module that needs more about a product adds columns to `erp_products` in its `install()`, removes them in `uninstall()`,
and names its handlers in `module.json`. All of them are optional:

```json
"catalog": {
  "fields": "ProductFields::fields", "input": "ProductFields::input", "check": "ProductFields::check",
  "number": "ProductFields::number", "delete": "ProductFields::delete"
}
```

| Handler | Receives | Returns |
|---------|----------|---------|
| `fields` | The product, empty for a new one | Fields for the form, as `CrudController::ask()` takes them |
| `input` | A function that reads a posted field | Column => value |
| `check` | Connection, product, data, the product before or null | The module's own columns to save, or throws `\DomainException` |
| `number` | Connection | The next product code |
| `delete` | Connection, product | Nothing, or throws `\DomainException` to refuse |

Check the permission in `fields` and `input`, so that somebody without it neither sees nor changes the values. When your module
counts something in the unit of a product, set `has_history` on it: its type and unit are then fixed, even while your module is
disabled.
