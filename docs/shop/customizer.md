# Shop Customizer

Under **Shop > Customizer** you design the pages of the shop: which sections they have, in which order, and how products
look. It is part of the Theme Customizer module, which the Online Shop package installs. The shop also works without that
module, with the pages as they come.

A preview next to the editor shows the page as visitors will see it, in the width of a phone, a tablet or a desktop.
Nobody else sees what you have not saved.

## Pages

| Tab | What it is for |
|-----|----------------|
| Shop Home | The page at `/shop` |
| Product Lists | All products, each category and each collection. The other sections show on the first page only, and only while no filter is chosen |
| Product Page | The same for every product |
| Announcement Bar | One line above the header, in the shop or on the whole site. Without a text there is no bar |
| Look | Product cards, shape of the pictures, columns, sale and badges, position of the filters, order of the marketplace buttons |

Add a section with **Add Section**. Drag a section by its handle, or use the arrows, to move it. A click on a section in the
preview opens it in the editor. The eye hides a section from visitors without deleting it. The product list, and the
pictures and buttons of the product page, can be moved but not removed.

## Sections

| Section | Shows |
|---------|-------|
| Name and search | Name of the shop, a text and the search box |
| Slider | Up to eight slides with a picture, a text and a button. It never moves on its own |
| Banner | A picture with a text on it or next to it |
| Collection | One collection, or the first four |
| Product row | The newest or most popular products, or those on sale, from the whole shop or one category |
| Categories | The top categories, or those below one of them |
| Sale countdown | The time until a moment you choose. Then the section disappears. The sale itself is set under [Prices](overview.md#prices) |
| Marketplaces | Your marketplaces, or your own list with logos and the addresses of your stores |
| Recently viewed | What this visitor looked at before |

On the product page there are also the description, the details and similar products. Every page can have the sections of
the landing page too, such as a feature grid, testimonials or free text.

A section with nothing to show, such as a collection without products, is left out. The preview says why.

## Drafts and versions

- **Save Draft** keeps your work. Visitors go on seeing the published page.
- **Publish** shows it to visitors at once.
- **Versions** lists the last 20 published versions. Choosing one makes it the draft.
- **Discard Draft** goes back to what visitors see.

If someone else has saved the same page since you opened it, saving is refused, so that nobody's work is overwritten.

**Export** downloads all pages of the shop as a file, as they were last saved. **Import** reads such a file and turns its
pages into drafts, for example to take a design from a test site to the live one. Pictures are not in the file, only their
addresses.

## Permission

`shop.customize` opens this customizer, but not the one of the site. The role **Shop Designer** has it, together with
viewing the shop and uploading images. Shop Manager has it too.
