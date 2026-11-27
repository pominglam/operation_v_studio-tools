# Maintenance (`/maintenance`)

**Page:** `resources/js/pages/MaintenancePage.vue` (~1400 LOC — treat sections as isolated “cards”).

**Storefront search resolver** (Maintenance card): pick **legacy v2** / **taxonomy v3** / **shopify_native**; **Compare regression** (`POST /api/v1/maintenance/storefront-search-resolver/compare`); **Apply to storefront** runs full alias + lexicon + `ovs-search-runtime-config.js` publish. Persisted in maintenance notes key `storefront_search_resolver`. Spec: [storefront-search-algorithm-v3.md](../../requirements/storefront-search-algorithm-v3.md).

**Shared UI:** **`ConfirmDialog`** gates each destructive/long-running mutation.

Persisted prefs key: **`page_state:maintenance`** hydrating multi-select **`selectedTypes` / `selectedVendors` / site keys / recrawl status toggles**.

---

## Scheduled tasks (cron)

Read-only table at the top of **`/maintenance`**: every Laravel scheduler entry from **`routes/console.php`**, plus **host-orchestrated DB backup** when **`DB_BACKUP_HOST_ORCHESTRATOR=true`**.

| Action | Endpoint |
| --- | --- |
| List frequency, on/off, last/next run | **`GET /api/v1/maintenance/scheduled-tasks`** |

**On/off:** `enabled` reflects config gates (e.g. **`SHOPIFY_MEDIA_HEALTH_HOURLY_ENABLED`**, **`DB_BACKUP_SCHEDULE_ENABLED`** / host orchestrator). **Last run** is recorded on each **`ScheduledTaskFinished`** / **`ScheduledTaskFailed`** event (cache); older runs may backfill from logs or sync/backup rows where implemented.

**Refresh** reloads the table; timezone is **`America/Toronto`** (scheduler container).

---

## External crawl rate limit

- Loads **`GET /api/v1/maintenance/external-rate-limit`** → displays/edits **`externalHitsPerMinute`** integer.
- Saves via **`PUT /api/v1/maintenance/external-rate-limit`** with busy + toast style inline messages (**`externalHitsMessage|Error`**).

Purpose: coarse throttle for scripted crawlers honoring ops safety (see **`ExternalRateLimitService`** backend).

---

## Shopify sync & demand

**Card on Maintenance** + **`/shopify/webhooks`** log browser (`ShopifyWebhookLogsPage.vue`).

| Action                                                     | Endpoint                                                                                                                                                                                                                                                                                                                                                                                                                                              |
| ---------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Read sync health + reconcile interval                      | **`GET /api/v1/shopify/settings`**                                                                                                                                                                                                                                                                                                                                                                                                                    |
| Save reconcile interval (minutes, default 30, min 15)      | **`PUT /api/v1/shopify/settings`** `{ order_reconcile_interval_minutes }` (legacy `{ order_reconcile_interval_hours }` still accepted)                                                                                                                                                                                                                                                                                                                |
| List webhook logs (paginated, filters)                     | **`GET /api/v1/shopify/webhook-logs`**. The log table header stays pinned inside its scroll pane.                                                                                                                                                                                                                                                                                                                                                     |
| Webhook log detail + payload                               | **`GET /api/v1/shopify/webhook-logs/{id}`**                                                                                                                                                                                                                                                                                                                                                                                                           |
| Repull all historical orders (queued)                      | **`POST /api/v1/shopify/orders/historical-backfill`** — requires Shopify **`read_all_orders`** scope (with `read_orders` or `write_orders`); without it Shopify only returns ~60 days. Re-OAuth at **`/shopify/oauth/install`** after adding the scope. Sync log **`counts_json.oldest_order_created_at`** confirms how far back the pull reached. Also writes **`customer_gid` / `customer_email` / `customer_phone`** on each `shopify_orders` row. |
| Rebuild demand rollups (queued)                            | **`POST /api/v1/shopify/demand/rebuild-rollups`**                                                                                                                                                                                                                                                                                                                                                                                                     |
| Pull Shopify inventory → `products.available_qty` (queued) | **`POST /api/v1/shopify/inventory/pull-to-products`** — same job as CLI **`shopify:inventory-pull-to-products`** (daily **03:15** America/Toronto). Manual button still queues it on demand.                                                                                                                                                                                                                                                          |

