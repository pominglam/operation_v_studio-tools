# Reports hub

**Route:** `/reports/*`  
**Layout:** `resources/js/pages/ReportsLayoutPage.vue`  
**Nav:** **Reports** (admin only)

## Purpose

Central hub for operational reports. The left sidebar lists available reports; the main panel renders the active report via nested routes.

## Reports

| Report             | Route                             | Page                                | API                                          |
| ------------------ | --------------------------------- | ----------------------------------- | -------------------------------------------- |
| Staff orders       | `/reports/staff-orders`           | `StaffOrdersReportPage.vue`         | `GET /api/v1/reports/staff-orders`           |
| Inventory by type  | `/reports/inventory-by-main-type` | `InventoryByMainTypeReportPage.vue` | `GET /api/v1/reports/inventory-by-main-type` |
| Customer retention | `/reports/customer-retention`     | `CustomerRetentionReportPage.vue`   | `GET /api/v1/reports/customer-retention`     |
| Taxonomy census    | `/reports/taxonomy-census`        | `TaxonomyCensusReportPage.vue`      | `GET /api/v1/reports/taxonomy-census`        |

`/reports` redirects to **Staff orders** (default).

**Taxonomy census** is read-only analytics on canonical product fields only (`department`, `manufacturer`, `franchise`, `product_line`, `subline`, `grade`, `series`, `scale`, `workshop_shelf`, `accessory_kind`, plus `workshop_facets` breakdown). It does not use `vendor`, `main_type`, legacy `type`, or legacy `brand`. Count definitions: **ACTIVE** = `archived_at IS NULL`; **PUBLISHED** = active + `published_on_shopify`; **IN STOCK** = published + `available_qty > 0`; **PREORDER** = published + open `store_preorders`. Value tables link to **Products** with matching canonical filters. Refresh recomputes from live DB.

## Inventory by type

On-hand inventory grouped like the storefront mega menu (Model kits / Tools & Supplies / Miscellaneous), not raw ERP department. Active products only. **Canonical taxonomy only** (`department`, `product_line`, `workshop_shelf`, `grade`, `subline`, `series`, `accessory_kind`). Does **not** group or place by legacy `type` / `main_type` / `brand` (see `ProductTaxonomyFields` + `docs/requirements/product-taxonomy-and-verification.md`).

| Group               | Column                | Meaning                                                                                                                                                          |
| ------------------- | --------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| —                   | **Category**          | Mega-menu shelf (grade / series / T&S job+shelf / collectible)                                                                                                   |
| —                   | **Catalog SKUs**      | All active ERP products in that type                                                                                                                             |
| **Received / sold** | Received              | Lifetime `qty_received` on PO lines where PO has a **received date** (Products **Total ordered**)                                                                |
| **Received / sold** | Rec. cost             | `received × latest_landed_unit_cost` where landed cost exists                                                                                                    |
| **Received / sold** | Sold                  | Per-SKU `received − available_qty`, summed by type (Products **Total sold**)                                                                                     |
| **Received / sold** | Sold cost             | `sold × latest_landed_unit_cost` where landed cost exists                                                                                                        |
| **Received / sold** | Sold rev              | Shopify `discounted_total_shop_amount` (price charged on each order line) **plus** applied inventory-scan overwrite removals (`−difference × selling_price_snapshot` on `inventory_check_items` where `applied=1` and `difference < 0`). Cancelled/voided orders excluded. Apply mode is not stored historically; overwrite is the default (reconcile maps scanned lines to overwrite). Order-line backfill: `php artisan shopify:orders-backfill-line-amounts` |
| **Received / sold** | Sold %                | `sold ÷ received` (1 decimal). Em dash when received is 0                                                                                                        |
| **Received / sold** | Sold % excl. 28d      | Mature sell-through: receipts with `received_date` in the last **28 days** are excluded. On-hand is attributed to newest receipts first so new stock does not drag the rate. Em dash when mature received is 0 |
| **On hand**         | SKUs                  | Unique SKUs with `available_qty > 0`                                                                                                                             |
| **On hand**         | Units                 | Sum of `available_qty` for on-hand rows                                                                                                                          |
| **On hand**         | Value (CAD)           | Sum of `available_qty × latest_landed_unit_cost` where landed cost exists                                                                                        |
| **On hand**         | Missing landed        | On-hand SKUs with no `latest_landed_unit_cost` (excluded from Value)                                                                                             |
| **Not arrived**     | SKUs                  | Unique active SKUs with not-arrived PO qty &gt; 0 (includes draft POs)                                                                                           |
| **Not arrived**     | Units                 | Sum of open PO `max(0, ordered − applied)` qty; includes draft POs                                                                                               |
| **Not arrived**     | Value (CAD)           | Sum of `not_arrived × latest_landed_unit_cost` where landed cost exists                                                                                          |

