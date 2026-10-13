# PUBLIC DATA SAFETY AUDIT

**Date:** 2026-09-17  
**Scope:** Read-only. No code, schema, Shopify, sync jobs, or payloads were changed.  
**Question:** Which ERP fields are safe and semantically correct to expose on the public storefront?

> Follow-up implementation: [`publication-safety-foundation.md`](publication-safety-foundation.md). This audit remains the read-only pre-foundation snapshot.

---

## FINAL REPORT

**PUBLIC DATA SAFETY CHECKPOINT: NEEDS WORK**

| | |
| --- | --- |
| **Current accidental sensitive exposure found** | **No costs, margins, suppliers, PO numbers, hold qty, already-ordered, or customer data in the native push.** Residual risks: (1) Shopify Vendor still defaults to shop name (schema Brand = Operation V Studio). (2) Body HTML is unsanitized — competitor pages can carry outbound store URLs. (3) Image filenames include ERP asset IDs. (4) Some public SKUs encode a supplier prefix (`JS-…`). (5) `ovs_catalog.latest_po_received_date` is a PO-derived date shown as “arrived.” |
| **Fields currently safe** | Title (`products.description`), handle, barcode, catalog sell price, sellable inventory (after hold subtract), publish/archive status, taxonomy metafields, storefront tags (`mk:*` / `ts:*` / `misc:*` / `sp:store-preorder`), store-preorder customer offer fields (full price, deposit, remaining **balance**, close/ETA dates) |
| **Fields currently unsafe** | `products.vendor` (supplier), `latest_unit_cost` / `latest_landed_unit_cost`, hold/maintain/order/filled qty, `already_ordered_qty`, `plamod_sku`, `source_url`, PO identities, yen price, internal flags (`is_critical`, `is_urgent`, `is_ready`, shipment method), customer/order tables |
| **Fields requiring transformation** | `available_qty` − `hold_qty` → Shopify available; store-preorder deposit = % of sell price; body HTML (strip source/competitor URLs); `manufacturer` casing; image filename (drop asset id); SKUs with supplier prefixes (manual) |
| **Correct source for manufacturer/brand** | **`products.manufacturer`** = maker (schema Brand / Shopify Vendor). **`products.brand`** = legacy franchise/IP — do not use as Vendor |
| **Supplier field confirmed** | **`products.vendor`** = supplier (Plamod, Stedi, JS, AL, Other/multi). Never publish as Vendor/Brand |
| **Cost/margin fields exposed** | **No** |
| **Internal inventory fields exposed** | **No** (hold/maintain/already-ordered not sent; only sellable / cap) |
| **Customer/order data exposed** | **No** |
| **Metafield risks** | Taxonomy: public-safe. Store-preorder: public-safe (customer offer). `latest_po_received_date`: **conditional** (date-only, PO-derived, already on cards). `remaining` means leftover **dollars**, not leftover units |
| **Recommended public allowlist** | See §7 |
| **Never-publish list** | See §7 |
| **Recommended code safeguards** | Keep explicit maps; add an outbound allowlist test; sanitize body HTML; never serialize a model; never push `products.vendor` |
| **Safe to add new SEO sync fields** | **No** — not until the allowlist is the contract, body HTML is sanitized, and Vendor is mapped from **manufacturer** (not `vendor`) |

---

## 1. Field inventory (publish-relevant)

Legend: **A** public-safe · **B** internal-only · **C** public only after transformation · **D** needs manual review

### `products`

