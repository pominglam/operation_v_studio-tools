# Google & YouTube scope control (Operation V Studio)

**Date:** 2026-10-09  
**Merchant Center connected:** NO  
**Product sync enabled:** NO  

## How Shopify decides what Google receives

Google & YouTube uses the **Google & YouTube publication** (`gid://shopify/Publication/383443435601`, name **Google & YouTube**).

Only products **published to that publication** are eligible for Merchant Center / free listings sync. This is **not** the same as Online Store visibility alone.

Shopify app setting (owner audit CSV): **Automatic sync** is configured but **inactive** until Merchant Center connects; **`autoPublish` = false** on the Google publication (verified via Admin GraphQL 2026-10-09).

## ERP behavior (fail-closed allowlist)

| Path | Google publication |
| --- | --- |
| `ShopifyPublishProductToAllChannelsService` (ERP push) | **Excluded** — `config/merchant_center.php` removes **Google & YouTube** from auto-publish list |
| `ShopifyGooglePublicationAllowlistService` | **Explicit only** — publishes named product GIDs to Google publication when operator approves connect |

**Pre-connection allowlist:** YES — mechanism exists in code; MC remains disconnected.

**Caveat:** Some products may already be on the Google publication from prior manual/channel actions (sample query returned products). Before first sync, run a one-time **unpublish non-batch** cleanup on the Google publication, then allowlist-publish **only** `merchant-center-initial-batch.csv` SKUs.

## Initial batch

| | Count |
| --- | ---: |
| Selected initial launch SKUs | 100 |
| Remaining published catalog excluded from Google scope (by default) | 1200 |

## Shipping / 0 kg

**Classification:** **NEEDS MC POST-CONNECTION VERIFICATION** (likely **NON-BLOCKER** for connect)

### Standard shipping (what Google should import)

Google & YouTube imports **Shopify standard delivery / carrier rates**, not promotional discount codes.

| Merchandise subtotal (Canada, before tax) | Checkout shipping |
| --- | --- |
| Under **$200** | **$15 CAD** flat |
| **$200+** | **Free** (automatic; no code) |

Canonical customer-facing copy: `/pages/pickup-and-shipping` (updated 2026-11-18: $100+ free shipping automatic, no code).

### Limited-time $100+ automatic promo (when active)

When the **automatic $100+** free-shipping promotion is live, Merchant Center Canada shipping should temporarily show:

| Merchandise subtotal | MC shipping |
| --- | --- |
| Under **$100** | **$15 CAD** |
| **$100+** | **FREE** |

Rollback when promo ends: **under $200 → $15**, **$200+ → FREE** (see `docs/planning/automatic-100-shipping-promo-cutover.md`).

**FREESHIPPING100** (manual code) is **deprecated** when automatic promo is active — do not advertise the code on storefront.

**Do not** change product feed, Ads, or Found by Google for promo cutover.

OPV checkout uses **OctoZip / carrier tier rates** (see `/pages/pickup-and-shipping`). Shopify variant weights in mirror are often **0** because ERP pushes do not set weight. Confirm displayed shipping in MC after connect; do **not** mass-edit weights in this checkpoint.
