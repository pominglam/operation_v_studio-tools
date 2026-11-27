# Plamod stock watch (`/plamod/stock-watch`)

**Page:** `resources/js/pages/PlamodStockWatchPage.vue`  
**Nav:** Procurement → **Plamod stock watch**

Monitor selected Plamod retailer PDP URLs for **in-stock** availability. Every-two-hours job scrapes enabled watches in small chunks (4 URLs per scraper call, pause between chunks) on one authenticated session.

## Watch list UI

Client-side **filter** above the table matches product name, Plamod SKU, stock status label, and watch on/off (no API call).

**Product name** on each row is the ERP catalog **`products.description`** for that **`plamod_sku`** when a product exists (scraper batch titles cannot override it). New watches added by URL use ERP title when the SKU is in **`products`**. Listing the watch list rewrites stale stored names to match ERP. The Plamod scraper waits for a stable labeled **Product Name** on the PDP before reading title fields (avoids stale headings when batch-checking many URLs in one browser tab).

| Action | API |
| --- | --- |
| List | `GET /api/v1/plamod/stock-watches` |
| Add URLs (one per line) | `POST /api/v1/plamod/stock-watches` `{ pdp_urls_text }` — duplicates with **Watch on** → `skipped_duplicates`; same SKU with **Watch off** → `skipped_watch_off` (not re-enabled) |
| Enable / disable row | `PATCH /api/v1/plamod/stock-watches/{uuid}` `{ enabled }` |
| Delete | `DELETE /api/v1/plamod/stock-watches/{uuid}` |
| Queue check now | `POST /api/v1/plamod/stock-watches/run-check` |

URLs must match `https://plamod.com/retailer/products/{sku}`.

From **Products** grid: select row(s) → **Add to watch list** → `POST /api/v1/products/bulk/plamod-stock-watch` `{ ids: product_uuids[] }`. Only **Plamod** vendor rows are added (SKU → PDP URL); non-Plamod selections are counted in `skipped_not_plamod`. Rows already on the list with **Watch off** stay off (`skipped_watch_off`).

**In stock** on a watch row means Plamod shows **available retail stock** (quantity &gt; 0 / in-stock badge), not merely a listed **Stock Price** while the PDP badge reads Out of Stock. Preorder-only offers do not count as in stock.

## Notifications (Maintenance)

| Action | API |
| --- | --- |
| Load | `GET /api/v1/maintenance/plamod-watch-instock-notify` |
| Save | `PUT /api/v1/maintenance/plamod-watch-instock-notify` `{ enabled, notify_emails_text }` |

Runtime keys: `plamod_watch.instock_notify_enabled`, `plamod_watch.instock_notify_emails` (JSON array).

Mail uses Laravel mailer (`MAIL_MAILER=mailgun` + `MAILGUN_*`). Alerts send on transition **to** `in_stock` only — **one email per transition** to all configured recipients (not one message per address). After a successful send, the row’s **Watch** is set to **Off** (`enabled = false`) and `notified_at` is stamped so the operator must re-enable to watch again. Row locks + a unique queued check job prevent duplicate alerts when the every-two-hours scheduler and **Run check now** overlap.

The same email list / enable toggle is reused for **Future Arrivals** batch alerts — see [plamod-future-arrivals.md](plamod-future-arrivals.md).

**Check failures / timeouts** email **System admin alerts** on Maintenance (`system.admin_notify_emails`, default `poming.lam@gmail.com`), not the in-stock alert list. Triggered when a run reports timeout errors, a whole-run scrape failure, or the job throws. At most **one** failure email every **3 days** (`plamod_watch.check_failure_last_notified_at`) while problems continue.

## Scheduler / CLI

- `plamod:watch-instock-check` — queues `RunPlamodStockWatchCheckJob` (every 2 hours, America/Toronto).
- `plamod:watch-instock-check --sync` — run in-process (debug); also sends system-admin failure mail when needed.

Scraper: `POST /check-watch-pdps` `{ pdp_urls: string[] }` on `pricing-tool-plamod-scraper` (PHP sends ≤4 URLs per call).
