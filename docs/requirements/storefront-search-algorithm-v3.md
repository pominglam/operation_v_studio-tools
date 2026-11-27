# Storefront search algorithm v3 (taxonomy index)

**Status:** Implemented (ERP resolver + Maintenance card + theme assets). Live Rise is on **taxonomy_v3** after audit publish; revert via Maintenance if needed.

**Supersedes (behaviorally):** phrase whack-a-mole as the *primary* taxonomy path. **Keeps:** exact aliases, MS synonym catalog, title guards, product-token search, T&S hops as **layers on top of** the index.

**Related:** [storefront-search-algorithm-v2.md](./storefront-search-algorithm-v2.md) · [storefront-search-intent.md](./storefront-search-intent.md) · [storefront-search-aliases feature](../features/screens/storefront-search-aliases.md) · Theme manifest `ovs-shopify-theme/docs/storefront-search-intent.manifest.json`

---

## Goals

1. **One taxonomy index** built from ERP + shelf catalog so new franchises/series work without new PHP phrase rows.
2. **Same customer outcomes** as everything already whacked: v3 must pass the **existing golden corpus** (not a new parallel list).
3. **Operator control:** choose which resolver is **live on the storefront** from **Maintenance**, with compare-before-switch.

---

## Resolver modes (operator-facing)

| Mode ID | Label (Maintenance) | Customer behavior |
| --- | --- | --- |
| `legacy_v2` | Current (v2 phrases + lexicon) | Shipped today. Default until v3 is promoted. |
| `taxonomy_v3` | Taxonomy index (v3) | Index match → hop or filtered search; legacy maps are override/fallback only. |
| `shopify_native` | Shopify only (diagnostic) | Skip OVS resolver (telemetry still on). For A/B debugging only; not a long-term mode. |

**Live mode** is stored in `maintenance_notes` key `storefront_search_resolver` (JSON: `active_mode`, `updated_at`, `updated_by`).

**Storefront delivery:** extend publish pipeline to upsert `assets/ovs-search-runtime-config.js`:

```js
window.OVS_SEARCH_RUNTIME = Object.freeze({ resolver_mode: 'legacy_v2' | 'taxonomy_v3' | 'shopify_native', index_version: 1, published_at: '…' });
```

`layout/theme.liquid` loads this **before** `ovs-search-query-normalize.js`. Resolver reads `OVS_SEARCH_RUNTIME.resolver_mode` (default `legacy_v2` if asset missing).

Changing mode on Maintenance **does not** edit theme by itself until **Apply to storefront** (reuses Search aliases **Publish** path or a dedicated **Publish search runtime** button that only pushes runtime config + taxonomy index asset).

---

## Algorithm v3 (normative summary)

Same pipeline as v2 doc, but **taxonomy classification** comes from an **auto-built index**, not `config/storefront_search.php` phrase maps.

```
query → normalize → phrase/token scan against taxonomy_index (longest match)
  → classify tokens: taxonomy_* | product_name
  → branch:
       taxonomy only → compose collection URL (existing shelf / hub filter builder)
       product_name (+ optional taxonomy) → product-token / grade-kit / guards (unchanged)
       no confident match → fail-open Shopify
```

### Taxonomy index artifact

Built in ERP (`StorefrontSearchTaxonomyIndexBuilder`), published as part of lexicon publish:

- Source: distinct published catalogue values + `ModelKitShelfCatalog` / misc / workshop shelves (canonical fields only).
- Per entry: `dimension`, `canonical_value`, `match_keys[]` (labels, slug, tag tail, shelf title), `route` (path + query string).
- **No substring matching** inside unrelated product titles; `macross` is one token → franchise, never `cross` OR.

Index version bumps when schema changes; theme + ERP resolver share one JSON blob (embedded in `ovs-search-intent-lexicon.js` or sibling `ovs-search-taxonomy-index.js`).

### Legacy phrase maps

`taxonomy_only_collection_hops`, `series_browse_hop_keys_by_handle`, etc. become **override table** only when index + collision rules disagree. Shrink over time; do not delete until v3 regression is green.

---

## Regression: reuse what we already whacked

**Principle:** Tests assert **customer-visible contracts**, not internal `resolver_strategy` strings, so v3 can use `taxonomy_index_hop` while v2 used `compositional_shelf` if destination and purity match.

