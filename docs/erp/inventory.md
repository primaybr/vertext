# ERP Inventory

Warehouses, stock movements and counts for the products in the [Catalog](../catalog.md). The value of the stock is
booked into [ERP Accounting](accounting.md) as it changes, so the module requires both. Install it from
Admin > Module Manager; it appears in the sidebar under **ERP > Inventory**.

## First steps

1. Finish the company setup and load a chart of accounts. **Accounting > Accounts > Default Accounts** needs
   an account for "Inventory" and for "Stock count differences"; both charts choose them.
2. Rename the warehouse "Main warehouse" under **Inventory > Warehouses**, or add more.
3. Add your products.
4. Enter what you have with **Stock Movements > Stock In**. Fill in what it cost, and choose an equity
   account under "Where it comes from".

## Products

Products, categories and units belong to the [Catalog](../catalog.md). This module adds the purchase price, taxes and
reorder level to the product form, and shows the stock of each product under **Inventory > Products**. Prices are
entered without tax and are suggestions for documents. A service has no stock.

The tab **To complete** lists products that were entered without the ERP and still have no purchase price.

Type and unit are fixed once there is a stock movement. A product that is still in stock cannot be deleted;
deactivate it instead, so it is no longer offered in new documents.

**Reorder at** marks a product as low when that much or less is left in all warehouses together. Low products
have their own tab and are counted on the ERP overview. The event `erp.stock.low` is sent once per product,
within an hour, and can be delivered by a [webhook](../webhooks-module.md).

## Stock movements

| Kind | Use it for | Booked to |
|------|------------|-----------|
| Stock in | Opening stock, goods found or produced | The account you choose |
| Stock out | Own use, damage, samples | The account you choose |
| Transfer | Moving goods between warehouses | Nothing, the value stays the same |
| Count | Correcting the stock to what is really there | Stock count differences |

A draft moves nothing. Posting changes the stock, books the value, and gives out a number such as
SM/2026/00001. A posted movement cannot be changed, only reversed.

Stock cannot go below zero. If a posting is refused although the goods are there, something that came in has
not been entered yet, or a count is due.

### Counting

**Count** lists everything that should be in a warehouse, or in one category and those below it, up to 300 products.
Choose **Enter Quantities**, fill in what you counted, including 0, and post it. If stock moved between
saving and posting, the posting is refused and names the product, so check it and save again.

## What goods cost

Every product has one average cost for the whole company. It changes when goods come in: 10 pieces at 100 and
20 at 130 make 30 at 120. What goes out leaves at that average, and the last piece takes the remaining value
with it, so nothing is lost by rounding.

- The average follows the order in which movements are posted, not their dates. Post in the right order, and
  avoid dating movements back.
- A reversal uses the original value. When the average has changed so much that this is impossible, it is
  refused; enter a new movement instead.

**Stock Value** shows quantity and value at the end of any day. It compares the total with the inventory account
and says so when they differ, which happens when somebody books on that account by hand.

Each [variant](../catalog.md#variants) of a product has its own stock and cost.

Batches, serial numbers, expiry dates and purchase prices per supplier are not available.

## Permissions

| Permission | Allows |
|------------|--------|
| `erp.inventory.view` | See products, stock and its value |
| `erp.inventory.products` | See and change the purchase price, taxes and reorder level of products |
| `erp.inventory.draft` | Prepare movements and counts |
| `erp.inventory.post` | Post and reverse them |
| `erp.inventory.warehouses` | Create and edit warehouses |

Creating and editing products, categories and units needs `catalog.manage`. Whoever may post here also creates the
journal; no accounting permission is needed.

## Uninstalling

Once goods have moved, the module refuses to be uninstalled. Disable it instead. Before that, uninstalling removes the
purchase prices, taxes and reorder levels; the products stay in the Catalog.

---

## For module authors

Products are saved with `App\Modules\Catalog\Products::save()`, see [Catalog](../catalog.md#for-module-authors).

```php
use App\Modules\ErpInventory\Stock;

// Inside Tx::run(), together with the document itself
$values = Stock::move($db, [
    'date' => $date, 'source_type' => 'sales-delivery', 'source_id' => $deliveryId, 'kind' => 'delivery',
    'reference' => $number, 'source_url' => "/admin/erp/sales/deliveries/{$deliveryId}",
], [
    ['product_id' => $productId, 'warehouse_id' => $warehouseId, 'quantity' => '-3'], // negative goes out
]);
// $values = ['-360.0000']: book exactly this, debit cost of goods sold and credit inventory
```

- `value` on an incoming line is what the goods cost in total. Without it they come in at the average.
- Always post a journal with the returned values in the same transaction, otherwise stock and books differ.
- A source can move goods once per `kind`. `Stock::reverse()` takes them back at the same values, which fits
  `Ledger::reverse()`.
- Call `Stock::lock($db, $productIds)` before you read quantities that a decision depends on.
- Products in the trash are refused. Pass `true` as the last argument of `Stock::move()` to finish an existing order.
- `DocumentLines::resolve($db, 'purchase' or 'sales', $rows)` checks the typed lines of an order or bill and fills
  in the price and tax of the product. Pass the result to `Totals::calculate()` of ERP Core.
- `Controllers\Admin\TradeController` and the view `erp-inventory/admin/_lines.php` are the line table that
  purchasing and sales share.
- For a product select, use `data-ajax-url="{{baseUrl}}/admin/erp/inventory/products/search"` with
  `data-searchable`, and `?type=stock` for goods only or `?type=service` for services only. It needs `erp.inventory.view`.