| Field | Class | Currently pushed? | Note |
| --- | --- | --- | --- |
| `description` | **A** | Yes — Shopify **title** | This is the product name, not the body |
| `sku` | **A** / **D** | Yes — variant SKU | Bandai JAN-style SKUs are fine. Some imported SKUs start with `JS-` / hashes — supplier-account shaped |
| `barcode` | **A** | Yes if non-empty | JAN/EAN/GTIN in one column |
| `handle` | **A** | Create only | Public URL slug |
| `manufacturer` | **A** | Metafield `ovs_taxonomy.manufacturer` only | Correct schema Brand. **Not** sent as Shopify Vendor today |
| `vendor` | **B** | **No** | **Supplier.** Must stay internal |
| `brand` | **C** | **No** | Legacy franchise/IP (`Mobile Suit Gundam`), not maker |
| `department` | **A** | Metafield + tags | model kits / tools / supplies / … |
| `franchise` | **A** | Metafield | e.g. Gundam |
| `product_line` | **A** | Metafield | Gunpla, MODEROID, Variable Infinity |
| `subline` | **A** | Metafield + tags | HGUC, Ver.Ka, … |
| `grade` | **A** | Metafield + tags | HG, MG, … |
| `series` | **A** | Metafield + tags | Seed Astray, Armored Core, … |
| `scale` | **A** | Metafield | `1/144` |
| `type` | **C** | Yes — Shopify `productType` | Legacy grade/line. Live junk: `HG` (ok), `KOTOBUKIYA`, `Others` |
| `main_type` | **B** | Not as a field; may appear in leftover Shopify tags as `model kit` | Classifier gate |
| `workshop_shelf` / `workshop_facets` / `accessory_kind` | **A** | Metafields + `ts:*` tags | T&S facets |
| `preferred_description_source` | **B** | No | Chooses which body row to copy |
| `published_on_shopify` / `archived_at` | **A** | Yes — status | ACTIVE / DRAFT / ARCHIVED |
| `available_qty` | **C** | Yes, after hold subtract | Public “in stock” |
| `hold_qty` | **B** | No | Subtracted only |
| `maintain_qty` / `order_qty` / `filled_qty` | **B** | No | Reorder / PO ops |
| `latest_unit_cost` / `latest_landed_unit_cost` / `extended` | **B** | No | Cost |
| `yen_price` | **B** | No | Supplier list yen |
| `bandai_launch_date` | **D** | No | Could be an unpublished launch; do not add without a policy |
| `latest_arrival` | **A** | Tag `latest arrival` | Merchandising |
| `is_ready` / `is_critical` / `is_urgent` / `is_discontinued` / `is_hazardous_shipment` / `shipment_method` | **B** | No | Ops |
| `uuid` / `id` | **B** | No on product | Asset **filename** still embeds asset `id` |

### `product_selling_prices`

| Field | Class | Pushed? |
| --- | --- | --- |
| `selling_price` | **A** | Yes — variant price (deposit on open store preorder) |
| `currency` | **A** | Implied CAD |

### `product_external_contents`

| Field | Class | Pushed? |
| --- | --- | --- |
| `description_html` | **C** | Yes — body | No URL strip. Live: 3 published bodies contain `http` (HLJ Bandai-correction links; one Gundam Hangar competitor href) |
| `title` | **B** | No (not Shopify title) |
| `source` / `source_url` | **B** | **No** | `source_url` is HLJ/Newtype/etc. PDP — must stay internal |

### `product_external_assets`

| Field | Class | Pushed? |
| --- | --- | --- |
| Image bytes / sort / `shopify_enabled` | **A** / **B** | Enabled images only |
| `filename` | **C** | Yes | `{title-slug}-01-{assetId}.png` — **internal asset id** |
| `origin_url` / `storage_path` / checksum | **B** | No |

### `store_preorders`

| Field | Class | Pushed? |
| --- | --- | --- |
| `selling_price_cad` | **A** | Metafield `price` + title suffix `(PO)` |
| Deposit / remaining **balance** / `deposit_percent` | **A** | Metafields; variant **price** = deposit |
| `window_ends_on` / `eta_date` / `status` / `close_mode` | **A** | Metafields + theme |
| Cap → inventory qty | **A** | Units for sale (unlimited if cap null) |
| `already_ordered_qty` | **B** | **No** |
| `plamod_sku` | **B** | **No** (ETA lookup only, server-side) |
| `product_id` | **B** | No |

Closed offers still get `ovs_store_preorder.*` and tag `sp:store-preorder` on the next info push (`forAnyProduct` / `existsForProductId` ignore status). That is storefront UI, not a supplier leak.

### Shopify mirror tables

Inbound cache (`gid`, handle, title, vendor, `payload_json`). **Not an outbound source.** Do not copy `shopify_products.vendor` back out.

