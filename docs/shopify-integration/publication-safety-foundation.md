# Shopify publication safety foundation

**Checkpoint date:** 2026-09-17  
**Scope:** ERP product publication safeguards only. No Shopify product, ERP production row, schema, SKU, preorder price, or SEO field was migrated.

## Foundation status

The product write boundary now fails closed through `ShopifyProductPublicationContract`.

- `productSet` accepts only named product, variant, option, inventory, file, tag, and metafield keys.
- Both product create and upsert paths call the validator before GraphQL.
- Direct store-preorder `metafieldsSet` writes and direct product tag writes use the same contract.
- Approved `id`/`ownerId`/`locationId` slots accept only resource-appropriate Shopify GIDs; numeric ERP IDs fail validation.
- Shopify Vendor and SEO keys are intentionally **not** approved yet. Adding either requires an explicit contract change and tests.
- Metafields are approved by exact `namespace.key` and expected Shopify type. There is no wildcard namespace.
- Tags are limited to `mk:*`, `ts:*`, `misc:*`, `sp:store-preorder`, and `latest arrival`.
- New outbound image inputs must use `/shopify-images/public/{opaque-token}/...`; numeric ERP asset-ID URLs fail publication validation.
- Arbitrary Eloquent attributes and raw external-source metadata are never serialized.

The approved current native `productSet` keys are:

`id`, `handle`, `title`, `descriptionHtml`, `productType`, `tags`, `metafields`, `status`, `files`, `productOptions`, and `variants`.

The approved metafield set is the existing 20-key contract:

- `ovs_taxonomy`: `department`, `manufacturer`, `franchise`, `product_line`, `subline`, `grade`, `series`, `scale`, `workshop_shelf`, `workshop_facets`, `accessory_kind`
- `ovs_catalog`: `latest_po_received_date`
- `ovs_store_preorder`: `price`, `deposit`, `remaining`, `deposit_percent`, `closes_on`, `eta_on`, `status`, `close_mode`

## Never-publish boundary

Raw supplier, purchasing, cost, operational, identity, and external-source fields remain prohibited. This includes:

- `products.vendor`, raw `products.brand`, supplier accounts, and supplier references
- unit/landed/wholesale costs, margins, PO IDs/details, and internal notes
- raw hold/maintain/order/filled/already-ordered quantities
- customer/order data and internal database IDs/UUIDs
- credentials, tokens, raw payload JSON, external attributes, and source URLs

Public image URLs encrypt the local asset ID into an opaque, authenticated token. Generated Shopify filenames also remove the asset-ID suffix added by internal filename normalization. Legacy numeric image routes remain temporarily available for already-issued URLs, but no new product payload or CSV can publish them.

Sellable inventory remains an approved transformation (`available_qty - hold_qty`); raw hold quantity is not emitted. Store-preorder cap is the customer-purchasable quantity, while `already_ordered_qty` and PO cost remain internal.

## Manufacturer to Shopify Vendor preparation

`ProductManufacturerNormalizer` is now the single explicit alias map used by taxonomy derivation and public manufacturer output. `ShopifyPublicManufacturerResolver` reads only `products.manufacturer`; it never reads `products.vendor` or `products.brand`.

Shopify `vendor` is on the native `productSet` key allowlist but **fail-closed**: `ShopifyProductPublicationContract::assertPublicVendor()` accepts only values from `ProductManufacturerNormalizer::aliases()`. ERP `products.vendor` (supplier) and arbitrary caller strings are rejected. Writes must use `ShopifyPublicManufacturerResolver` / `MerchantCenterLaunchEligibility::proposedShopifyVendor()`.

Merchant Center initial batch (preview only):

1. Review and correct the missing-manufacturer backlog outside the batch.
2. Normalize stored manufacturer values where needed.
3. Preview Vendor diffs (`docs/planning/merchant-center-vendor-dry-run.csv`).
4. Push Vendor for approved SKUs only; keep Google publication on explicit allowlist (`ShopifyGooglePublicationAllowlistService`), not ERP auto-publish-all.

Safe fallback: omit/leave Vendor untouched when manufacturer is missing or unapproved. Never substitute `Operation V Studio`.

Read-only production inventory:

- 64 active products have no manufacturer; 28 are published.
- Two published model kits are missing manufacturer: `OVS-snaa-1-100-yr-05-nether-emperor-fa-type` and `OVS-wave-x-orange-cat-industry-1-35-arx-8-laevatein-full-metal-p`.
- 21 published rows need casing/alias normalization: 16 `GOOD SMILE COMPANY`, three `TAMASHII NATIONS`, and two `KADOKAWA`.
- No non-empty active manufacturer is unknown to the current explicit normalizer.

## Public body HTML sanitizer

All Shopify body paths now pass through `ShopifyPublicBodyHtmlSanitizer`, including API `productSet`, content CSV, selected export, and no-inventory export.

Policy:

