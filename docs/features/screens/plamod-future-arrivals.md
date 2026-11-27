# Plamod future arrivals monitor

Polls Plamod retailer **Future Arrivals** every **hour**, emails once per new batch, and queues an in-stock refresh so `/restocking/plamod` can pick up orderable SKUs.

## Behavior

| Step | Detail |
| --- | --- |
| Scrape | `POST /list-future-arrivals` on `pricing-tool-plamod-scraper` → batches with `offer_id`, name, date, product count |
| Unique key | Prefer `offer:{id}`; else `name:{lowercased name}\|{YYYY-MM-DD}` |
| Notify | Once per key (when first seen / not yet `notified_at`) |
| Email list | Same Maintenance card as stock watch (`plamod_watch.instock_notify_*`) |
| Bandai Hobby | Detected via name `/bandai\s+hobby/i`; called out in subject + body |
| Restock | On any new batch → `PlamodInstockDispatchService::dispatch(skipIfActive: true)` |

## Scheduler / CLI

- `plamod:future-arrivals-check` — queues `RunPlamodFutureArrivalCheckJob` (hourly, America/Toronto).
- `plamod:future-arrivals-check --sync` — run in-process (debug).

## Persistence

Table `plamod_future_arrival_batches`: `batch_key`, `offer_id`, `name`, `arrival_date`, `product_count`, `is_bandai_hobby`, `source_url`, `first_seen_at`, `last_seen_at`, `notified_at`.

Each check also scrapes **SKUs inside each open batch** and replaces `plamod_future_arrival_skus` (`sku`, `batch_key`, `offer_id`, `last_seen_at`). Restock **Future arrival** flags read this membership table.

## Related

- [plamod-stock-watch.md](plamod-stock-watch.md) — shared notify emails
- [plamod-restock.md](plamod-restock.md) — in-stock snapshot consumed by restock