### PO / purchasing

| Field | Class | Pushed? |
| --- | --- | --- |
| PO number, vendor on PO, line costs, notes | **B** | No |
| `po.received_date` (max) | **C** | Metafield `ovs_catalog.latest_po_received_date` | Date only; theme shows as arrival |

---

## 2. Sensitive data vs current Shopify payload

| Sensitive class | In native fields? | Tags? | Metafields? | Body? | Schema/JSON-LD? | Images? | Collection rules? |
| --- | --- | --- | --- | --- | --- | --- | --- |
| Supplier (`products.vendor`) | No | No | No | No | Shop name fills Brand instead | No | No |
| Supplier SKU / account | Sometimes **the public SKU** (`JS-…`) | No | No | No | SKU in schema | Filename is title+id | No |
| Cost / landed / margin / wholesale | **No** | No | No | No | No | No | No |
| PO identity / notes | No | No | Date only | No | No | No | No |
| Internal notes | No | No | No | No | No | No | No |
| Source URLs | No | No | No | **Possible** if copied into HTML | Description text | No | No |
| Hold / maintain / already-ordered | **No** | No | No | No | Availability only | No | No |
| Customer / orders | No | No | No | No | No | No | No |
| Preorder cap math | Inventory = cap, not already-ordered | `sp:store-preorder` | Offer $ / dates | No | Price = deposit | No | Tag rule |
| Unpublished launch (`bandai_launch_date`) | **Not sent** | No | No | No | No | No | No |
| Credentials / tokens | No | No | No | No | No | Signed image URL is short-lived | No |
| Internal DB ids | No on product | No | No | No | No | **Yes — asset id in filename** | No |

`buildProductSet()` never reads cost, `vendor`, hold, or PO rows except the received-date metafield.

---

## 3. Field semantics (confirmed from code + live rows)

| Field | True meaning | Evidence | Use for SEO? |
| --- | --- | --- | --- |
| `manufacturer` | Who made it | Derivation aliases: Bandai → Bandai Spirits, GSC → Good Smile Company. Live: `5060358` Bandai Spirits; `KOTO-VI031X` Kotobukiya; `snaa-yr-04-…` SNAA | **Yes → Shopify Vendor / schema Brand** |
| `vendor` | **Supplier** | Live: Plamod on Bandai/GSC/Koto; `Other/multi` on SNAA; Stedi on Stedi tools | **Never** |
| `brand` | Legacy **IP / franchise** | Live: `Mobile Suit Gundam` on Astray; `Armored Core` on Mirage | Franchise copy only — not Brand |
| `department` | Catalog department | `model kits`, `tools`, `supplies`, … | Yes (taxonomy, not Vendor) |
| `product_line` | Line | Gunpla, MODEROID, Variable Infinity, SNAA | Yes |
| `subline` | Sub-line | HGUC, Ver.Ka, … | Yes |
| `franchise` | IP umbrella | Gundam, Armored Core | Yes |
| `series` | Series | Gundam Seed Astray, Linebarrels of Iron | Yes |
| `grade` | Grade | HG, MG, … | Yes |
| `scale` | Scale | 1/144, 1/72, 1/100 | Yes |
| `barcode` | JAN/EAN/GTIN | `4573102603586` on Astray | Yes → variant barcode / GTIN |
| `sku` | Our listing SKU | Often Bandai item code; sometimes imported slug / `JS-` prefix | Yes as SKU; review ugly/supplier-shaped SKUs |

Casing hole: `GSC66819` stores manufacturer `GOOD SMILE COMPANY` (not `Good Smile Company`). Normalize before Vendor/schema.

---

## 4. Current Shopify payload (reconstructed, not executed)

From `ShopifyProductUpsertFromErpService::buildProductSet()` + live ERP rows. **Vendor is omitted in every case.**

### A. Bandai Spirits kit — `5060358` HG Astray Blue Frame

