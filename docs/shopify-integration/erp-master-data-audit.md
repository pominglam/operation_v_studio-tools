# ERP MASTER DATA AUDIT

**Date:** 2026-09-17  
**Scope:** Read-only audit of Operation V ERP (`pricing-tool`) and its Shopify integration. No code, schema, Shopify data, or sync jobs were changed.  
**Purpose:** Establish what the ERP can already own and sync before a storefront SEO upgrade. Goal: ERP as master database wherever practical; Shopify as storefront / sales channel.

---

## Executive summary

| | |
| --- | --- |
| **ERP currently suitable as product master** | **Partially** — strong catalog/taxonomy/price/qty/images; no SEO metadata; vendor not pushed |
| **Shopify integration type** | Admin GraphQL write (`productSet`) + GraphQL mirror pull |
| **Current sync direction** | ERP → Shopify for pushed fields; Shopify → ERP for inventory qty (+ handle if empty); vendor/SEO/compare-at not synced |
| **Product fields ERP owns** | Title (`description`), SKU, barcode, handle, type, taxonomy, body sources, images, sell price, qty, publish/archive, store-preorder offers |
| **Shopify-only fields** | Vendor (today), SEO title/description, compare-at, collection SEO/images, most collection descriptions, schema Brand |
| **Existing SEO fields in ERP** | Handle only. Alt = title at push time. No `seo_title` / `meta_description` |
| **Existing taxonomy fields** | department, manufacturer, franchise, product_line, subline, grade, series, scale, workshop_*, accessory_kind |
| **Manufacturer/vendor data quality** | **Manufacturer: good** (~95%, normalized names). **`vendor` is supplier (Plamod), not brand.** Shopify Vendor is almost all **Operation V Studio** |
| **Collections controlled by** | ERP: rules, title, handle. Shopify: SEO, images, most copy |
| **Can ERP safely own SEO metadata** | **Yes**, after adding columns and extending `productSet` `seo`. Today it cannot store or push them |
| **Can ERP safely own schema-supporting attributes** | **Yes for brand** — push `manufacturer` → Vendor. Taxonomy metafields already exist. Missing: GTIN-as-GTIN, character, compare-at |
| **Fields to add to ERP before continuing SEO** | `seo_title`, `meta_description`; image `alt_text`; optionally collection content (description, SEO, image); **wire manufacturer → Vendor** (no new column) |
| **Fields that should remain Shopify-native** | Theme, discounts, checkout, customer accounts; collection imagery until you want a merchandising CMS |
| **Sync / overwrite risks** | Info/price/qty push **overwrites** Shopify title, type, tags, body, metafields, price, qty. Vendor/SEO **not** overwritten today. Inventory **pull can change ERP qty**. Shelf provision overwrites collection title/rules. Do not push `products.vendor` as Brand |
| **Recommended master-data architecture** | ERP = product + taxonomy + price + intended inventory + SEO + manufacturer-as-brand. Shopify = storefront + checkout. Collections = ERP membership, Shopify (or later ERP) merchandising copy. Treat Admin product edits as temporary — next ERP push wins on owned fields |

---

## 1. Product data model

ERP `products.description` is the **title**, not the body. Body HTML lives in `product_external_contents`.

