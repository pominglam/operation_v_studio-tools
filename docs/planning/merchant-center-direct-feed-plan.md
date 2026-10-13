# Merchant Center — direct primary feed plan (dry-run)

**Date:** 2026-10-12  
**Merchant Center account ID:** 5872607872 (connected in Google; **Shopify product sync blocked** on OctoZip / General-profile eligibility)  
**Production changes in this checkpoint:** NONE — no feed URL registered, no MC settings changed  

## Decision summary

Operation V Studio can launch the **approved 100-SKU batch** via a **Merchant Center scheduled file fetch** (primary product feed) while **keeping Shopify + OctoZip checkout shipping unchanged**. Shipping for listings is already configured **manually in Merchant Center** (Canada, $15 under $200, free $200+, 3–7 business days). A direct feed does **not** read Shopify delivery profiles or OctoZip rates.

**Recommendation:** **RECOMMENDED** — with operational guardrails (disable Shopify automatic product sync when the ERP feed goes live; resolve inventory lag for two SKUs before launch).

---

## Authoritative product set (unchanged)

| Source | Rows | Notes |
| --- | ---: | --- |
| `merchant-center-initial-batch.csv` | 100 | `MerchantCenterInitialBatchLoader` validates GTIN, brand, no deposit preorders, description safe, in stock |
| `merchant-center-google-publication-final.csv` | 100 | Same 100 SKUs (0 diff vs initial batch) |

Do **not** rebuild the batch from current inventory rules.

---

## Why bypass Shopify Google & YouTube sync

| Topic | Status |
| --- | --- |
| Shopify checkout | OctoZip live; $15 / $200+ tiers; postal exclusions; `FREESHIPPING100` unchanged |
| Google & YouTube app | Sync blocked — General profile / app-calculated rates not treated as qualifying Canada standard rates |
| Merchant Center shipping | **Manual** service already matches standard checkout tiers (not promo code) |
| Direct feed | Supplies **product data only**; **no dependency** on Shopify shipping-profile eligibility |

See also `merchant-center-google-scope.md` (standard vs promo shipping for MC).

---

## Feed format

| Option | Assessment |
| --- | --- |
| **XML (RSS 2.0 + `g:` namespace)** | **Preferred for v1** — matches Google’s documented examples; easy to validate; dry-run sample generated |
| TSV | Equivalent for MC; slightly faster to diff; no strong advantage for 100 SKUs |

**Dry-run artifact:** `merchant-center-direct-feed-preview.xml` (100 items, built via `scripts/merchant-center-direct-feed-preview.php`).

**Generator (future production):** Laravel service + scheduled command (not built in this checkpoint), reusing:

- `MerchantCenterInitialBatchLoader` — SKU allowlist only  
- `ShopifyContentExportService::bodyHtmlForProduct()` — public description HTML → plain text  
- `ShopifyAdminGraphQlClientInterface` — live **price**, **barcode**, **inventory**, **featured image URL**, **vendor**, **handle** per product GID  
- `MerchantCenterLaunchEligibility::isDepositPreorderListing()` — block deposit pricing  

Local catalog mirror (`shopify_products.payload_json`) is **incomplete** for price/image; **do not** rely on mirror alone for production feeds.

---

## Field mapping (Google → source)

| Google attribute | Source | Notes |
| --- | --- | --- |
| `g:id` | ERP `products.sku` | Stable; unique within batch; same as MC offer id |
| `g:title` | Shopify Admin `product.title` (fallback batch CSV title) | Public listing title |
| `g:description` | `ShopifyContentExportService::bodyHtmlForProduct($product)` → strip tags, max 5000 chars | Same pipeline as Shopify push; batch already flagged `Description Safe=yes` |
| `g:link` | `{storefront_base_url}/products/{handle}` | Default `https://operationvstudio.com` from `config/storefront_classification.storefront_base_url` |
| `g:image_link` | Shopify Admin `product.featuredMedia.preview.image.url` | **Must** be `cdn.shopify.com` (or Shopify CDN); not ERP tunnel signed URLs |
| `g:availability` | Shopify variant `inventoryQuantity` | `in_stock` if &gt; 0 else `out_of_stock` |
| `g:price` | Shopify variant `price` | Format `NNN.NN CAD`; **full retail**, not deposit |
| `g:condition` | Constant `new` | All batch items are new retail |
| `g:brand` | Shopify `product.vendor` (post preconnect correction) | High-confidence public brand; never ERP `vendor` supplier field |
| `g:gtin` | Shopify variant `barcode` | Validated by `MerchantCenterLaunchEligibility::isValidGtin()` |

