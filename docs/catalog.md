# Catalog

Products and services, their categories, and the units they are counted in. The module works on its own; the
[ERP](erp/overview.md) builds on it and adds stock, cost and taxes, and the [Online Shop](shop/overview.md) shows it to
customers. Install it from **Admin > Module Manager**, or with the ERP Suite or Online Shop package. It needs the PHP extension `bcmath` and appears in the sidebar as **Catalog**.

## Products

A product is either goods or a service. Its code, such as P00001, is given out when you leave it empty. The barcode is
optional and belongs to one product only.

Under **Details** you add what customers want to know:

- **Images**, up to 12. The first one is the main image; use the arrows to change the order. They come from the
  [media library](media-module.md), so you need that module and the permission `media.view` to edit them.
- **Specifications**, one per line, such as `Material: Cotton`.
- **Weight** in grams, and **length, width and height** in centimetres.

Untick **Active** for something you no longer offer. Deleting a product moves it to **Admin > Trash**.

With ERP Inventory installed, the same form also asks for taxes, purchase price and reorder level, for people with the
permission `erp.inventory.products`. Products that were there before are listed under **ERP > Inventory > Products > To
complete** until somebody has entered their purchase price. Type and unit are fixed once a product has stock movements, and
a product that is still in stock cannot be deleted.

## Variants

Something that comes in several sizes or colours is one entry under **Catalog > Variants**, with one product per
combination.

1. Choose **Add Product with Variants**. Enter the name and up to three options, each with its values on separate lines:
   Size with S, M and L.
2. Open it and choose **Add Variants**. Tick the combinations you sell and enter the price they start with. If you write
   `SHIRT` under **Codes begin with**, they become SHIRT-M-RED and so on.
3. Change the price, barcode, images or weight of a single variant like those of any product.

Each variant is an ordinary product with its own code, so orders, invoices and stock treat it as one. Its name, such as
"Shirt - M / Red", its category and its brand always come from the shared entry and change with it. There can be at most
100 variants.

- **Add Existing Product** turns a product you already have into a variant. It keeps its code, price and stock.
- **Separate** makes a variant an independent product again.
- Renaming an option or adding values is always possible. A value that a variant uses, also one in the trash, cannot be
  removed.
- Deleting the shared entry leaves its variants as separate products. Restoring it from the trash does not collect them
  again; add them with **Add Existing Product**.

## Categories

A category can be inside another one, and shows its products together with those of the categories below it. It has an
image, a place in the order (lower comes first), and a name for web addresses, which is made from its name when you leave it
empty. Names must differ within the same parent.

A category can be deleted when no product uses it, including those in the trash, and no other category is inside it.

## Import and export

**Export** writes the products you see, with the current filter, to a CSV file. **Import** reads such a file. Export first
to see what one looks like.

- A row with the `code` of a product changes that product. Any other row adds one.
- Only the column `name` is required. Columns that are missing leave the products as they are. An empty cell clears optional
  values such as the brand, and leaves the others.
- `category` takes a path such as `Clothing > Shirts`. What does not exist yet is added.
- A variant has the shared name in `group` and its values in `options`, such as `Size: M; Colour: Red`. New groups and values
  are added.
- `type` is `goods` or `service`, `unit` is a code such as `PCS`, and `is_active` is `yes` or `no`.
- Numbers are written the way your site shows them, so `1.500,50` or `1,500.50`.
- With ERP Inventory and its permission `erp.inventory.products`, the file also has `sales_tax`, `purchase_price`,
  `purchase_tax` and `min_stock`.
- Images are not part of the file.

If any row has a mistake, nothing is imported and the message names the rows. A file can have 2,000 products and 5 MB.

## Units

The common units, such as pieces and
kilograms, are there from the start. The decimals of a unit decide how finely it can be counted: 0 for pieces, 3 for
kilograms.

## Currency