| You asked | ERP today | Notes |
| --- | --- | --- |
| Product title | `products.description` (512 chars) | Pushed as Shopify title |
| Vendor / manufacturer / brand | **Three different columns** | See §5 |
| SKU | `products.sku` | Business key; Shopify variant SKU |
| Barcode / UPC / GTIN | `products.barcode` only | No separate UPC/GTIN columns; JAN/GTIN stored here |
| Product type | `products.type` (legacy grade/line) + `department` / `main_type` | Shopify `productType` = `type`, or `Pre-order` for store offers |
| Collections / categories | Not a product FK | Membership via **tags** + smart collections |
| Tags | Generated at push | `mk:*`, `ts:*`, `misc:*`, `sp:store-preorder` — not stored as a tags column |
| Franchise | `products.franchise` | Canonical taxonomy |
| Series | `products.series` | UC / SEED / Wing / IBO, etc. |
| Grade | `products.grade` | HG / RG / MG / PG / MGSD / MGEX / SD |
| Scale | `products.scale` | e.g. `1/144` |
| Line | `products.product_line` + `subline` | Gunpla, MODEROID, HGUC, Ver.Ka, … |
| Model number | **No column** | Bandai item codes usually *are* the SKU (`5060358`) |
| Release date | `products.bandai_launch_date` | Not pushed to Shopify |
| Preorder status | **`store_preorders` table**, not a product flag | Tag + `productType=Pre-order` + `ovs_store_preorder` metafields |
| Inventory | `available_qty`, `hold_qty`, `maintain_qty` | Sellable = available − hold |
| Price | `product_selling_prices.selling_price` | CAD |
| Compare-at price | **Does not exist** | CSV column exported blank |
| Cost | `latest_unit_cost`, `latest_landed_unit_cost` | Internal; not pushed |
| Description (body) | `product_external_contents.description_html` | Source preference on `preferred_description_source` |
| Images | `product_external_assets` | Path, sort, `shopify_enabled`; **no alt column** |
| Status / active / archived | `published_on_shopify`, `archived_at` | → Shopify `ACTIVE` / `DRAFT` / `ARCHIVED` |
| Shopify product ID | **Not on `products`** | `shopify_products.gid` (mirror, keyed by variant SKU) |
| Shopify variant ID | **Not on `products`** | `shopify_product_variants.gid` |
| Shopify handle / URL | `products.handle` | URL = `/products/{handle}` |

**Related entities:** selling price, external content (HLJ / Plamod / competitors), image assets, taxonomy verification proposals, store preorders, Shopify mirror tables.

**Custom attributes / metafields (already wired ERP → Shopify):**

| Namespace | Keys |
| --- | --- |
| `ovs_taxonomy` | department, manufacturer, franchise, product_line, subline, grade, series, scale, workshop_shelf, workshop_facets, accessory_kind |
| `ovs_catalog` | latest_po_received_date |
| `ovs_store_preorder` | price, deposit, remaining, closes_on, eta, status, close_mode |

There is **no generic EAV metafield editor** in ERP. New attributes are code: column → helper → `productSet.metafields`.

Live fill (active, not archived, n=1,275 as of 2026-09-17): manufacturer 1,211 · vendor (supplier) 1,271 · brand (legacy IP) 658 · handle 1,228 · barcode 1,220 · department 1,239 · published 1,224.

---

## 2. SEO data

| Field | In ERP? | Synced? |
| --- | --- | --- |
| SEO title | **No column** | CSV header exists, always empty; not in `productSet` |
| Meta description | **No column** | Same |
| URL handle | **Yes** — `products.handle` | Set on **create**; updates do not send handle. Import-from-Shopify CSV can overwrite ERP |
| Image alt text | **No column** | Push/export uses **product title** as alt |
| Canonical URL | **No** | Shopify default (`operationvstudio.com/products/{handle}`) |
| Manufacturer / brand for schema | Manufacturer **yes**; not mapped to Shopify Vendor | Theme uses Dawn `{{ product \| structured_data }}` → **Shopify Vendor = Brand** |
| Structured taxonomy for SEO | **Yes** — canonical columns + metafields + shelf tags | Good for filters/nav; not used as schema brand |
| Collection SEO | **No ERP table** | Mirror has handle/title/`payload_json` only |

**Exists:** handle, title, body, taxonomy, images.  
**Does not exist:** SEO title, meta description, per-image alt, collection SEO, compare-at, dedicated GTIN, character/mecha.

---

## 3. Collections / categories

ERP does **not** store a collection tree. It stores **shelf catalogs** (PHP) that upsert **smart collections**:

- Model kits: `ModelKitShelfCatalog` → `products:model-kit-shelf-collections`
- Misc: `MiscShelfCatalog`
- Tools & supplies: department tags + hub
- Special: `pre-orders` (tag + description HTML + manual sort), `beginner-kits` (tag + price < $35)

| Collection field | ERP controls? |
| --- | --- |
| Shopify collections exist | Yes — provisioned as smart collections |
| Title / handle | Yes (catalog + upsert) |
| Description | Almost never (exception: pre-orders blurb) |
| SEO title / meta description | **No** |
| Collection image | **No** |
| Hierarchy | Logical in catalogs + **theme mega menu**; no Shopify parent/child IDs |
| Category / type relationships | Via ERP taxonomy → tags → rules |
| Automated vs manual | **Automated (smart)** by tag. Manual sort: pre-orders, latest-arrivals reorder |

