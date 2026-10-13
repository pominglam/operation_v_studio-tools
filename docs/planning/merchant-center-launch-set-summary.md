# Merchant Center controlled launch set — preview

**Date:** 2026-10-09  
**Status:** Read-only catalog preparation — no Merchant Center connection, no Google sync, no product mutations.

## Launch strategy

Initial free-listings scope targets **~50–150** straightforward **in-stock, full-price** model kits (Bandai Spirits / 30MM / Pokémon / GSC / Kotobukiya class), excluding deposit store preorders, tools/chemicals, and ambiguous brands.

## Deposit preorder exclusion (deterministic)

**Signal (primary):** ERP `store_preorders.status = open` for `product_id` → Shopify variant price is pushed as **deposit only** via `StorePreorderShopifyPushOverride::price()` (deposit % × `selling_price_cad`), not full sell price.

**Signal (secondary):** Shopify product tag `sp:store-preorder` **and** mirrored variant price within **$0.02** of computed deposit while full price is higher.

Does **not** rely on title `(PO)` suffix alone.

- **Active open store-preorder product count:** 12
- **Sample excluded SKUs/handles:**
- `GSC59275` / moderoid-volkein
- `GSC59325` / rerelease-moderoid-gorg
- `GSC59326` / rerelease-moderoid-carrier-vehicle
- `GSC59360` / rerelease-moderoid-big-o
- `5074303` / mgsd-kshatriya
- `OVS-snaa-knights-of-the-round-thunderstorm-mordred` / snaa-knights-of-the-round-thunderstorm-mordred
- `4582733469805` / hatsune-miku-new-school-term-figure
- `GAS80024` / hyper-body-dorothy

## Brand publication architecture

- **ERP source of truth:** `products.manufacturer` → `ShopifyPublicManufacturerResolver` / `ProductManufacturerNormalizer` (explicit alias map only).
- **Shopify Vendor today:** mirrored on `shopify_products.vendor`; **not** set by ERP push (`ShopifyProductPublicationContract` blocks native `vendor` key).
- **Google & YouTube channel:** uses **Shopify Vendor as brand** unless a separate Google channel metafield is populated (no `google`-namespace product metafields observed in ERP contract yet).

**Recommendation:** **Option B (controlled Vendor correction from approved public-brand map)** for the launch SKU batch, after adding `vendor` to the publication contract — unless Merchant Center app exposes a reliable per-product Google brand metafield (verify in Shopify Admin during connect phase). Do **not** bulk-update Vendor in this checkpoint.

## GTIN / identifiers

Classification in CSV: VALID GTIN / NO VERIFIED MPN / INTERNAL SKU ONLY.

MPN is **not** auto-filled from SKU. `JS-*` SKUs are internal-only.

## Outputs

- `merchant-center-launch-set-preview.csv` — full evaluated catalog with eligibility columns
- Top-scored **launch-ready** rows capped at **150** for human review (see counts below)

## Counts

| Metric | Count |
| --- | ---: |
| Products evaluated (published ERP, non-test) | 1300 |
| **Launch-ready (all gates pass)** | **553** |
| Excluded — deposit preorder | 12 |
| Excluded — brand ambiguous (no normalizer match) | 39 |
| Valid GTIN (any evaluated row) | 1250 |
| Verified MPN without GTIN | 0 |
| Identifier incomplete / internal SKU | 50 |
| Description safety failures | 120 |
| Shipping weight concern (0 kg on mirror) | 1300 |
| Tools/supplies deferred | 172 |
| Not in stock | 549 |
| Missing image | 38 |

## Sample launch-ready SKUs (first 20 by score)

- `0132156`
- `0141039`
- `5055332`
- `5055348`
- `5055365`
- `5055433`
- `5055435`
- `5055439`
- `5055461`
- `5055586`
- `5055610`
- `5055727`
- `5055732`
- `5055733`
- `5055739`
- `5055874`
- `5056759`
- `5056831`
- `5056832`
- `5056837`

## Storefront policy / contact (read-only, 2026-10-09)

| Requirement | Live status |
| --- | --- |
| Returns / Refunds | **Yes** — https://operationvstudio.com/pages/returns-and-refunds (200) |
| Shipping | **Yes** — https://operationvstudio.com/pages/pickup-and-shipping (200) |
| Privacy | **Yes** — https://operationvstudio.com/policies/privacy-policy (200) |
| Terms of Service | **Not found** — no `/policies/terms-of-service` or dedicated Terms page linked from homepage footer |
| Contact | **Partial** — https://operationvstudio.com/pages/contact (200); **no public phone** (matches GBP) |
| Business name / address | **Yes** — Operation V Studio, 852 Blvd Décarie (footer store band) |

**Merchant Center onboarding still needs:** published **Terms of Service** (or equivalent), confirmed **customer support email** on Contact/policy pages, and **return/shipping policy URLs** registered in MC (pages exist; verify copy meets Google policy).

## Google brand field inspection (sample)

Active Shopify products sampled via Admin GraphQL: **Vendor = `Operation V Studio`** on all samples; public manufacturer lives in **`ovs_taxonomy.manufacturer`** metafield (e.g. Bandai Spirits). **No `google` / Google Shopping namespace metafields** on sampled products → **Option B (Vendor correction)** required for correct brand in free listings unless channel app adds brand mapping later.

## Recommended first launch batch size

**553** SKUs pass all automated gates; for **80/20**, curate **50–150** from CSV where `Brand Ready=yes`, `GTIN Ready=yes`, `Public Brand` in {Bandai Spirits, Good Smile Company, Kotobukiya, SNAA}, sorted by score (already in CSV row order after sort).

## Production changes

**NONE**