**Status panel (persistent):** The page reloads **`GET /api/v1/shopify/settings`** automatically every **5 seconds** while the browser tab is visible; **Refresh status** remains available for an immediate manual refresh. Background failures preserve the last displayed snapshot instead of clearing the table. Response includes order sync timestamps, next reconcile due, last webhook, and a **`tasks[]`** table (reconcile, historical backfill, demand rebuild, inventory pull) with **`status`** (`never` / `queued` / `running` / `completed` / `failed`), last finished time, counts, and errors. Dispatching a maintenance action writes a **`shopify_sync_logs`** row with **`status=queued`** immediately (survives page refresh); the queue worker promotes it to **`running`** then **`completed`** / **`failed`**. A log row in **`running`** takes precedence over a reserved row still present in **`jobs`**. Inventory pull clamps negative Shopify available quantities to **`0`** before writing **`products.available_qty`** (unsigned column; also enforced on **`Product`** save). Inventory levels are fetched in GraphQL **`nodes(ids:)`** batches (default **200** items per request, `SHOPIFY_INVENTORY_ITEM_BATCH_SIZE`, hard cap **250**) instead of one Admin API call per SKU. Only **`ACTIVE`** Shopify catalog variants contribute inventory (**`ARCHIVED`** / **`DRAFT`** mirror rows are ignored); order line history is unchanged. Demand rollups exclude **cancelled** Shopify orders (**`cancelled_at`** set or financial status **`VOIDED`**); run **Rebuild demand rollups** after deploying this logic so existing counts drop cancelled lines. **After pulling new PHP code locally, restart the `queue` compose service** so long-running `queue:work` reloads changes (otherwise maintenance jobs may run stale bytecode until `--max-time` restart).

**Scheduler:** Docker service **`scheduler`** runs `schedule:work`; every minute checks whether order reconcile is due (interval from settings). Inventory pull runs daily at **03:15** America/Toronto (`shopify:inventory-pull-to-products`, before the MK index rebuild at 03:45) and skips if a pull is already queued or running. **Queue** worker processes Shopify jobs on **`default`**.

### Shopify product media health (failed image processing)

When bulk PO push succeeds but Shopify async image fetches fail (e.g. tunnel **429**), Admin shows **Media processing failed**.

| Command | Purpose |
| --- | --- |
| **`shopify:media-repair-from-logs`** | **Hourly** (scheduler): tail recent `laravel.log` / `shopify.log` for media push failures → queue up to **`SHOPIFY_MEDIA_HEALTH_HOURLY_REPAIR_CAP`** images-only repushes (default **25**). |
| **`shopify:media-health-daily`** | **Daily** at **`SHOPIFY_MEDIA_HEALTH_DAILY_TIME`** (default **04:30** America/Toronto): full-catalog GraphQL media count vs ERP Shopify-enabled images; when `ready < expected` (or failed media), queue **images-only replace** up to **`SHOPIFY_MEDIA_HEALTH_DAILY_REPAIR_CAP`** (default **100**), respecting repair cooldown. Logs `sku / expected / ready` on the `shopify` channel. |
| **`shopify:media-health-check --full-catalog`** | Manual audit: GraphQL media status for every ERP product with a handle + Shopify-enabled images (~**7 min** for ~1.3k SKUs). |
| **`shopify:media-health-check --full-catalog --repair --ignore-cooldown`** | Audit + queue **images-only** repair for all flagged SKUs (uncapped / ignore cooldown; shows on Sync Progress as **`push_selected_products_shopify`**). |
| **Maintenance UI** | **Run media health full catalog scan** (Shopify sync & demand card) → **`POST /api/v1/shopify/media-health/catalog-scan`** queues **`RunShopifyMediaHealthCatalogScanJob`** (~7 min GraphQL scan, then images-only repairs with no daily cap / ignore cooldown). Status row **Media health full catalog scan** in the sync status table; repair batch on **Sync Progress**. |