Prices are written in the currency under **Admin > Settings > Currency**. While ERP Core is installed, its company profile
decides instead. A new company profile begins with the currency of the site, and when ERP Core is uninstalled, the site keeps
the currency of the company.

## Permissions

| Permission | Allows |
|------------|--------|
| `catalog.view` | See and export products, variants, categories and units |
| `catalog.manage` | Create, edit, import and delete them |

## API

Other programs can read the catalogue with a key that has the scope `catalog.read`. See [REST API](api.md#catalog).

## Uninstalling

Catalog cannot be uninstalled while another module, such as ERP Inventory or Shop, requires it. Uninstalling it deletes all products.
Uninstalling the ERP leaves them in place.

---

## For module authors

Require `"catalog"` in `requires.modules`. The tables are `erp_products`, `erp_product_categories`, `erp_units` and
`catalog_product_groups`; the names with `erp_` are from the time when they belonged to the ERP.

```php
use App\CMS\Tx;
use App\Modules\Catalog\Products;

$id = Tx::run(fn($db) => Products::save($db, null, ['name' => 'Coffee', 'unit_id' => $unitId, 'sales_price' => '25000']));
Tx::run(fn($db) => Products::save($db, $id, ['is_active' => 0])); // what is left out keeps its value
```

Write through these classes and never straight into the tables, because they check the values and announce the change:

| Class | For |
|-------|-----|
| `Products` | `list()`, `count()`, `find()`, `save()`, `trash()` |
| `Groups` | Products with variants: `save()`, `variants()`, `missing()` for combinations that do not exist yet, `generate()`, `attach()`, `trash()` |
| `Categories` | `tree()` with the parents first, `options()` with full paths for a select, `save()`, `delete()`. `WITHIN` is SQL for a category and all below it |
| `Details` | `withPictures()` adds the addresses of the images, `decode()` reads the JSON columns |

`images` holds ids of media files, `specifications` a list of `[name, value]`, and `option_values` the option => value of a
variant. The database does not keep the order of the options; `Groups::values()` does.

### Event

`catalog.product.changed` is sent after products were added, changed, deleted or restored, also when only the group of a
variant changed. One action sends one event, even an import of 2,000 products:

```json
{ "products": [ { "id": "...", "code": "P00001", "action": "saved" }, { "id": "...", "code": "P00002", "action": "deleted" } ] }
```

Listen to it in `module.json`, or receive it through a [webhook](webhooks-module.md). Changes to categories
are sent as `content.changed` for the table `erp_product_categories`.

### Adding to a product

A module that needs more about a product adds columns to `erp_products` in its `install()`, removes them in `uninstall()`,
and names its handlers in `module.json`. All of them are optional:

```json
"catalog": {
  "fields": "ProductFields::fields", "input": "ProductFields::input", "check": "ProductFields::check",
  "number": "ProductFields::number", "delete": "ProductFields::delete", "csv": "ProductFields::csv",
  "price": "ProductFields::priceSql"
}
```

| Handler | Receives | Returns |
|---------|----------|---------|
| `fields` | The product, empty for a new one | Fields for the form, as `CrudController::ask()` takes them |
| `input` | A function that reads a posted field | Column => value |
| `check` | Connection, product, data, the product before or null | The module's own columns to save, or throws `\DomainException` |
| `number` | Connection | The next product code |
| `delete` | Connection, product | Nothing, or throws `\DomainException` to refuse |
| `csv` | Connection | Columns of the file: name => `['export' => fn(array $product): string, 'import' => fn(string $cell): array]`. `import` returns column => value, or throws `\DomainException` |
| `price` | The alias of `erp_products` in a query | SQL for the price customers pay, for example with tax. `Products::priceSql()` returns it, or else the column `sales_price` |

Check the permission in `fields`, `input` and `csv`, so that somebody without it neither sees nor changes the values. When your module
counts something in the unit of a product, set `has_history` on it: its type and unit are then fixed, even while your module is
disabled.
