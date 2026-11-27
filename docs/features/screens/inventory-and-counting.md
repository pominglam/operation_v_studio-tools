# Inventory check & counting

This area spans **four user experiences**:

1. **Admin — CSV-backed inventory checks** (`/inventory-check`, `/inventory-check/:id`)
2. **Admin — unified apply API** reused by employee sessions ( **`POST .../inventory-check/{uuid}/apply`** )
3. **Employee — barcode scan counting** (`/employee/inventory-count`)
4. **Admin — Sites** (`/inventory-sites`, `/inventory-sites/:id`) — qty at cafe/event sites plus drop-off/return history; Available unchanged

---

## 1) Inventory Check list (`/inventory-check`)

**Page:** `InventoryCheckPage.vue`

### Create / Import

- File input (CSV).
- Optional **Session note** text field (stored on **`inventory_check.notes`**, max 2000 chars).
- **`Import CSV`** posts **`multipart`** to **`POST /api/v1/products/import-inventory-check`** (fields: **`file`**, optional **`notes`**).
- Outcome banner shows **`inventory_check`** uuid, **`rows_parsed`**, **`matched`**, **`applied`**, **`unmatched`**, **`ambiguous`**, plus **`not_applied`** metrics and downloadable row buckets with reasons.
- Long Needs attention, Unmatched, and Ambiguous result buckets scroll independently with their column headers pinned.
- Direct link hops to **`/inventory-check/{uuid}`** detail.

### History table

Loads **`GET /api/v1/inventory-check`** (paginates `per_page=50` in UI defaults).

Shows counts per session (items/matched/unmatched/etc.) plus metadata timestamps and an editable **Note** column (**`PATCH /api/v1/inventory-check/{uuid}`** `{ notes }`).

The history grid uses a capped-height scroll pane with a sticky column header.

### Delete session

**`ConfirmDialog`** warns destructively → **`DELETE /api/v1/inventory-check/{uuid}`** (`200`). Aligns with **confirm-delete** practice.

📄 Canonical CSV semantics: **`docs/requirements/inventory-check.md`**.

---

## 2) Inventory Check detail (`/inventory-check/:id`)

**Page:** `InventoryCheckDetailPage.vue`

### Load & download originals

- Fetch **`GET /api/v1/inventory-check/{uuid}`** expanding **all line items**.
- Summary counts: **Rows** (`items`), **Units** (sum of line **`quantity_in_store`**), Matched / Applied / Unmatched / Ambiguous.
- **Session note** field at top of page; save with **`PATCH /api/v1/inventory-check/{uuid}`** `{ notes }`.
- **`Download CSV`** issues browser navigation **`GET /api/v1/inventory-check/{uuid}/download`**.

### Line review grid

Shows columns for handle/vendor/sku/type/names, then **Selling price**, **Qty in store**, **Available amount**, **Difference**, then notes. **Available amount** sits immediately after the counted **Qty in store**. Status chips (**matched / unmatched / ambiguous**) and **`applied`** flags stay on the session.
The line grid scrolls within a capped-height pane and keeps its column header visible.

Interactions:

| Action                                     | Endpoint                                                                                                                                                                                                                                                                                        |
| ------------------------------------------ | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Edit qty + product name drafts per row     | **`PATCH /api/v1/inventory-check/{uuid}/items/{lineId}`** `{ quantity, product_name }`                                                                                                                                                                                                          |
| Resolve red “No active product found” rows | In-page **`InventoryCheckResolveProductDialog`** (**Resolve**, red) searches **`GET /api/v1/products`**, assigns with **`POST /api/v1/inventory-check/{uuid}/items/{lineId}/assign-product`** `{ product_id }`, or creates through **`POST /api/v1/products`** before assigning the new product |
| Reassign matched / ambiguous rows          | Same dialog opened via **Reassign** (neutral) on any row while session **`workflow_state`** is not **`applied`**; backend assign endpoint replaces the linked product and refreshes row snapshots                                                                                               |
| **Apply session** dialog                   | **`POST /api/v1/inventory-check/{uuid}/apply`** `{ apply_quantity, apply_name, apply_quantity_mode ('overwrite'\|'increment'\|'reconcile'), zero_product_ids? (UUIDs, reconcile only), pull_shopify (default true), push_shopify (default true), progress_token? }` via **`InventoryCheckApplyService`**: optional Shopify pull → (reconcile) **`InventoryCheckReconcileService::zeroSelected`** → **`EmployeeInventoryCountService::applySessionQuantities`** (reconcile uses overwrite for scanned lines) → optional Shopify push (same pull/push stack as Sites; zeroed SKUs included). Progress after 5s: **`GET /api/v1/inventory-check/{uuid}/sync-progress/{token}`**. |
| **Reconcile preview**                      | **`GET /api/v1/inventory-check/{uuid}/reconcile-preview`** via **`InventoryCheckReconcileService::preview`**: distinct **canonical taxonomy mid-buckets** from matched non-issue lines (`InventoryReconcileTaxonomyScopeResolver`: grade families, product lines, workshop shelves, accessory kinds, departments — **not** legacy `type` / `main_type` / `brand`) → not-archived products with `available_qty > 0` in those scopes, excluding scanned products, agent-test SKUs, and **preorder-only** catalog rows (same as Products `store_preorder=exclude`: open store preorders, and closed shells never received on a PO). Response: `scopes` (labels; `types` alias), `candidates[]` (`id`, `sku`, `description`, `taxonomy_label`, `available_qty`), counts/units. |

