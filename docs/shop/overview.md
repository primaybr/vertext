# Online Shop

Shows the products of your [catalogue](../catalog.md) as a shop on your website, with prices, sales, collections, search and
filters, and sends customers to your marketplaces to buy: Shopee, Tokopedia, TikTok Shop, Lazada, Blibli, or others you add.
There is no cart, payment or shipping, and the shop says nothing about stock.

Install the **Online Shop** package under **Admin > Module Manager > Packages**. It works without the ERP. With the
[ERP Suite](../erp/overview.md) installed as well, both use the same products, in whichever order you install them.

## Set up a shop

1. After the installation, press **Set up Shop**, or **Start** under **Shop > Products**. Enter the name of the shop, choose the
   currency, and tick the marketplaces you sell on. If you use the ERP, the currency comes from its company profile.
2. In the same form, begin with [sample products](#sample-products), or show everything your catalogue already has.
3. Add products under **Catalog**, one by one or [from a CSV file](../catalog.md#import-and-export).
4. Under **Shop > Products**, choose **Add Products** to show the whole catalogue or one category.
5. Add the addresses of your products on the marketplaces, see [below](#marketplaces).
6. Enter a short text about the shop under **Shop > Settings**.
7. Design the pages under **Shop > Customizer**, see [Shop Customizer](customizer.md).

You can skip the setup and do each step by hand. It is offered until it is done or the first product is in the shop.

The shop is at `/shop`, and a link to it appears in the main menu. **Shop > Products** has a filter for products without a
price, an image or a link.

### Sample products

Six products with pictures, three categories and a collection, in English or Indonesian like your site. One has variants and
one is on sale, so you can see how the pages look. They are offered only while the catalogue is empty.

Visitors see them too. **Remove Samples** under **Shop > Products** deletes them for good, including what you have changed in
them. Your own products stay, and so do categories and pictures you use elsewhere. If a sample is used in a document of the
ERP, nothing is removed; delete the others under **Catalog**. Remove the samples before you uninstall the Shop module,
which would leave them in the catalogue as ordinary products.

## Products

Name, description, images, specifications and variants come from the catalogue and are edited there. What you add here:

- **Whether it is in the shop.** Taking a product out keeps its prices, texts and links. Inactive and deleted products leave
  the shop on their own.
- **A badge**, such as "New".
- **The name in the address.** If you change it, the old address leads to the new one.
- **Title and description for search engines.** Without them, the name and the beginning of the description are used.

A product with variants is one entry in the shop. The visitor chooses the size or colour, and picture, price and
marketplace buttons follow.

## Prices

Customers see the shop price, and what you enter is final: enter it with tax. Without a shop price, the price of the
catalogue applies. If ERP Inventory is installed, its sales tax is added to the catalogue price. A product without any price
says "Ask us for the price".

A **sale price** is shown next to the former price, which is crossed out. It can have a beginning and an end, in the
timezone of your site. **Sale** on the products page gives a discount in percent to a category, a collection or everything;
leave the percentage empty to end it. While the page cache is on, a sale can begin or end up to ten minutes late.

Purchase prices, costs and stock never reach the pages of the shop.

## Marketplaces

**Shop > Marketplaces** lists where customers can buy, and the websites that links may lead to. A link is refused unless it
begins with `https://` and is on one of them.

Each product can have a link to every marketplace. For a product with variants, one link can stand for all of them, and a
variant can have its own. If the price there differs, enter it, and the button shows it.

For many products, use **Import Links**. Download the file with all products first, fill in the addresses, and import it.
Each marketplace is a column. An empty cell removes the link, and a missing column changes nothing. If a row has a mistake,
nothing is imported.

Vertext does not exchange products, prices, stock or orders with the marketplaces.

## Collections

A collection is a page with chosen products, such as "Gifts". Pick the products by hand, in the order you want, or let
conditions choose them: category, brands, price, or being on sale. The first four appear on the home page of the shop
unless you change that in the [customizer](customizer.md); a lower number in **Order** comes first.

## What visitors can do

- Search, filter by price, brand, option and sale, and sort. Conditions apply to one and the same variant, so "M" and "below
  200" finds only products whose size M costs less than 200.
- Compare up to four products.
- See what they viewed recently. This list and the comparison stay in their own browser.
- Ask about a product. The button opens the contact page with the product filled in, and appears only while the Contact module is
  enabled. With ERP Contacts, such questions can [become leads](../erp/contacts.md#leads-from-the-website).

The texts of the pages are in English and Indonesian and can be changed under **Admin > Translations**, in the group `shop`.
Products have one language.

Search results on the website and the sitemap include the products while those modules are enabled. Search engines also get
the product data (name, images, brand, price) in the format of schema.org.

## Reports

**Shop > Reports** shows how often each product was viewed, how often visitors went on to each marketplace, and what is still
incomplete. A visitor counts once a day per product. People signed in to the admin and known robots are not counted. Only
totals per day are stored, and nothing about the visitor. Whether somebody bought is known only to the marketplace.

## Permissions

| Permission | Allows |
|------------|--------|
| `shop.view` | See the products of the shop and its reports |
| `shop.listings` | Publish products, edit their texts, manage collections |
| `shop.prices` | Set shop prices and sales |
| `shop.channels` | Manage marketplaces and links |
| `shop.customize` | Design the pages of the shop in the [customizer](customizer.md) |
| `shop.settings` | Change the settings of the shop, and do its first setup |

The setup offers only what you may also change elsewhere: the currency needs `settings.manage`, the marketplaces
`shop.channels`, and sample products `catalog.manage`, `shop.listings` and `shop.prices`.

Three roles come with the module. **Shop Manager** has all of these and can edit the catalogue and the media library. **Shop
Editor** can publish products and maintain texts and links, but cannot change prices or settings. **Shop
Designer** can change the pages and upload images, but no products.

## Uninstalling

Uninstalling the shop deletes its prices, texts, links, collections, visits and designed pages. The products stay in the catalogue.

---

## For theme and module authors

A theme can replace each view, for example `App/Themes/{name}/views/modules/shop/front/_card.php` for the product card. Views
are `page` and `compare`, one for each section under `sections/`, and the parts `_card`, `_cards`, `_message`, `_trail` and
`_tools`. A section finds its values in `$block`, and the look in `$look`. The script finds elements by
their `data-shop-...` attributes, so keep those. Pages must not contain a CSRF field, or they can no longer be cached.

Read and write through these classes of `App\Modules\Shop`:

| Class | For |
|-------|-----|
| `Storefront` | What visitors see: `products()`, `count()`, `facets()`, `categories()`, `find()`, `related()` |
| `Listings` | `list()`, `item()`, `offers()`, `save()`, `publishAll()` |
| `Prices` | `save()` for one product, `sale()` for many |
| `Channels` | Marketplaces and links: `list()`, `links()`, `saveLinks()`, `import()`, `export()` |
| `Collections` | `list()`, `save()`, `pick()`, `trash()` |
| `Customizer` | The sections, what a page has until someone changes it, and `look()` |

The one rule for prices is in `Items::sql()`. After a change the shop sends `content.changed` for `shop_listings` or
`shop_collections`, which updates the search index and empties the page cache.