**Mastery:** membership rules + title + handle = **ERP**. SEO, images, most descriptions = **Shopify-native**. Re-running a shelf command **will overwrite title/handle/rules**; it will **not** send SEO/image, so those Admin edits usually survive.

---

## 4. Shopify sync direction

| Field | Direction | If changed in Shopify Admin |
| --- | --- | --- |
| Title | ERP → Shopify | **Overwritten** on next info push |
| Vendor | **Not synced** | **Preserved** (ERP never writes it) |
| Product type | ERP → Shopify | **Overwritten** on info push |
| Tags | ERP → Shopify (merge classified tags) | **Merged/overwritten** on info push |
| Metafields (`ovs_*`) | ERP → Shopify | **Overwritten** on info push |
| Body HTML | ERP → Shopify | **Overwritten** on info push |
| SEO title / meta | **Not synced** | **Preserved** |
| Handle | Create: ERP → Shopify. Update: omitted. Pull: Shopify → ERP if ERP handle empty | Routine push **preserves** Shopify handle; rename command is explicit |
| Images | ERP → Shopify when `images: true` | Preserved unless image push (then replace/clear) |
| Inventory | **Bidirectional** | Push overwrites Shopify qty. Daily 03:15 **pulls Shopify qty into ERP `available_qty`** |
| Price | ERP → Shopify | **Overwritten** on price push (preorders push **deposit** as variant price) |
| Collections | Indirect (tags) | Manual collection membership **loses to smart rules**; tag edits lose on next tag push |
| Barcode | ERP → Shopify | Overwritten on info push |
| Compare-at | **Not synced** | Preserved |
| Status / channels | ERP → Shopify | Overwritten when those flags are on |

**Jobs:** `ShopifyProductUpsertFromErpService` / `ShopifyProductPushBySkusService` / `PushSelectedProductToShopifyJob`. Operator-driven (Products bulk push, PO push, tag/department artisan). Catalog pull: `php artisan shopify:sync products` (not scheduled). Inventory pull: daily 03:15 America/Toronto.

**API:** GraphQL only. Adding a new ERP field is straightforward: column → `buildProductSet()` native field **or** metafield helper. Collection content would need a new ERP table + `CollectionInput.seo` / `descriptionHtml` / image — same GraphQL client, not the product upsert.

---

## 5. Manufacturer / brand

This is the schema bug. Three ERP fields are **not interchangeable**:

| Column | Meaning | Typical values | Pushed to Shopify Vendor? |
| --- | --- | --- | --- |
| `manufacturer` | Who made it | Bandai Spirits, Good Smile Company, Kotobukiya, SNAA, Dspiae, Stedi | **No** |
| `vendor` | **Supplier** | Plamod, Stedi, JS, AL | **No** |
| `brand` | Legacy **IP / franchise** | Mobile Suit Gundam, 30 Minutes Missions, Evangelion | **No** |

**Live quality of `manufacturer`:** good. ~95% of active SKUs filled. Model kits 779/781. Only **28** published products missing it. Aliases already normalize Bandai → Bandai Spirits, GSC → Good Smile Company, etc.

**Examples:**

- Bandai: `5060358` HG Astray Blue Frame — manufacturer **Bandai Spirits**, vendor **Plamod**, brand **Mobile Suit Gundam**
- GSC: `GSC20997` MODEROID Edelstein — manufacturer **Good Smile Company**, vendor **Plamod**, brand Titanomachia
- Kotobukiya: `KOTO-KP773` Amaterasu — manufacturer **Kotobukiya**, vendor **Plamod**, brand Megami Device
- SNAA: `JS-SNAABE1144AEGISK-…` Aegis Knight — manufacturer **SNAA**, vendor **JS**, brand null

**Shopify mirror `shopify_products.vendor`:** **1,463 × “Operation V Studio”**, 46 Dspiae, 12 MSMN. ERP never sets vendor on `productSet`. Shopify defaults new products to the **shop name**. Dawn `{{ product | structured_data }}` emits that as schema **Brand**.

ERP **can** safely become source of truth for schema brand by pushing **`manufacturer` → Shopify Vendor**. Do **not** push `products.vendor` (that is Plamod). `products.brand` is franchise, not brand.