| Shopify | ERP source | Value |
| --- | --- | --- |
| title | `description` | HG 1/144 #13 Gundam Astray Blue Frame |
| vendor | *(not sent)* | Shopify keeps **Operation V Studio** |
| productType | `type` | `HG` |
| tags | classifier | `mk:dept:model-kits`, `mk:grade:hg`, `mk:line:gunpla`, `mk:series:…` (series slug) |
| body HTML | HLJ (`preferred=hlj`) | HLJ kit blurb — this SKU has no `http` |
| barcode | `barcode` | `4573102603586` |
| price | selling price | `12.09` landed is **not** sent; sell price from `product_selling_prices` |
| inventory | sellable | `0` (available 0 − hold 0) |
| metafields | taxonomy + maybe arrival date | manufacturer `Bandai Spirits`, franchise Gundam, line Gunpla, grade HG, series, scale 1/144 |
| images | assets | `hg-1144-…-01-{id}.png`, alt = title |
| status | published / not archived | ACTIVE |

Cost `latest_unit_cost` 10.13 / landed 12.09: **not in payload.** Supplier Plamod: **not in payload.**

### B. Good Smile — `GSC66819` MODEROID Vardant (**open store preorder**)

| Shopify | Value |
| --- | --- |
| title | `MODEROID Vardant (PO)` |
| vendor | not sent |
| productType | **`Pre-order`** (override) |
| tags | **`sp:store-preorder` only** (open-offer short-circuit) |
| body | Plamod HTML (preferred `plamod`) |
| barcode | `4580828668195` |
| price | **deposit** 20% of 107.99 → **21.60** |
| inventory | untracked / CONTINUE (no cap) |
| metafields | taxonomy (manufacturer `GOOD SMILE COMPANY`) + `ovs_store_preorder` price 107.99, deposit 21.60, remaining 86.39, deposit_percent 20, status open, close_mode window, dates |
| status | ACTIVE |

Supplier Plamod not sent. `plamod_sku` not sent.

### C. Kotobukiya — `KOTO-VI031X` Mirage C01-GAEA

| Shopify | Value |
| --- | --- |
| title | MIRAGE C01-GAEA |
| vendor | not sent |
| productType | **`KOTOBUKIYA`** (legacy `type` — ugly, not secret) |
| tags | model-kit tags; grade/type slug may be `kotobukiya` |
| body | HLJ empty → **newest competitor HTML** (Newtype / Gundam Hangar / …). Hangar bodies elsewhere have **competitor `<a href>`** |
| barcode | `4934054057047` |
| price | 66.99 |
| inventory | 0 |
| metafields | manufacturer Kotobukiya, franchise Armored Core, line Variable Infinity, scale 1/72 |

### D. SNAA — `snaa-yr-04-fire-lord-special-color`

| Shopify | Value |
| --- | --- |
| title | SNAA Fire Lord special color |
| vendor | not sent |
| productType | **`Others`** |
| tags | `mk:dept:model-kits`, `mk:line:snaa`, grade/type slug `others` |
| body | preferred `other` (manual) |
| barcode | empty |
| price | 119.99 |
| metafields | manufacturer SNAA, line SNAA, scale 1/100 |

Supplier `Other/multi` not sent. No barcode.

### E. Tool/supply — `MS-JD3B` Stedi sanding plate

| Shopify | Value |
| --- | --- |
| title | Aluminum Sanding Plate (Blue) 3 different size |
| vendor | not sent (manufacturer **Stedi** is the correct public brand) |
| productType | `SANDING` |
| tags | `ts:dept:sanding` + grit/type tags |
| body | `other` HTML |
| barcode | `6975400112223` |
| price | catalog sell |
| inventory | sellable = 3 − 0 = **3** (hold not sent) |
| metafields | manufacturer Stedi, workshop_shelf Sanding, department supplies |

Here `vendor` and `manufacturer` are both Stedi — still treat `vendor` as supplier column.

### F. Add-offer preorder — Wave Laevatein (`OVS-wave-…`)

| Shopify | Value |
| --- | --- |
| title | … `(PO)` |
| vendor | not sent; **manufacturer NULL** — cannot fill Brand until taxonomy exists |
| productType | Pre-order |
| tags | `sp:store-preorder` |
| price | 20% of 199.99 → 40.00 |
| metafields | offer $ / dates; little/no taxonomy |
| inventory | unlimited (cap null) |