### Golden corpus (union, single registry)

| Source | Role |
| --- | --- |
| `App\Support\Storefront\StorefrontSearchIntentTier1Matrix` | Resolver + optional live HTTP expectations |
| `ovs-shopify-theme/docs/storefront-search-intent.manifest.json` | `submitCases`, `collectionHopCases`, `directNavCases`, mobile clones |
| Enabled rows in `storefront_search_aliases` | Exact-query alias smoke (subset in CLI) |

Do **not** fork a second manifest for v3. Extend matrix rows only when **new** behavior is required (e.g. `macross` franchise hop); existing rows must pass **both** modes until v3 replaces legacy.

### Dual-run CLI

Extend `php artisan storefront:search-intent-regression`:

| Flag | Behavior |
| --- | --- |
| (default) | Run **active** mode from `maintenance_notes` (or `legacy_v2` if unset) |
| `--resolver=legacy_v2` | Force legacy |
| `--resolver=taxonomy_v3` | Force v3 |
| `--compare` | Run both; output diff table (pass/pass, pass/fail, destination mismatch) |
| `--live` | Unchanged; uses active resolver for canonical query / hop |

**Compare output columns:** `query`, `legacy_pass`, `v3_pass`, `legacy_destination`, `v3_destination`, `legacy_forbidden_hits`, `v3_forbidden_hits`.

### Playwright

`npm run test:e2e:storefront-search-intent` runs against **live theme** `OVS_SEARCH_RUNTIME.resolver_mode` (no separate v3 spec).

Optional CI job: run e2e twice in staging (legacy theme push vs v3) before Maintenance allows promoting v3 on prod.

### ERP Maintenance: Search resolver card

New card on `/maintenance` (below Search aliases publish is OK; link to `/storefront/search-aliases`).

| Control | Action |
| --- | --- |
| **Active resolver** | Radio: Current (v2) / Taxonomy index (v3) / Shopify only (diagnostic) |
| **Save preference** | `PUT /api/v1/maintenance/storefront-search-resolver` → `maintenance_notes` |
| **Compare regression** | `POST /api/v1/maintenance/storefront-search-resolver/compare` → runs `--compare` server-side; returns summary + failing query list (no storefront write) |
| **Apply to storefront** | `POST /api/v1/maintenance/storefront-search-resolver/publish` → pushes `ovs-search-runtime-config.js` (+ taxonomy index if v3); disabled when compare shows regressions unless `force: true` (confirm dialog) |

**Promotion workflow (operator):**

1. Set active mode to **Taxonomy index (v3)** in ERP (stored only).
2. **Compare regression** until legacy_fail / v3_pass or acceptable diffs documented.
3. **Apply to storefront** (live Rise default).
4. Re-run Playwright search manifest on live.
5. Watch telemetry for 7 days; roll back via Maintenance → legacy_v2 + Apply.

---

## API (Maintenance)

| Method | Path | Notes |
| --- | --- | --- |
| GET | `/api/v1/maintenance/storefront-search-resolver` | `active_mode`, last compare summary (cached optional), last publish |
| PUT | `/api/v1/maintenance/storefront-search-resolver` | body `{ "active_mode": "legacy_v2" \| "taxonomy_v3" \| "shopify_native" }` |
| POST | `/api/v1/maintenance/storefront-search-resolver/compare` | body optional `{ "live": false }` |
| POST | `/api/v1/maintenance/storefront-search-resolver/publish` | body optional `{ "force": false }` |

---

## Implementation phases (when approved)

1. **Harness first:** `--compare` dual resolver against Tier1 + manifest case ids; no theme change.
2. **Index builder + v3 resolver** in ERP; theme JS branch on `taxonomy_v3`.
3. **Maintenance card** + runtime config publish.
4. **New matrix/manifest rows:** `macross`, `patlabor` (franchise purity); pass v3, then legacy or accept legacy fail until deprecation.
5. **Deprecate:** default Maintenance to `taxonomy_v3`; freeze new entries in `series_browse_hop_keys_by_handle` except collisions.

---

## Non-goals

- Per-query ERP aliases for franchises.
- Separate Playwright spec file for v3.
- Automatic flip to v3 without Maintenance **Apply** + compare.