---

## 6. Taxonomy

**Structured ERP columns (canonical):** department, manufacturer, franchise, product_line, subline, grade, series, scale, workshop_shelf, workshop_facets, accessory_kind.

| Topic | Structured? | How |
| --- | --- | --- |
| Gundam / franchise | **Yes** | `franchise` + `mk:line:gunpla` |
| UC / SEED / Wing / IBO | **Yes** | `series` + HG `subline` (HGUC, HGCE, …) + shelves |
| HG / RG / MG / PG / MGSD / MGEX / SD | **Yes** | `grade` (+ MG resolver for MGEX/MGSD/Ver.Ka) |
| Scale | **Yes** | `scale` |
| Manufacturer | **Yes** | `manufacturer` |
| Product line | **Yes** | `product_line` / `subline` |
| Character / mecha | **No** | Title text + inferred series only |
| Beginner | **No field** | Collection rule: model-kits tag + price < $35 |
| Preorder | **Offer entity** | `store_preorders` + tag, not taxonomy |
| Model kits vs tools vs supplies | **Yes** | `department` (`model kits`, `tools`, `supplies`, `paints`, `accessories`, `figures`, `misc`) |

Tags are a **projection** of those columns for smart collections. Free text is the title (`description`) and body HTML.

---

## 7. Sync architecture

- **Write:** GraphQL `productSet` via `ShopifyProductUpsertFromErpService`. Partial flags: info / images / quantities / price / publish / channels.
- **When:** operator UI, PO workflow, artisan tag/shelf/department commands. **Not** a nightly full product push.
- **Read:** `shopify:sync products|collections|inventory_levels` → mirror tables. Inventory → ERP qty daily 03:15.
- **Metafields:** yes, on the same `productSet`.
- **New fields:** native (`seo { title, description }`, `vendor`) or new `ovs_*` metafield — same path.
- **Collections:** same Admin GraphQL client, different service (`ShopifyStorefrontPilotCollectionService`). Product upsert does **not** assign collections.

---

## 8. Recommended ownership

### A. ERP should own

- Core product facts (title, SKU, barcode, status, handle after first set)
- Inventory policy and **intended** on-hand (know the daily Shopify pull can fight this)
- Selling price (and deposit for store preorders)
- Manufacturer (schema brand) — map to Shopify Vendor
- Taxonomy + shelf tags + smart-collection **rules**
- Body HTML (already sourced from HLJ/Plamod/manual)
- SEO title + meta description **once columns exist**
- Image files + sort + (new) alt text
- Store-preorder commercial fields

### B. Shopify should own

- Theme / layout / merchandising UI
- Discounts, markets, checkout, customers
- Collection **images** and long-form collection storytelling **until** you add an ERP collection-content table
- One-off marketing landing pages that are not catalog shelves

### C. Either — recommend ERP

- URL handle (already ERP; keep Shopify from renaming except via ERP rename)
- Collection title/handle (already ERP catalogs)
- Collection SEO (add to ERP **before** you edit 50 collections in Admin, or Admin edits will be tribal knowledge)

---

## Naming traps (do not mix these up)

| ERP column | Looks like | Actually means |
| --- | --- | --- |
| `products.description` | Body / long description | **Product title** |
| `products.vendor` | Shopify Vendor / brand | **Supplier** (Plamod, Stedi, …) |
| `products.brand` | Brand / manufacturer | Legacy **franchise / IP** |
| `products.manufacturer` | Maker | **Who made the product** — correct source for schema Brand |

---

## Source references (internal)

- Product model: `app/Models/Product.php`
- Taxonomy fields: `app/Support/Products/ProductTaxonomyFields.php`
- ERP → Shopify push: `app/Services/Shopify/Admin/Write/ShopifyProductUpsertFromErpService.php`
- Taxonomy metafields: `app/Support/Shopify/ShopifyProductTaxonomyMetafields.php`
- Collection provision: `app/Services/Shopify/Admin/Write/ShopifyStorefrontPilotCollectionService.php`
- Handle / content export spec: `docs/requirements/handle-and-shopify-content-export.md`
- Theme schema: Dawn `{{ product | structured_data }}` in `ovs-shopify-theme/sections/main-product.liquid`