---

## 5. Metafield safety

| namespace.key | ERP source | Example | Public-safe | Theme renders? | Google/schema? | Keep exposed? |
| --- | --- | --- | --- | --- | --- | --- |
| `ovs_taxonomy.department` | `products.department` | `model kits` | **Yes** | Filters/nav via tags more than PDP | Not in Dawn JSON-LD | Yes |
| `ovs_taxonomy.manufacturer` | `products.manufacturer` | `Bandai Spirits` | **Yes** | Not as Brand today | Not in JSON-LD (Vendor is) | Yes |
| `ovs_taxonomy.franchise` | franchise | `Gundam` | **Yes** | Indirect | No | Yes |
| `ovs_taxonomy.product_line` | product_line | `Gunpla` | **Yes** | Indirect | No | Yes |
| `ovs_taxonomy.subline` | subline | — | **Yes** | Tags | No | Yes |
| `ovs_taxonomy.grade` | grade | `HG` | **Yes** | Tags | No | Yes |
| `ovs_taxonomy.series` | series | `Gundam Seed Astray` | **Yes** | Tags | No | Yes |
| `ovs_taxonomy.scale` | scale | `1/144` | **Yes** | No | No | Yes |
| `ovs_taxonomy.workshop_shelf` | workshop_shelf | `Sanding` | **Yes** | T&S | No | Yes |
| `ovs_taxonomy.workshop_facets` | JSON facets | cut_style, grit | **Yes** | T&S filters | No | Yes |
| `ovs_taxonomy.accessory_kind` | accessory_kind | `option_parts` | **Yes** | Tags | No | Yes |
| `ovs_catalog.latest_po_received_date` | max `purchase_orders.received_date` | `2026-08-12` | **Conditional** | Cards / “arrived” | Not in JSON-LD; visible in HTML | Keep as **date only**. Never add PO# / vendor / cost |
| `ovs_store_preorder.price` | offer sell $ | `107.99` | **Yes** | PDP / cards | Price in schema is **deposit** | Yes |
| `ovs_store_preorder.deposit` | computed | `21.60` | **Yes** | Yes | Variant price | Yes |
| `ovs_store_preorder.remaining` | full − deposit **CAD** | `86.39` | **Yes** | PDP remaining **balance** | No | Yes — do not confuse with units |
| `ovs_store_preorder.deposit_percent` | offer % | `20` | **Yes** | Indirect | No | Yes |
| `ovs_store_preorder.closes_on` / `eta_on` | dates | `2026-09-28` | **Yes** | Yes | No | Yes |
| `ovs_store_preorder.status` / `close_mode` | offer | `open` / `window` | **Yes** | Closed badge / until-sold | No | Yes |

No metafield definition provisioning was found in ERP; the theme already reads these, so they are storefront-visible.

Dawn `{{ product | structured_data }}` uses native **Vendor** as Brand — not `ovs_taxonomy.manufacturer`.

---

## 6. SEO field proposal (safe sources)

| Destination | ERP source | Internal data? |
| --- | --- | --- |
| Shopify Vendor / schema Brand | **`products.manufacturer`** (normalized display name) | No supplier/cost. Do **not** use `vendor` or `brand` |
| SEO title | **New column** `seo_title`, fallback `products.description` | Must not auto-fill from supplier titles (`product_external_contents.title`) without review |
| Meta description | **New column** `meta_description`, fallback **sanitized** first ~155 chars of body | Body may contain competitor URLs until sanitized |
| Image alt | **New** `product_external_assets.alt_text`, fallback title | Do not use `origin_url` or supplier filenames |
| GTIN / barcode | **`products.barcode`** when it looks like GTIN-13/8/12 | SKU is not always a GTIN (`snaa-yr-04-…`) |
| Taxonomy metafields | Existing canonical columns | Already public-safe; keep |

---

## 7. Publication allowlist

### PUBLIC PRODUCT ALLOWLIST