The table uses a **two-row header**: **Category** and **Catalog SKUs**, then group labels (**Received / sold**, **On hand**, **Not arrived**) with sub-columns under each.
The hierarchy scrolls within a capped-height pane; both header rows remain pinned.

Tree (top sections start expanded; grade / job rows expand on click). Same classification as the storefront mega menu, using **canonical fields only**:

1. **Model kits** — Shop by `grade` (EG / HG / RG / PG expand by `series`; SD by canonical `subline`; MG family by `grade`/`subline` Ver.Ka/MGEX/MGSD), Option parts / Action bases via `product_line` + `accessory_kind`, then leftover `product_line` / `series` buckets (30 Minutes, Pokémon, Kotobukiya, Keroro, SNAA, …). No legacy `type` fallbacks (no HGUC→“Universal Century” leaf from Bandai line codes).
2. **Tools & Supplies** — Building / Detailing / Painting / Customization → `workshop_shelf` (Nippers & knives, Cutting mats, Sanding, Markers, Paints, Scratch-building, …)
3. **Miscellaneous** — Keychains, CCS Toys, then leftover collectibles by `product_line`
4. **Other** — unset department

A third level is omitted when a mid-group has only one leaf.

**Sticky headers:** the two-row column header stays pinned to the top of the viewport while scrolling the report table.

**Scope:** active (non-archived) products only, using the same **store-preorder exclude** rules as the Products grid default (hide open offers and closed shells never received on a PO). On-hand columns use `available_qty` — **`not_arrived`** PO quantities are **not** included in on-hand counts.

**Backend:** `InventoryByMainTypeReportService` aggregates `products` by `department`, `product_line`, `workshop_shelf`, `grade`, `subline`, `series`, and `accessory_kind` where `archived_at` is null, via `StorePreorderCatalogExclusion`. **Not arrived** uses `ProductNotArrivedQtyService::sqlExpressionForProductsGrid()` — the same SQL path as the Products grid default (`not_arrived_include_draft_orders` omitted → include drafts).

**Refresh:** page **Refresh** button re-fetches the API.

**Drill-down:** unique SKU count columns link to **Products** in a new tab when the count is &gt; 0. Query uses `filters_from=url` + `archived=active` (Products keeps its default store-preorder hide, matching the report). Builder: `buildInventoryByMainTypeProductsUrl()`. Tree nodes pass **`departments[]`** plus **`product_lines[]`**, **`workshop_shelves[]`**, **`grades[]`**, **`sublines[]`**, and **`series_values[]`** for that node. Products hydrates those via `parseProductsUrlFilterState` → `selectedDepartments` / `selectedGrades` / `selectedSublines` / `selectedSeries`.

| Column           | Products query                                                    |
| ---------------- | ----------------------------------------------------------------- |
| Catalog SKUs     | `departments[]` + child taxonomy filter                           |
| SKUs on hand     | same + `available_min=1`                                          |
| Missing landed   | same + `available_min=1` + `missing_landed_cost=1`                |
| Not arrived SKUs | same + `not_arrived_min=1` + `not_arrived_include_draft_orders=1` |
| Footer totals    | same slice filters without department or child taxonomy           |

Unset department / series rows use `__empty__` tokens. Quantity and dollar columns are not linked. **Received / sold** columns are unit counts only (no Products drill-down in v1).

## Customer retention

Identified Shopify people (GID / email / phone merge) with month-by-month New (acquisition) vs returning (table + Chart.js buyers/revenue chart), New / Repeat / Loyal, AOV, store-rhythm cadence, own-pace 2×-gap (comparison), and store-quintile RFM. See [customer-retention.md](customer-retention.md).

## Related docs

- [staff-orders-report.md](staff-orders-report.md) — staff/channel monthly table details
- [customer-retention.md](customer-retention.md) — identified people + RFM
