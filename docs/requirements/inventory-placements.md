# Sites (cafe / event stock)

**Status:** Implemented (v1). Operator-facing name is **Site**. Internal tables remain `inventory_placements*` plus `inventory_sites`.

## Goal

Track kits that sit at another place (cafe, show, other building) without changing **Available**. Qty still at sites plus **additional hold** is **Hold**, so Shopify sellable is `available − hold`.

## Mental model

| Concept | Meaning |
| --- | --- |
| **Available** | Total on-hand (unchanged by drop-off/return). |
| **Site** | Named place. Current qty per product is drop-offs minus returns. |
| **Drop-off / return** | Scan movements (when + SKU qtys) applied from an inventory-check session. |
| **Additional hold** | Extra withhold that is not at a site (`products.additional_hold_qty`). |
| **Hold (total)** | Additional + qty at all sites (`products.hold_qty`). |
| **Shopify sellable** | `max(0, available − hold)`. |

**Do not** use inventory-check **Apply quantities** for site drop-offs — that overwrites Available.

## Operator flow

1. Create a site (name, optional notes).
2. Import / review a scan as a normal inventory-check session (match rows).
3. On the site: **Apply drop-off scan** → qty at the site; bumps total hold; does not touch Available.
4. Optional **Sync Shopify** on that apply: pull those SKUs (`available = shopify + hold`), then **batch-push** sellable via `inventorySetQuantities`.
5. Later: **Apply return scan** → reduces qty at the site; lowers hold.

Unscanned return lines stay at the site. Same inventory-check UUID can be applied only once.

## Sync

On drop-off/return **apply** with Sync checked:

1. **Pull first** (hold **before** this scan’s deltas) from mirrored Shopify levels (no per-SKU product refresh).
2. Apply site line + hold deltas.
3. **Push in batches** (`inventorySetQuantities`, ~100 SKUs per request) to sellable after the deltas.

If the wait can exceed **5 seconds**, the UI shows live progress (`GET .../sync-progress/{token}`).

Standalone **Sync Shopify now** (hold unchanged): pull then batch-push for SKUs still at the site.

## Out of scope (v1)

- Per-site warehouse ledger as source of truth (current qty is derived still-out).
- Multi-location Shopify reserves.
- Employee scan UI dedicated to sites.
