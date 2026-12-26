# REST API

Vertext has a JSON API under `/api/v1/`. Published content can be read by anybody; the [catalogue](#catalog) and the [ERP](#erp) need a key.

## Endpoints

| Method | Path | Description |
| ------ | ---- | ----------- |
| GET | `/api/v1/posts` | Published blog posts (paginated) |
| GET | `/api/v1/posts/{slug}` | Single post including body |
| GET | `/api/v1/pages` | Published pages (paginated) |
| GET | `/api/v1/pages/{slug}` | Single page including content |
| GET | `/api/v1/events` | Published events (`?upcoming=1` for future only) |
| GET | `/api/v1/events/{slug}` | Single event with tickets and recurrence rule |

These endpoints return `404` when the owning module is disabled. Only published,
non-expired content is ever exposed.

## Query parameters

| Param | Applies to | Description |
| ----- | ---------- | ----------- |
| `page` | listings | Page number (default 1) |
| `per_page` | listings | Items per page (default 10, max 50) |
| `category` | posts | Filter by category slug, e.g. `?category=news` |
| `tag` | posts | Filter by tag slug, e.g. `?tag=php` |
| `lang` | posts, pages | Filter by content language, e.g. `?lang=id` |
| `upcoming` | events | `1` = only events starting in the future |

## Response envelope

```json
{
  "data": [ ... ],
  "meta": { "current_page": 1, "per_page": 10, "total": 42, "last_page": 5 }
}
```

Single resources return `{"data": { ... }}` without `meta`. Errors return:

```json
{ "error": { "status": 404, "message": "Post not found." } }
```

## Authentication

The endpoints for published content are public. Sending a valid API key raises your rate limit:

```
Authorization: Bearer vtx_0123abcd...
```

Create keys under **Admin > API Keys** (permission `api.manage`). The plaintext
key is shown exactly once at creation - only its SHA-256 hash is stored. Keys
can be revoked instantly; `last_used_at` is tracked per key.

Note for Apache + FastCGI setups: `Public/.htaccess` forwards the
`Authorization` header to PHP (`RewriteRule ... [E=HTTP_AUTHORIZATION:...]`).
Keep that rule if you customize the rewrite rules.

### Scopes

A key can carry scopes, chosen when it is created. The endpoints listed above never need one. An
endpoint that does answers `401` without a key and `403` when the key lacks the scope. Scopes come
from the enabled modules, and you can only give a key what your own role allows. Keys created before 0.1.9
have none and stay read-only. A key keeps its scopes when the person who made it leaves, so revoke keys nobody uses.

## Catalog

These endpoints belong to the [Catalog](catalog.md) module and need a key with the scope `catalog.read`.

| Method | Path | Description |
| ------ | ---- | ----------- |
| GET | `/api/v1/catalog/products` | Filters: `filter` (active, stock, service, inactive), `search`, `category_id` (with the categories below it), `changed_since` |
| GET | `/api/v1/catalog/products/{id}` | One product |
| GET | `/api/v1/catalog/groups` | Products with variants. Filter: `search` |
| GET | `/api/v1/catalog/groups/{id}` | With its `variants`, which are products |
| GET | `/api/v1/catalog/categories` | The whole tree, parents before their children, without pages |

- `filter` is `active` when it is left out.
- `sales_price`, `weight` in grams, and `length`, `width` and `height` in centimetres are strings such as `"12.5000"`, or
  null when a measure is unknown.
- A variant has the `group_id` it belongs to and its `options`, such as `{"Size": "M", "Colour": "Red"}`. Both are null for
  other products.
- `images` have a complete `url`, a `medium_url` (at most 800 px wide), a square `thumbnail_url` and an `alt` text, the main
  image first.
- Purchase prices are never sent. Stock is only part of the ERP endpoints.

## ERP

These endpoints belong to the [ERP modules](erp/overview.md) and always need a key with the scope.

| Method | Path | Scope | Description |
| ------ | ---- | ----- | ----------- |
| GET | `/api/v1/erp/contacts` | `erp.contacts.read` | Filters: `role` (customer, supplier, lead), `search`, `changed_since` |
| GET | `/api/v1/erp/contacts/{id}` | `erp.contacts.read` | With notes and addresses |
| POST | `/api/v1/erp/contacts` | `erp.contacts.write` | Add a contact |
| PUT | `/api/v1/erp/contacts/{id}` | `erp.contacts.write` | Change the fields that are sent |
| GET | `/api/v1/erp/products` | `erp.products.read` | Filters: `filter` (active, stock, service, low, incomplete, inactive), `search` |
| GET | `/api/v1/erp/products/{id}` | `erp.products.read` | With the stock per warehouse |
| GET | `/api/v1/erp/stock` | `erp.products.read` | Quantity per product and warehouse. Filters: `product_id`, `warehouse` (code) |
| GET | `/api/v1/erp/sales-orders` | `erp.sales.read` | Filters: `status`, `customer_id`, `reference`, `changed_since` |
| GET | `/api/v1/erp/sales-orders/{id}` | `erp.sales.read` | With its lines |
| POST | `/api/v1/erp/sales-orders` | `erp.sales.write` | Add a draft order |
| GET | `/api/v1/erp/invoices` | `erp.sales.read` | Posted and reversed ones. Filters: `kind` (invoice, credit), `status`, `customer_id`, `from`, `to`, `unpaid=1`, `changed_since` |
| GET | `/api/v1/erp/invoices/{id}` | `erp.sales.read` | With its lines; `open` is what is left to pay |

- **Amounts and quantities are strings** such as `"49000.5000"`, always with a decimal point, so that no digit is lost.
  When you send them, a number or a string is fine.
- **Purchase prices, costs and the value of the stock are never sent**, nor anything from HR and Payroll.
- `quantity` is what is in the warehouse, without looking at orders that still have to be delivered.
- `changed_since` takes a date such as `2026-01-31`.
- The body is a JSON object of at most 1 MB. An unknown field is refused. Answers to a wrong value have status `422` and
  say what is wrong; nothing is saved then.
- Everything a key changes is in the audit log, with the name of the key.

### Adding a contact

`name` and `roles` are required.

```bash
curl -X POST https://example.com/api/v1/erp/contacts \
  -H "Authorization: Bearer vtx_..." -H "Content-Type: application/json" \
  -d '{ "name": "Toko Maju", "roles": ["customer"], "email": "buy@example.com", "payment_terms_days": 14,
        "addresses": [ { "address": "Jl. Merdeka 1", "city": "Bandung", "postal_code": "40111", "country": "ID" } ] }'
```

Other fields are `kind` (company, person), `reference`, `contact_person`, `phone`, `website`, `tax_number`, `country`,
`credit_limit` and `notes`. If another contact has the same email address or tax number, the new one is added all the
same and `meta.similar` names the other. Addresses can only be sent with a new contact.

### Adding a sales order

```bash
curl -X POST https://example.com/api/v1/erp/sales-orders \
  -H "Authorization: Bearer vtx_..." -H "Content-Type: application/json" \
  -d '{ "customer": "C00001", "reference": "WEB-1042",
        "lines": [ { "product": "P00001", "quantity": 2 }, { "description": "Gift wrap", "quantity": 1, "unit_price": "5000", "tax": "none" } ] }'
```

`customer`, `product`, `tax` and `warehouse` take an id or a code. A line without `unit_price` or `tax` uses those of the
product. The warehouse can be left out when there is only one, and `order_date` when it is today. `valid_until`,
`expected_on`, `note`, and `discount` in percent on a line are optional.

The order is a draft. Somebody checks and confirms it in the admin, where approval and credit limits apply. If a
request got no answer, look for its `reference` before you send it again, because the same order can be added twice.

## Rate limiting

Fixed 60-second windows, tracked in the `api_rate_windows` table:

| Client | Limit |
| ------ | ----- |
| Anonymous (per IP) | 30 requests/minute |
| With API key | 100 requests/minute |

Exceeding the limit returns `429 Too Many Requests` with a `Retry-After`
header (seconds until the window resets).

## Example

```bash
curl -H "Authorization: Bearer vtx_..." \
  "https://example.com/api/v1/posts?per_page=5&lang=en"
```
