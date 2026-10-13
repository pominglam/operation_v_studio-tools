# Terms of Service — publish status (2026-10-09)

## Prepared

- Final HTML body: `docs/planning/terms-of-service-published-body.html`
- Last updated in body: **2026-10-09**
- Shipping dollar amounts **removed** from Terms (reference Pickup & Shipping only)
- Publish script: `php scripts/shop-publish-terms-of-service.php` (GraphQL `shopPolicyUpdate`, type `TERMS_OF_SERVICE`)

## Blocker encountered

Shopify returned **`write_legal_policies` access scope required**. The stored OAuth token did not include that scope.

## Remediation applied (not sufficient alone)

- Added `write_legal_policies` to `SHOPIFY_OAUTH_SCOPES` in container `.env` and `.env.example`
- Ran `php artisan config:clear`

## Operator step (one time)

1. Open **https://ovs.centredentairevsl.com/shopify/oauth/install** while logged into Shopify Admin for **8hvgpj-bc.myshopify.com** and approve the updated scopes.
2. Run: `docker exec pricing-tool-php php scripts/shop-publish-terms-of-service.php`
3. Verify **https://operationvstudio.com/policies/terms-of-service** returns **200** and footer lists Terms of Service.

**Alternative (no API):** Shopify Admin → Settings → Policies → Terms of service → paste HTML from `terms-of-service-published-body.html` → Save.

## Not changed

Google publication, products, ERP, other policy pages, Merchant Center connection.