**Intentionally omitted (per policy):**

- `g:mpn` from internal SKU  
- `google_product_category` guesses  
- Identifier fields without verified source data  

**Preorder / deposit guard:** Batch excludes open store preorders. Generator must call `isDepositPreorderListing()` so a future mis-tagged Shopify price cannot emit a deposit amount.

**Dry-run gaps (2026-10-12):** 2 SKUs (`ETC-04`, `5059161`) show `batch_in_stock=yes` but Shopify `inventoryQuantity=0` — refresh inventory mirror / Shopify qty before go-live or temporarily mark `out_of_stock` in feed.

---

## Hosting & schedule (design only — not deployed)

| Requirement | Proposed approach |
| --- | --- |
| **Schedule** | Daily (Merchant Center scheduled fetch, e.g. 03:00 America/Toronto) |
| **Stable URL** | Single HTTPS URL registered once in MC (e.g. `https://…/feeds/google-merchant/initial-batch.xml`) |
| **Authentication** | Google fetch supports HTTP basic or token query param; ERP app is normally behind external-access gate — feed route must be **explicitly public** or hosted on neutral static storage (e.g. object storage with unlisted path) |
| **Generation** | Cron / Laravel scheduler: regenerate file → atomic write to public disk or upload to bucket |
| **Registraton** | **Do not** add URL to MC until operator approves launch |

**Not recommended:** Cloudflare tunnel URLs as `image_link` sources (ERP push only); product images already on Shopify CDN.

---

## Freshness & automatic updates

| Topic | Assessment |
| --- | --- |
| **Daily feed lag** | Acceptable for initial 100-SKU hobby retail launch; most batch SKUs are slow-moving model kits |
| **Inventory churn** | Higher on restocks and event sales; worst case ≤24h stale availability unless supplemented |
| **Price changes** | ERP/Shopify price pushes are infrequent for batch SKUs; daily feed usually sufficient |
| **MC automatic item updates** | Can remain **enabled** for price/availability **if** primary feed remains authoritative and Shopify sync stays **off**; avoid two primary sources |
| **Later Merchant API** | Useful for intraday inventory on hot SKUs; not required for v1; adds OAuth + quota complexity |

---

## Shopify Google & YouTube app — conflict avoidance

| Control | Recommendation at direct-feed launch |
| --- | --- |
| **Automatic product sync** | **Disable** (keep MC account connected if needed for reporting) |
| **Found by Google** | Keep **disabled** (operator policy) |
| **Google & YouTube publication** | Optional: keep 100 allowlisted for future hybrid use, or unpublish all if feed-only; **do not** run Shopify sync and ERP primary feed in parallel |
| **GA4 / Google tag / checkout** | **Unaffected** — tags are theme/analytics; not tied to product sync |
| **Google Ads** | Stays disconnected until operator chooses |

Documented 2026-10-09: `autoPublish=false` on Google publication; ERP excludes Google from `ShopifyPublishProductToAllChannelsService`.

---

## Country / language / shipping

| Setting | Direct feed |
| --- | --- |
| **Target country** | Canada (`CA`) — set in MC feed / account targeting |
| **Language** | English (`en`) — titles/descriptions already English |
| **Shipping** | Continues to use **manual MC shipping service** ($15 / $200+); feed does not import Shopify/OctoZip rates |
| **OctoZip eligibility check** | **Not used** by file fetch |

Postal-code exclusions remain a **checkout** concern only; MC manual service should reflect **national standard tiers**, not OctoZip exclusion matrix, unless operator adds MC exclusion rules separately (out of scope).

---

## Implementation checklist (future — not executed here)

1. Implement `MerchantCenterDirectFeedService` + `merchant-center:direct-feed --write` (batch allowlist only).  
2. Add public or token-guarded route / object storage upload; verify Googlebot/fetch IP can retrieve without ERP login.  
3. Register feed URL in MC as **primary** for CA; verify processing report.  
4. **Disable** Shopify Google automatic product sync; confirm no duplicate offers.  
5. Re-run deposit guard + fix `ETC-04` / `5059161` inventory before first production fetch.  
6. Keep OctoZip and checkout unchanged.

---

## Related files

| Path | Purpose |
| --- | --- |
| `scripts/merchant-center-direct-feed-preview.php` | Dry-run XML builder |
| `merchant-center-direct-feed-preview.xml` | Sample feed (not uploaded) |
| `merchant-center-initial-batch.csv` | Allowlist |
| `merchant-center-preconnect-final.md` | Google publication + Vendor checkpoint |
| `merchant-center-google-scope.md` | Shipping semantics for MC |
