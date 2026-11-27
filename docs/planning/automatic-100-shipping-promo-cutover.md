# Automatic $100 free-shipping promo — cutover & rollback

**Merchant Center ID:** 5872607872  
**Date:** 2026-10-16  
**Permanent Shopify shipping (unchanged):** $15 CAD flat Canada · free at **$200+** before tax · free pickup  

**Limited-time overlay:** automatic free shipping at **$100+** before tax (Canada), no code.

---

## 1. Verify FREESHIPPING100 (before changes)

In **Shopify Admin → Discounts → FREESHIPPING100**, record:

| Field | Expected / note |
| --- | --- |
| Type | Free shipping |
| Minimum purchase | **$100** merchandise (confirm before tax matches automatic promo) |
| Markets | **Canada** (confirm no unintended ROW) |
| Customer eligibility | All customers (confirm) |
| Combinations | Match automatic promo (order / product / shipping) |
| Usage limits | Note current limits |
| Active dates | Note start/end |
| Shipping rates | Which rates discount applies to (standard only vs all) |
| Exclusions | Products/collections excluded from discount, if any |

**ERP OAuth:** Admin API requires `read_discounts` and `write_discounts` on `SHOPIFY_OAUTH_SCOPES` plus re-install (`GET /shopify/oauth/install`). Without scopes, use Admin UI only (`scripts/shopify-discount-raw-query.php` documents the scope error).

---

## 2. Create automatic free shipping (Shopify Admin)

**Discounts → Create discount → Free shipping → Automatic**

| Setting | Value |
| --- | --- |
| Title | `Limited-time free shipping $100+ CA` (internal) |
| Countries | Canada only |
| Minimum purchase | **$100** (same basis as FREESHIPPING100) |
| Combinations | Mirror FREESHIPPING100 |
| Active dates | Promo window (or no end until rollback) |

Do **not** change **Settings → Shipping and delivery** carrier rates ($15 / $200+ automatic).

---

## 3. Checkout verification matrix (no paid order)

Use a Canadian address in checkout. Confirm **shipping line** (not merchandise subtotal alone):

| Merchandise subtotal (before tax) | Expected shipping (ship) |
| --- | --- |
| ~$50 | **$15** |
| $99.99 | **$15** |
| $100.00 | **Free** (automatic discount) |
| $150 | **Free** |
| $199.99 | **Free** |
| $200+ | **Free** (native $200+ rule or discount; customer pays $0 ship) |
| Pickup | **Free** (pickup; do not show ship savings as pickup benefit) |

Also verify excluded postal codes / unavailable shipping still fail as today.

**Preorders:** Build cart with an open store-preorder deposit line; confirm shipping on deposit vs policy (combined shipment). Document actual checkout behavior before marketing deposit carts as promo-eligible.

---

## 4. Disable FREESHIPPING100

**Only after** automatic promo passes the matrix:

**Discounts → FREESHIPPING100 → Deactivate** (or delete if no longer needed).

Do not run manual code and automatic promo together.

---

## 5. Storefront (theme)

| Surface | Source |
| --- | --- |
| Announcement | `sections/header-group.json` |
| PDP | `sections/main-product.liquid` + `templates/product.json` |
| Cart drawer / page | `snippets/ovs-cart-shipping-promo.liquid` |
| Toggle off promo UX | Theme settings → Cart → **OPV limited shipping promo** (`ovs_limited_shipping_promo_enabled`) |

Push live: `scripts/push-theme-automatic-100-shipping-promo.php` with `SHOPIFY_LIVE_THEME_APPROVED=1`.

---

## 6. Merchant Center (5872607872) — manual

**While promo is active**, update **Shipping** for Canada (same service / transit / handling as today):

| Order value | Shipping |
| --- | --- |
| Under **$100** | **$15 CAD** |
| **$100+** | **FREE** |

**Do not change:** product feed URL, Google Ads, Found by Google, Shopify Product Sync, direct XML feed generator.

After edit: **Tools → Shipping & returns** (or account shipping settings) → confirm preview shows $100 breakpoint.

---

## 7. Rollback (promo ends)

1. **Shopify:** Deactivate automatic `$100+` free shipping discount.
2. **Shopify:** Re-enable FREESHIPPING100 only if returning to code-based promo (optional).
3. **Theme:** Set `ovs_limited_shipping_promo_enabled` false; restore announcement to evergreen or $200+ messaging; restore PDP promo line to non-promo copy.
4. **Merchant Center:** Restore Canada shipping to **under $200 → $15**, **$200+ → FREE**.
5. **Verify:** Checkout at $99.99 → $15, $150 → $15 (without code), $200+ → free; GMC preview matches.

---

## 8. Programmatic cutover (optional)

After OAuth includes `read_discounts,write_discounts`:

```powershell
docker exec pricing-tool-php php scripts/shopify-shipping-promo-cutover.php --dry-run
docker exec pricing-tool-php php scripts/shopify-shipping-promo-cutover.php --apply
```

See script header for flags (`--deactivate-code`).