- `products.description` → Shopify title (store preorder may append ` (PO)`)
- `products.manufacturer` → Shopify Vendor / schema Brand *(not wired today)*
- `products.sku` → variant SKU
- `products.barcode` → variant barcode (when present)
- `products.handle` → Shopify handle (create / explicit rename)
- `products.type` → productType *(prefer a cleaned public type later; open preorder → `Pre-order`)*
- `products.published_on_shopify` + `archived_at` → status
- `product_selling_prices.selling_price` → variant price *(open preorder → deposit)*
- sellable qty (`available_qty` − `hold_qty`) → inventory available
- `product_external_contents.description_html` (chosen source) → body **after URL/source strip**
- Shopify-enabled `product_external_assets` images → media (alt = title until alt column exists)
- Canonical taxonomy → `ovs_taxonomy.*` metafields + `mk:*` / `ts:*` / `misc:*` tags
- `latest_arrival` → tag `latest arrival`
- Store-preorder **customer** fields → `ovs_store_preorder.{price,deposit,remaining,deposit_percent,closes_on,eta_on,status,close_mode}` + tag `sp:store-preorder`
- `ovs_catalog.latest_po_received_date` → arrival date only

### NEVER PUBLISH

- `products.vendor` (supplier)
- `products.brand` as Vendor/Brand (it is franchise)
- `latest_unit_cost`, `latest_landed_unit_cost`, `extended`, `yen_price`
- `hold_qty`, `maintain_qty`, `order_qty`, `filled_qty`
- `already_ordered_qty`, `plamod_sku`
- Purchase orders: numbers, supplier, line costs, notes, shipment method
- `product_external_contents.source` / `source_url`
- Competitor / HLJ / Plamod URLs inside body HTML
- `preferred_description_source`
- `is_ready`, `is_critical`, `is_urgent`, `is_discontinued`, `is_hazardous_shipment`, `shipment_method`
- `bandai_launch_date` until there is a “public release date” policy
- Product / verification / research UUIDs and numeric ids (including **asset id in image filenames**)
- Customers, orders, staff, OAuth tokens, webhook secrets
- Any generic dump of `payload_json`, models, or “all metafields”

---

## 8. Defensive design

**Today:** outbound mapping is **already explicit** (`buildProductSet` lists title, descriptionHtml, productType, tags, metafields, status, files, sku, barcode, price, quantities). There is **no** `toArray()` / serialize-model-to-Shopify.

**Gaps:**

1. No machine-checked allowlist — a new metafield helper can ship unnoticed.
2. Body HTML is whitespace-normalized only — no allowlist of hosts, no strip of `source_url`.
3. Nothing prevents someone from mapping `products.vendor` → Vendor because the column is named vendor.
4. Image filename includes `{assetId}`.
5. Open preorder tag short-circuit drops taxonomy tags (quality, not secrecy).

**Recommend before any new SEO sync:**

- One `ShopifyPublicProductPayload` (or equivalent) with **named** fields only.
- PHPUnit/Pest: fixture product with Plamod vendor, $10 cost, hold 2, `source_url=https://plamod…` → assert payload has **no** `Plamod`, **no** `10.00` cost, **no** `plamod.` host, inventory = available−hold, vendor = manufacturer.
- Fail the test if `productSet` keys or metafield keys are not in the allowlist.
- Sanitize body: drop `http(s)` links to hlj.com, plamod, competitor hosts; keep Bandai official links if desired.
- Normalize `manufacturer` through the existing alias table before Vendor.
- Do not add SEO fields until that contract exists.

---

## Source references

- `app/Services/Shopify/Admin/Write/ShopifyProductUpsertFromErpService.php`
- `app/Services/Shopify/Admin/Write/ShopifyProductPushTagsResolver.php`
- `app/Services/Products/ShopifyContentExportService.php`
- `app/Support/Shopify/ShopifyProductTaxonomyMetafields.php`
- `app/Support/Shopify/ShopifyProductCatalogMetafields.php`
- `app/Services/StorePreorders/StorePreorderShopifyPushOverride.php`
- `app/Support/Products/ProductHoldQty.php`
- `app/Services/Products/ProductLatestPoReceivedDateResolver.php`
- Theme: `sections/main-product.liquid` (`structured_data`), `ovs-store-preorder-*.liquid`, `ovs-catalog.latest_po_received_date`