Env: **`SHOPIFY_MEDIA_HEALTH_*`** in `.env.example` (`HOURLY_ENABLED`, `DAILY_ENABLED`, `DAILY_TIME`, caps, cooldown). Repairs use the **`shopify`** queue (same as **`PushSelectedProductToShopifyJob`**). Tunnel must be up for image fetches to succeed. Only SKUs with **ERP Shopify-enabled images** are candidates (products with zero ERP images are skipped).

---

## Model kit storefront index cache

ERP rebuilds one compact JSON catalog and upserts it into the Shopify theme snippet `snippets/ovs-model-kit-index-cache.liquid` (live Rise + AI Dev by default). Collection pages embed `#ovs-mk-index-cache`; theme JS hydrates the full MK index from that file and synthesizes filter cards so the next visitor does not wait on sequential Shopify section fetches. Rebuild resolves card images from Shopify mirror `payload_json.featuredImage` (and Admin GraphQL backfill when the mirror is skinny), then stores CDN-relative filenames under a shared `b` base so the snippet stays under Shopify’s 256 KB Liquid limit.

**Image health loop (cron + poke job):** after each write, ERP checks image coverage. If the index is empty, mostly blank, or still missing images that the Shopify mirror already has, it rebuilds again (fix). Stops at **`SHOPIFY_MK_INDEX_HEALTH_MAX_ATTEMPTS`** (default **5**). If still unhealthy after that, emails **System admin alerts** (`/maintenance` → `system.admin_notify_emails`) and the command/job fails. Tiny residues where Shopify itself has no featured image are treated as OK (unfixable).

