# Merchant Center direct feed — production

**Date:** 2026-10-12  
**Merchant Center ID:** 5872607872  
**Product source:** ERP-generated primary feed (not Shopify automatic product sync)  
**Shipping:** Unchanged — Shopify/OctoZip checkout + manual MC shipping ($15 / $200+ free, 3–7 days)

## Public feed URL

| Item | Value |
| --- | --- |
| **Path** | `/feeds/google/merchant-center.xml` (override: `MERCHANT_CENTER_DIRECT_FEED_PATH`) |
| **Full URL** | `{APP_URL}/feeds/google/merchant-center.xml` — production **`https://ovs.centredentairevsl.com/feeds/google/merchant-center.xml`** |
| **Auth** | None (bypasses external-access cookie gate; read-only public product fields) |
| **Content-Type** | `application/xml; charset=UTF-8` |
| **On-disk file** | `storage/app/feeds/merchant-center.xml` |

Register the **HTTPS** URL in Merchant Center as a **scheduled fetch** primary feed (Canada / English). **Do not** register until operator confirms first `--write` succeeded and URL returns XML.

## Allowlist

| Source | Rule |
| --- | --- |
| `docs/planning/merchant-center-initial-batch.csv` | Exactly **100** canary SKUs; validated by `MerchantCenterInitialBatchLoader` |
| Membership | **Initial 100 preserved** + additional eligible model kits when `MERCHANT_CENTER_DIRECT_FEED_EXPAND_MODEL_KITS=true` (`MerchantCenterDirectFeedMembershipService`). Never rotate canary SKUs when one sells out. |
| Attributes | **Live** — price, availability, image, vendor, title, description from current ERP + Shopify Admin |

Historical CSV `In Stock=yes` is a **batch-time snapshot**, not a live availability gate. Sold-out batch SKUs stay in the feed as `g:availability=out_of_stock`.

## Field mapping

| Google attribute | Source |
| --- | --- |
| `g:id` | `products.sku` |
| `g:title` | Shopify Admin product title |
| `g:description` | `ShopifyContentExportService::bodyHtmlForProduct()` → plain text |
| `g:link` | `{SHOPIFY_STOREFRONT_BASE_URL}/products/{handle}` |
| `g:image_link` | Shopify CDN featured image URL; oversized sources get feed-only `width=` transform (see **Image URLs** below) |
| `g:availability` | Shopify `inventoryQuantity` → `in_stock` / `out_of_stock` |
| `g:price` | Shopify variant price + ` CAD` |
| `g:condition` | `new` |
| `g:brand` | Shopify `vendor` (public manufacturer) |
| `g:gtin` | Shopify variant barcode (checksum validated) |

**Not emitted:** MPN from SKU, guessed `google_product_category`, ERP costs, supplier vendor, PO notes.

### Image URLs (Google limits)

Storefront product media is **not** changed. `MerchantCenterDirectFeedImageUrlResolver` keeps the default Shopify CDN URL unless Google limits would be exceeded:

- longest edge &gt; **4096** px, or megapixels &gt; **60M**, or
- large **PNG** (≥ **8M** px) whose `Content-Length` on HEAD is &gt; **14 MB**

When needed, append `width=3000` (aspect-preserving CDN resize, same asset). Config: `config/merchant_center.php` → `direct_feed.image_*`.

## Safety guards (hard exclude + fail generation)

Generation **fails** (no disk write) unless **every membership row** passes:

- SKU in resolved membership (canary batch + eligible model kits when expansion enabled)  
- No open deposit preorder (`StorePreorder` + deposit price detection)  
- `descriptionSafe()`  
- High-confidence public brand  
- Valid GTIN  
- HTTPS public image URL  
- Price &gt; 0 (full retail, not deposit)  
- Valid XML document  

On failure, **previous** `storage/app/feeds/merchant-center.xml` is left unchanged.

## Commands

```powershell
# Pre-publication expansion report (model kits beyond initial 100)
php artisan merchant-center:direct-feed-expansion-report

# Validate only (no write)
php artisan merchant-center:direct-feed --dry-run

# Regenerate + atomic write
php artisan merchant-center:direct-feed --write
```

## Schedule

| Job | When |
| --- | --- |
| `merchant-center:direct-feed --write` | Daily **04:00** America/Toronto (`MERCHANT_CENTER_DIRECT_FEED_SCHEDULE_TIME`) |

Requires Laravel scheduler (`routes/console.php`).

## Cutover (Shopify Google app)

**Not executed automatically.**

1. Confirm public feed URL returns valid XML (100 items).  
2. Register scheduled fetch in MC **5872607872**.  
3. In Shopify Admin → Google & YouTube → disable **Automatic product sync** only.  
4. Keep **Found by Google** disabled.  
5. Do **not** disconnect MC, GA4, Google tag, or checkout.

**Unaffected:** GA4, Google tag, checkout, MC account connection, OctoZip, Shopify shipping, MC manual shipping.

## Rollback

1. Remove or pause MC scheduled fetch.  
2. Re-enable Shopify automatic product sync only if operator wants Shopify-sourced products again.  
3. Optional: delete `storage/app/feeds/merchant-center.xml` (public URL 404 until next successful `--write`).

## Inventory notes (2026-10-12)

| SKU | ERP `available_qty` | Shopify qty | Feed availability |
| --- | ---: | ---: | --- |
| `ETC-04` | 0 | 0 | `out_of_stock` (sold out after batch; remains in allowlist) |
| `5059161` | 0 | 0 | `out_of_stock` (sold out after batch; remains in allowlist) |

## Code map

| Component | Path |
| --- | --- |
| Generator | `App\Services\MerchantCenter\DirectFeed\MerchantCenterDirectFeedService` |
| Command | `merchant-center:direct-feed` |
| HTTP | `MerchantCenterDirectFeedController` + `routes/web.php` |
| Config | `config/merchant_center.php` → `direct_feed` |
| Middleware bypass | `ExternalAccessPasswordMiddleware`, `ShopifyImagesOnlyMiddleware` |