**Apply quantities** opens a dialog (Shopify pull + push checkboxes default **on**). Toolbar: **Apply quantity** default on, **Apply name** default off, qty mode **Overwrite** / **Increment** / **Reconcile**. Reconcile loads the preview checklist (all candidates checked by default); operator unchecks false positives before **Apply & zero selected**.

Filters / search purely client-side: **applied / unmatched / ambiguous** subsets + textual search haystack assembled from row fields. Column headers (except **Actions**) sort the filtered rows in the browser. Text columns start A→Z; **Selling price**, **Qty in store**, **Available amount**, and **Difference** start high→low. Click again to reverse. Empty values stay at the bottom. The resolve dialog stays on `/inventory-check/:id`; successful assign/create refreshes the session data without clearing the page-level search/filter state.

### Export matched product IDs

Opens **`BulkExportDialog`** constrained to **`exportProductIds`** union of **`product_id` UUID references** extracted from matched lines—supports same export types described in **`screens/products.md`** (Shopify CSV, Shopify content prepare, rename→sync-progress auto export).

---

## 3) Employee inventory count (`/employee/inventory-count`)

**Page:** `EmployeeInventoryCountPage.vue` (**only nav link for employee role**)  
**State:** persists **`localStorage`** key **`employee_inventory_count_session_id`**.

### Session bootstrap

On mount **`ensureSession()`**:

1. If remembered UUID loads **`GET /api/v1/inventory-check/employee/sessions/{uuid}`** successfully → hydrate.
2. Else **`POST /api/v1/inventory-check/employee/sessions`** **`{ name: null }`** with role attribute defaulting from server meta → obtains new session payload (`201`).
3. Session metadata includes **`source: employee_scan`**, **`workflow_state`**, **`created_by_role`**, aggregates (**lines/units/issues**).

### Scan loop

Barcode textbox (auto-refocus post-scan) submits **`POST .../sessions/{uuid}/scan`** `{ barcode }` → returns refreshed session (**items**, match errors, thumbnails via **`GET product-assets/.../view`** behind the scenes).

**Visual affordances:**

- If latest scan resolves to **`unmatched`** with message containing **`No active product found`** → **full viewport + nav red styling** warns operator (`employeeInventoryScanNotFoundBg`).
- The **Scanned items** table keeps its column header below the sticky application navigation while the page scrolls through a long session.

### Quantity / label edits inline

Uses **`PATCH .../sessions/{uuid}/lines/{lineId}`** with optional **`quantity`** / **`product_name`** (422 if neither provided).

### Remove line / flag issue

- **`DELETE .../lines/{lineId}`**.
- **`POST .../flag-issue`** **`{ barcode, reason? }`**.

### New session confirmation

Ends current ephemeral session (**`window.confirm`**) → creates fresh session (**state memory cleared** afterward).

---

## 4) Sites (`/inventory-sites`)

**Pages:** `InventorySitesPage.vue`, `InventorySiteDetailPage.vue`  
**Spec:** **`docs/requirements/inventory-placements.md`**  
**UI label:** Sites (nav: Catalog → Sites). API paths `/api/v1/inventory-sites`. Internal tables still `inventory_placements*` plus `inventory_sites`. Old `/inventory-placements` SPA routes redirect to `/inventory-sites`.

### Create / list

- Form: **Name**, optional **Note** → **`POST /api/v1/inventory-sites`**. Creates the site and an open drop-off bucket.
- History: **`GET /api/v1/inventory-sites`** (product/unit counts still at the site). Sticky header scroll pane.
- Delete (**`ConfirmDialog`**) → **`DELETE /api/v1/inventory-sites/{uuid}`** reverses remaining hold deltas then removes the site.

### Detail — qty at site, drop-off / return

- Load **`GET /api/v1/inventory-sites/{uuid}`** (current product qty + applications).
- Header **Name / Note** → **`PATCH /api/v1/inventory-sites/{uuid}`**. Units-at-site counts stay read-only.
- Products table: SKU, product, **Qty**. **View these products** opens `/products` in a **new tab** with bulk `search_terms[]` (`filters_from=url`).
- Pick an inventory-check session + mode **drop_off** | **return** → **`POST .../apply-scan`** `{ inventory_check_id, mode, sync_shopify, progress_token? }`.
  - Drop-off increases qty at the site and **increases** `hold_qty`; Available unchanged.
  - Return reduces qty at the site and **decreases** hold.
  - Same inventory-check UUID can be applied only once (any site).
- **Sync Shopify after apply** checkbox (default **off**): when checked, pull first (hold before this scan), apply, then **batch-push** sellable via `inventorySetQuantities`. Standalone **Sync Shopify now** → **`POST .../sync-shopify`** (always pushes when clicked). Progress after 5s via **`GET .../sync-progress/{token}`**.
- Do **not** use inventory-check **Apply quantities** for site drop-offs.

---

## Closing notes — apply semantics divergence

Imported historical CSV (“admin inventory check”) may auto-apply some fields during **`import-inventory-check`** whereas review screen offers **explicit apply** bridging into session apply service—when changing code, reconcile:

- **`docs/requirements/inventory-check.md`** (CSV import baseline)
- Service implementations under **`EmployeeInventoryCountService`** (merged apply pathways)
- API tests **`InventoryCheck*`** + employee session specs
- Sites: **`docs/requirements/inventory-placements.md`** + **`product-hold-qty.md`**