Compact purchase flags per row: **`a`** = ERP sellable (in stock), **`pc`** = store preorder actually closed (status or past close date), **`op`** = open store preorder. Open preorders with 0 ERP qty stay `pc=0` / `op=1` so filtered hubs do not treat them as date-closed. Synthesized filter cards still render Dawn listing CTAs from those flags (**Add to cart** / **Sold out** / **Pre-order** / **Preorder full** / **Preorder closed**) after hydrating the Shopify variant id from `/products/{handle}.js`. Homepage featured / latest-arrival cards do **not** show those buttons (see [listing CTAs](../../requirements/model-kit-collection-filters.md#listing-ctas)).

| Trigger                                         | Behavior                                                                                                                                                                                                                                                                                                                                                           |
| ----------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Successful Shopify **model-kit** product upsert | After ERP is already on Shopify, marks the cache dirty and queues **`RebuildModelKitStorefrontIndexJob`** (unique on the `shopify` queue, 8s delay). The job **recreates the whole file**, not a per-SKU patch, then runs the image health loop. Bursts coalesce. T&S / other department upserts do not poke. ERP-only saves do not poke — the storefront would still show the old Shopify product. |
| Nightly                                         | Inventory pull at 03:15 (`shopify:inventory-pull-to-products`), then **`php artisan storefront:model-kit-index-rebuild`** at 03:45 America/Toronto (rebuild + image health loop, max 5 attempts, email on exhaust).                                                                                                                                              |
| Manual                                          | Same artisan command.                                                                                                                                                                                                                                                                                                                                              |

Disable in tests via `SHOPIFY_MK_INDEX_REBUILD_ENABLED=false`. Theme git keeps an empty stub; do not overwrite the live generated file with the stub.

---

## Model kit collection filter manifest

Regenerates theme + docs artifacts from **`ModelKitShelfCatalog`** when shelves or filter profiles change.

| Action                                   | Endpoint                                                            |
| ---------------------------------------- | ------------------------------------------------------------------- |
| Regenerate manifest (typically &lt; 1 s) | **`POST /api/v1/maintenance/model-kit-collection-filter-manifest`** |

Writes:

- `ovs-shopify-theme/docs/model-kit-collection-filters.json`
- `ovs-shopify-theme/snippets/ovs-model-kit-filter-handles.liquid`
- `ovs-shopify-theme/snippets/ovs-model-kit-filter-profile.liquid`
- `ovs-shopify-theme/assets/ovs-model-kit-collection-filters-handles.js`
- `docs/requirements/model-kit-collection-filters.md`

Requires **`OVS_SHOPIFY_THEME_PATH`** (or sibling `../ovs-shopify-theme`). Does **not** push to Shopify — push theme files to AI Dev separately.

CLI equivalent: **`php artisan storefront:model-kit-collection-filter-manifest-generate`**.

**Products demand UI:** **`4 wk sold`** column on Products; click opens **`ProductDemandDetailDialog`** → **`GET /api/v1/products/{uuid}/demand`**.

---

## External access controls

Panels:

| Sub-feature                                                                                      | Endpoint(s)                                                                                     |
| ------------------------------------------------------------------------------------------------ | ----------------------------------------------------------------------------------------------- |
| Master enable + passwordConfigured flags                                                         | **`GET/PUT /api/v1/maintenance/external-access`**                                               |
| Operational Cloudflare **`trycloudflare`** tunnel bridging app for Shopify images / remote demos | Auxiliary service fields returned on GET (**`tunnel_url`**, **`running`**, reachability probes) |

**Start / Refresh tunnel** respects `canStartExternalAccessTunnel` computed guard (won’t spam if lacking configured password—even if weird states arise).

📎 Aligns behaviorally with **employee/admin role gating** outlined in **`shared/roles-and-access.md`**.

---

## System admin alerts

Admin-only emails for ERP system issues (Plamod stock watch check timeouts/exceptions, and future system alerts). Defaults to `poming.lam@gmail.com` when unset.

| Action | Endpoint |
| --- | --- |
| Load | **`GET /api/v1/maintenance/system-admin-notify`** |
| Save | **`PUT /api/v1/maintenance/system-admin-notify`** `{ notify_emails_text }` |

Runtime key: `system.admin_notify_emails` (JSON array). Separate from Plamod in-stock / Future Arrivals alert recipients.

---

## Table reservation alerts

Email when an Event RSVP table reservation is created or cancelled. Card sits beside Plamod stock watch alerts on Maintenance.

| Action | Endpoint |
| --- | --- |
| Load | **`GET /api/v1/maintenance/event-rsvp-reservation-alerts`** |
| Save | **`PUT /api/v1/maintenance/event-rsvp-reservation-alerts`** `{ enabled, notify_emails_text }` |

See [event-rsvp.md](event-rsvp.md).

---

## Maintenance notes

Markdown/plaintext scratchpad persisted:

| Action           | Endpoint                            |
| ---------------- | ----------------------------------- |
| Hydrate textarea | **`GET /api/v1/maintenance/notes`** |
| Save edits       | **`PUT /api/v1/maintenance/notes`** |

Operators use this as running log / procedure hints.

---

## Special order customer message template

Editable DM template used on **`/special-orders/:id`** (**Copy message**). Stored in **`maintenance_notes`** key **`special_order_customer_message`**.

| Placeholder         | Replaced with                            | Required |
| ------------------- | ---------------------------------------- | -------- |
| `{product_name}`    | Order product name                       | Yes      |
| `{price}`           | Customer price formatted e.g. `$580 CAD` | Yes      |
| `{deposit_percent}` | Deposit % (e.g. `20`)                    | No       |

| Action                                                                                | Endpoint                                                              |
| ------------------------------------------------------------------------------------- | --------------------------------------------------------------------- |
| Load template + default + preview metadata                                            | **`GET /api/v1/maintenance/special-order-customer-message-template`** |
| Save template (`{product_name}` and `{price}` required; `{deposit_percent}` optional) | **`PUT`** same path **`{ body }`**                                    |
| Reset to built-in default                                                             | **`PUT`** same path **`{ reset: true }`**                             |

Maintenance card includes live preview with sample **CCSTOYS EVA 02 / $580 / 20%**.

---

## OPV catalog margin

Multiplier and default deposit for **Plamod pick-list** suggested sell $ and **store preorder** open. Stored in **`maintenance_notes`** key **`opv_catalog_pricing`**. Sell $ uses the **same catalog formula as PO set-prices** (cost × multiplier, closest X.99, ties go up). PO set-prices still uses its own 1.5× unless changed separately.

| Setting                        | Built-in default |
| ------------------------------ | ---------------- |
| Price multiplier (× PO cost)   | **1.50**         |
| Default store-preorder deposit | **20%**          |

Per-kit Sell $ can still be overridden on **Open & push to Shopify**.

| Action                                  | Endpoint                                                                |
| --------------------------------------- | ----------------------------------------------------------------------- |
| Load settings + defaults + `is_default` | **`GET /api/v1/maintenance/opv-catalog-pricing`**                       |
| Save                                    | **`PUT`** same path **`{ price_multiplier, default_deposit_percent }`** |
| Reset to built-in defaults              | **`PUT`** same path **`{ reset: true }`**                               |

---

## Special order pricing caps

Maximum CAD amounts for **formula-derived** merchandiser commission and OPV margin on **`/special-orders/:id`**, plus **default merchandiser shipping** applied when a new order is created. Stored in **`maintenance_notes`** key **`special_order_pricing_caps`** (JSON).

| Setting                       | Built-in default |
| ----------------------------- | ---------------- |
| Merchandiser commission cap   | **$50.00 CAD**   |
| OPV margin cap                | **$150.00 CAD**  |
| Default shipping (new orders) | **100.00 RMB**   |
| Shipping rate (weight mode)   | **29.00 RMB/kg** |

Explicit **CAD overrides** on an individual order bypass caps; multiplier-only pricing is capped on load and when multipliers change.

| Action                              | Endpoint                                                                                                                                                                          |
| ----------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Load caps + defaults + `is_default` | **`GET /api/v1/maintenance/special-order-pricing-caps`**                                                                                                                          |
| Save caps                           | **`PUT`** same path **`{ merchandiser_commission_cap_cad, opv_margin_cap_cad, default_shipping_cost_amount, default_shipping_cost_currency, default_shipping_cost_per_kg_cny }`** |
| Reset to built-in defaults          | **`PUT`** same path **`{ reset: true }`**                                                                                                                                         |

---

## Database backups & restore

| Step                      | Endpoint                                                                | UX guard                                               |
| ------------------------- | ----------------------------------------------------------------------- | ------------------------------------------------------ |
| List recent artifacts     | **`GET /api/v1/maintenance/db-backups?limit=`**                         | Renders **`size_bytes`**, **`created_by`**, timestamps |
| Create logical dump       | **`POST /api/v1/maintenance/db-backups`** JSON **`{ description }`**    | Spinner + emerald summary banner                       |
| Restore selected artifact | **`POST /api/v1/maintenance/db-backups/restore`** **`{ backup_uuid }`** | **ConfirmDialog** warns destructive                    |

Operational constraints (mysqldump/mysql binaries) enumerated in **`docs/requirements/maintenance-db-backups.md`**.

**Scheduled automation** (scheduler container, `America/Toronto`):

- Daily **`db:backup`** — `created_by=system`, description `Scheduled daily backup`
- Weekly **`db:backup:purge`** — retention: backups last **3 days** (newest per day when dedupe on), minimum **3** kept
- Daily **`store-preorders:close-expired`** — 00:15; close open store preorders whose closing date is before today (same close path as the UI, Shopify qty 0 first)
- Daily **`store-preorders:refresh-missing-photos`** — 07:00; attach real Plamod photos for open and closed offers (rejects “No image” placeholders), Shopify-push or clear fake media, recrawl Plamod PDP when a real pick-list shot is also missing
- Daily **`plamod:instock-sync`** — 05:00; queue the same PLAMOD in-stock restock refresh as **Refresh from PLAMOD** (skips if a refresh is already running)
- Daily **`plamod:preorders-sync`** — 06:00; queue the same pick-list refresh as **Refresh from Plamod** (skips if a refresh is already running)
- **Off-site push** — daily ~04:00 to consolidation droplet (`local-llm` scripts; see `pricing-tool-offsite-backup.md`)
- Env: `DB_BACKUP_SCHEDULE_*`, `DB_BACKUP_RETENTION_*` (see `.env.example`)
- Preview purge: `php artisan db:backup:purge --dry-run`

---

## Refresh latest product costs

Non-destructive recompute (**`POST /api/v1/maintenance/refresh-latest-costs`**) invoking **`ProductLatestCostCacheService::recomputeAll`** — summarizes **`matched`** / **`updated`**.

Confirmation copy clarifies breadth (recalculates cache columns for SKU universe).

---

## Clear stale latest arrival flags

**Confirm dialog** → **`POST /api/v1/maintenance/clear-stale-latest-arrival`**.

Removes **`products.latest_arrival`** (sets `false`) for products on purchase orders whose **`received_date`** is more than **4 weeks** ago (or **`created_at`** when **`received_date`** is null), **except** products that also appear on any PO **within** the last 4 weeks (same date rules)—those keep the flag. **`published_on_shopify`** is not changed.

After the local clear, calls Shopify **`tagsRemove`** only for products whose **`latest_arrival`** actually changed from **true** to **false** (mirrored SKU → `shopify_product_variants.product_gid`), removing **only** the **`latest arrival`** tag (`ProductExportService::LATEST_ARRIVAL_TAG`). Does not change status, other tags, inventory, or prices. Requires **`write_products`** OAuth scope when at least one changed product has a mirror GID.

Use before marking a new PO’s products as latest arrival (same action is available on the PO workflow row as **Clear old latest**).

Response: **`purchase_orders_matched`**, **`products_cleared`**, **`cutoff_date`**, **`shopify_tags_removed`**, **`shopify_skipped_no_gid`**, **`shopify_tag_removals_failed`**.

---

## Product type tooling

Two distinct maintenance passes with explicit confirm copy differences:

| Button                                      | Endpoint                                    | Intent                                                                               |
| ------------------------------------------- | ------------------------------------------- | ------------------------------------------------------------------------------------ |
| **Backfill missing types only**             | **`POST /api/v1/products/backfill-types`**  | Fills empty types inferred from textual description heuristics (see service)         |
| **Recompute all types** (stronger language) | **`POST /api/v1/products/recompute-types`** | Re-derives type classification even when previously set (**danger** confirm variant) |

---

## Targeted site recrawl (maintenance)

Loads:

- Competitor **`sites`** definitions via **`GET /api/v1/price-research/filter-options`** (`availableSites`).
- Product taxonomy buckets via **`GET /api/v1/products/filter-options`** (`types`, `vendors`) for narrowing.

Operator selects **`site_keys`**, freshness bucket **`status`** (`recrawlStatus`: **`any | fresh | expired`**), **`quote_status`** filter (**`any | error`**), optional **types**/**vendors**.

**Run** triggers:

```json
POST /api/v1/price-research/run
{
  "force": true,
  "site_keys": ["…"],
  "status": "<any|fresh|expired>",
  "quote_status": "<any|error>",
  "types": ["…"],
  "vendors": ["…"]
}
```

Acceptance treats **HTTP 200 or 202** as success UX-side.

Contrast: **Force refresh all** posts only **`{ "force": true }`** (whole catalog/all site coverage per backend semantics).

---

## AliExpress cookie upload (optional)

Paste cookies JSON (**must deserialize to an array**) → **`POST /api/v1/price-research/aliexpress/cookies`** with **`{ cookies: [...] }`**.

Success message shows uploaded count (**`response.data.count`** fallback to array length).

---

## Force refresh all competitor prices

Confirm dialog → **`POST /api/v1/price-research/run`** **`{ "force": true }`**. Treats **200/202** as queued.

---

## Reset stuck latest research run state

Writes **`POST /api/v1/price-research/runs/reset`** ({} body). On non-200, surfaces API **`message`** in error ribbon.