- Keep product text and conservative formatting: paragraphs, emphasis, lists, headings, tables, blockquotes, code, and horizontal rules.
- Remove scripts, styles, iframes, forms, embedded objects, SVG, interactive inputs, event/style attributes, and other unapproved HTML.
- Preserve first-party and explicitly approved official manufacturer links.
- Unwrap unknown/source/competitor links while retaining useful link labels.
- Remove tracking parameters, bare source URLs, supplier-store calls to action, source attribution, and copied retailer fulfillment/return policies.
- Convert removed line breaks to spaces so adjacent product facts do not run together.

Read-only examples against stored content:

- `snaa-yr-04-fire-lord-special-color`: 1,375-character source body became 1,159 characters. The full model description and in-box list remained; “Order … from Fuwa Fuwa Land” was removed.
- `JS-VIENTIANEFUSION1-D539C7F8`: the Gundam Hangar expansion URL and copied retailer replacement/return policy were removed; product specifications remained.

This sanitizer affects future exports/pushes only. No live Shopify body was rewritten at this checkpoint.

## Preorder structured-data root cause and recommendation

Current ERP behavior intentionally sets the Shopify variant price to the deposit due now. Full retail, deposit, remaining balance, deposit percent, closing date, ETA, status, and close mode are separate `ovs_store_preorder` metafields.

Dawn emits `{{ product | structured_data }}` in `sections/main-product.liquid`. Shopify builds that JSON-LD `Product`/`Offer` from the native selected variant, so `Offer.price` becomes the deposit. The custom preorder snippet displays the full retail metafield, creating a visible/schema semantic mismatch.

Recommended fix: **both ERP data and theme schema**.

- Keep ERP as the source for full retail, deposit due now, remaining balance, and status.
- Keep the native variant price as the deposit until a supported deferred-payment/balance workflow replaces it.
- For preorder products only, suppress the conflicting native Dawn price presentation and replace Dawn’s generated product JSON-LD with explicit preorder JSON-LD.
- Use full retail as the product offer price, `PreOrder` availability, and closing date as `priceValidUntil` when available. Expose deposit/remaining as clearly named additional payment properties, not as a second ambiguous `Offer.price`.
- Keep Dawn’s native structured data unchanged for normal products.

No theme/schema change was made in this checkpoint.

## Supplier-shaped `JS-*` SKUs

All 19 active `JS-*` SKUs are generated by `PurchaseOrderImportService::jsSkuForDescription()` for vendor `JS`. The prefix and description hash encode procurement provenance rather than a manufacturer identifier.

- 19 of 19 are currently published.
- 19 of 19 have supplier `vendor = JS`.
- 14 have a barcode; five do not.

Conclusion: this set is not mixed; it is an internal import SKU family currently exposed as public variant SKUs.

Recommendation: add a separate nullable `public_sku`/manufacturer-part-number publication field. Backfill verified manufacturer catalog numbers where available; use a neutral `OVS-*` public catalog identifier only when no manufacturer number exists. Keep the ERP primary SKU stable until an approved migration handles Shopify, orders, inventory, and references together.

No SKU was renamed.

## PO-derived arrival date

`ovs_catalog.latest_po_received_date` is consumed by model-kit and tools/supplies card/index data attributes and newest-arrival sorting. Removing it now would break that customer-facing order.

The current value is `MAX(purchase_orders.received_date)` for any PO line, without requiring positive `qty_received`. Read-only production analysis found:

- 1,168 published active products have a public latest PO received date.
- 26 active products have a PO header received date but no positively received line, so the current public “arrival” signal can be misleading.

The storefront needs an arrival **sort key**, not raw PO semantics. Recommended controlled replacement:

1. Derive `catalog_arrived_on` only from PO lines with `qty_received > 0`.
2. Push that date-only value under a public catalog key.
3. Update all theme/index sort consumers.
4. Verify sort parity, then retire `latest_po_received_date`.

Do not remove the current key before the replacement is deployed on both ERP and theme.

## Verification

Safeguard tests cover Bandai Spirits, Good Smile Company, Kotobukiya, SNAA, tools/supplies, and store-preorder payloads. They assert approved output, derived sellable inventory, normalized manufacturer metafields, preorder deposit behavior, sanitizer output, and absence of supplier/cost/PO/customer/order/raw-source sentinels.

Negative contract tests prove unapproved native fields, nested fields, tags, metafield keys/namespaces/types, and direct metafield writes throw before network I/O.

Image-route tests prove the opaque token resolves only when valid and that generated product payloads/CSVs neither use numeric asset-ID paths nor retain the internal asset-ID filename suffix.

## Migration gate

The code foundation is ready for a separately approved, previewed cleanup migration. SEO synchronization remains blocked until:

1. manufacturer backlog decisions are approved and applied;
2. Vendor/body cleanup is previewed and migrated in controlled batches;
3. `JS-*` public SKU policy is approved;
4. preorder structured-data and public arrival-key changes are separately implemented and browser-verified; and
5. each new SEO native field/metafield is explicitly added to the central contract with tests.
