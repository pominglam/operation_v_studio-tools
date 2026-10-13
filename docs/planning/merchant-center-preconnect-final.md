# Merchant Center pre-connection — final report

**Date:** 2026-10-09  
**Merchant Center connected:** NO  
**Google product sync enabled:** NO  
**Google Ads:** NO  

## Batch validation (unchanged)

| Check | Result |
| --- | ---: |
| Rows in `merchant-center-initial-batch.csv` | 100 |
| Valid GTIN | 100 |
| High-confidence brand | 100 |
| Deposit preorders in batch | 0 |
| Description / identifier failures | 0 |

## Google & YouTube publication (`gid://shopify/Publication/383443435601`)

| Phase | Count |
| --- | ---: |
| **Before** — products on Google publication | 1301 |
| Non-batch removed (`publishableUnpublish`) | 1201 |
| Batch added (`publishablePublish`) | 0 (all 100 already present) |
| **After** — products on Google publication | **100** |
| Unexpected non-batch after | **0** |
| Missing approved batch after | **0** |
| Open store preorders on Google publication | **0** |

Mechanism: `ShopifyGooglePublicationAllowlistService` + `ShopifyGooglePublicationMembershipService`. ERP auto-publish still excludes Google via `ShopifyPublicationScopeFilter`.

## Public Vendor (100 SKUs only)

| Metric | Value |
| --- | ---: |
| Vendor updates attempted | 100 |
| Vendor updates successful | 100 |
| Vendor exceptions | 0 |
| Fields changed | **Shopify Vendor only** (verified via Admin GraphQL before/after per SKU) |

Resolver: `ShopifyPublicManufacturerResolver` / `MerchantCenterLaunchEligibility::proposedShopifyVendor()`. Contract: `ShopifyProductPublicationContract::assertPublicVendor()`.

## Deposit preorder guard

**PASS** — 12 open ERP store preorders; 0 in initial batch; 0 published to Google channel.

## Store trust (live)

| Surface | HTTP | Footer / notes |
| --- | --- | --- |
| Returns & Refunds | 200 | Linked from footer helpful links |
| Shipping | 200 | Linked |
| Privacy | 200 | Footer policy link |
| Contact | 200 | Support email from Shopify `shop.email` / `contactEmail` shown on contact form section |
| Terms of Service | **404** | **No published Terms policy** — human decision required before MC |

**Terms inspect:** No public `/policies/terms-of-service`. Do not auto-publish legal text.

**Support email:** Shopify Admin `contactEmail` = store customer contact (same as `shop.email`). Display added on live Rise theme `sections/contact-form.liquid`.

## Shipping / weight

**NEEDS POST-CONNECTION VERIFICATION** — fixed/threshold Canada shipping; no product weight mass-edit.

## Outputs

- `merchant-center-google-publication-final.csv` — per-SKU Google pub + Vendor final state  
- Command: `php artisan merchant-center:preconnect --dry-run` | `--apply`

## Safe to connect Merchant Center next?

**NO** until **Terms of Service** is published (human-approved content) and registered in MC. Google publication scope and initial-batch Vendor work are **complete**.
