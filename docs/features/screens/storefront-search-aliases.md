# Storefront → Search aliases

ERP-managed **exact whole-query** storefront search normalization and optional **exact-intent collection routing** (V2 payload). Publishes enabled aliases to a Shopify theme asset; the storefront resolver is fail-open.

**Intent taxonomy & golden query matrix:** [storefront-search-intent.md](../../requirements/storefront-search-intent.md) (research / regression contracts).

**Algorithm v2 (shipped 2026-11-04):** [storefront-search-algorithm-v2.md](../../requirements/storefront-search-algorithm-v2.md) — taxonomy-only collection hops (`panel liner`, `glue`, `stedi markers`, …); order-independent grade+kit (`nu hg`≡`hg nu`); MS synonym typing (Hi-Nu≠Nu, God↔Burning); `koto`→Kotobukiya. Lexicon payload includes `taxonomy_only_collection_hops`.

**Tier 1 regression CLI:** `php artisan storefront:search-intent-regression` (resolver avg ms); add `--live` for live `/search` HTTP avg/min/max ms. Matrix: `App\Support\Storefront\StorefrontSearchIntentTier1Matrix`.

**Telemetry report CLI:** `php artisan storefront:search-telemetry-report` (default last 7 days) — zero-result queries and sessions with results but no click; `--json` for machine output.

**Storefront search regression (manifest + Playwright):** See **`ovs-shopify-theme/docs/storefront-search-intent-regression.md`**. Commands: `npm run verify:storefront-search-intent-manifest`, `npm run test:e2e:storefront-search-intent` — reads `ovs-shopify-theme/docs/storefront-search-intent.manifest.json` (submit + collection-hop + direct-nav + mobile clones). Disputed cases: **`regressionReview.status: flagged`** (skipped until operator clears). Asserts visible counts, title purity, forbidden noise, guard DOM parity, **listing CTAs**, product-token pagination, empty-state copy, and taxonomy hops on live Rise.

**Taxonomy shelf hops:** Lexicon keys include spoken titles (strip parentheticals), glued compact forms (`realgrade`), primary tag short codes (`rg`, `30mf`), and handle phrases. Grade/series/brand/line key hits route to `/collections/{handle}`; mixed grade+kit (`real grade nu`) stays on search.

**Grade-only browse on `/search`:** Config `storefront_search.grade_only_browse_by_phrase_key` (e.g. `re100`, `re 100` → MK grade `re`) resolves to `grade_only_search` and lists every RE/100 kit from the MK index — not a fuzzy product-token match on `"re100"`.

## SPA

| Item | Value |
| --- | --- |
| Route | `/storefront/search-aliases` (`storefront-search-aliases`) |
| Page | `resources/js/pages/StorefrontSearchAliasesPage.vue` |
| Nav | **Storefront** → Search aliases (`navCatalog.ts`) |

## Operator actions

- **List** — alias, canonical query, enabled, notes, updated, publication status (`published` \| `changes_not_published` \| `publication_failed`).
- **Add / Edit** — alias + canonical query + enabled + optional notes; **Exact-intent behavior**: normal search vs route exact standalone query to a **collection handle** (validated in Shopify Admin, Online Store channel).
- **Enable / disable** — inline toggle (PUT).
- **Delete** — confirm dialog, then DELETE.
- **Publish** — pushes enabled aliases to configured Shopify theme(s) as `assets/ovs-search-query-aliases.js`; mirrors file into `ovs-shopify-theme` when sibling repo present.
- **Preview / test** — POST preview with sample query; uses **enabled DB rows** (no Shopify call).

## API (`routes/api.php`)

| Method | Path |
| --- | --- |
| GET | `/api/v1/storefront/search-aliases` |
| POST | `/api/v1/storefront/search-aliases` |
| PUT | `/api/v1/storefront/search-aliases/{id}` |
| DELETE | `/api/v1/storefront/search-aliases/{id}` |
| POST | `/api/v1/storefront/search-aliases/preview` body `{ "query": "…" }` |
| POST | `/api/v1/storefront/search-aliases/publish` |

## Rules

- Match **entire trimmed query** only (case-insensitive alias key); no substring or token rewriting.
- Alias uniqueness: `alias_key` = trim + lowercase; duplicates rejected across case/whitespace.
- `snaa` → `SNAA` is valid even though keys collide when alias equals canonical spelling differently cased.

## Storefront (Shopify theme)

| Asset | Role |
| --- | --- |
| `assets/ovs-search-query-aliases.js` | Published V2 payload `window.OVS_SEARCH_QUERY_ALIASES` (`version`, `aliases` with `canonical_query` + optional `exact_destination`) |
| `assets/ovs-search-intent-lexicon.js` | Compositional shelf phrases + product-title guards + **`ms_synonym_groups`** (catalog MS nicknames / orthography for product-token recall) (`window.OVS_SEARCH_INTENT_LEXICON`) |
| `assets/ovs-search-telemetry-config.js` | Telemetry endpoint + public key (`window.OVS_SEARCH_TELEMETRY`) |
| `assets/ovs-search-query-normalize.js` | Resolver: alias → compositional shelf → phrase shape |
| `assets/ovs-search-guard-result-filter.js` | Grade/subline/product-guard purity on `/search` cards |
| `assets/ovs-storefront-taxonomy-search.js` | MK index taxonomy filter + reorder on `/search` (uses `#ovs-mk-index-cache` on `main-search`) |
| `assets/ovs-storefront-product-token-search.js` | Kit-name / MS-token queries (`product_token_search`): MK index is source of truth (incl. sold-out); replaces Shopify page-1 grid; `ovs_mk_page` pagination; skips taxonomy strip. Theme gate must stay in parity with ERP `StorefrontSearchProductTokenQuery` (single tokens after hop/guard exclusions). |
| `assets/ovs-search-telemetry.js` | Submit / results / click logging to ERP |
| `layout/theme.liquid` | Loads assets above + guard + taxonomy search |

Config: `config/shopify.php` → `search_query_aliases.*`; `config/storefront_search.php` → telemetry + guards + lexicon filename.

**Publish** upserts aliases + lexicon + telemetry config to configured theme IDs. Local mirror: `php scripts/export-search-theme-assets.php`.

**MS synonym catalog:** `config/storefront_search_ms_synonyms.php` (236 groups from nickname research via `php scripts/build-ms-synonym-catalog.php`). Exported on lexicon publish as `ms_synonym_groups`. Product-token search expands query keys → title needles (e.g. `zeta` → `z gundam` / `lightning z`; `zz` → `fazz` / Full Armor ZZ) so catalog orthography variants match without series hops. Short tokens `nu` / `zz` are allowlisted for product-token strategy. Re-run the build script after nickname research updates, then republish lexicon + push `ovs-storefront-product-token-search.js` / `ovs-search-query-normalize.js`.

## Search telemetry (ERP)

| Method | Path |
| --- | --- |
| POST | `/api/v1/storefront/search-telemetry` |

Header `X-Storefront-Search-Telemetry-Key` must match `STOREFRONT_SEARCH_TELEMETRY_PUBLIC_KEY`. Events persist to `storefront_search_telemetry_events`. See [storefront-search-intent.md](../../requirements/storefront-search-intent.md).

Preview API includes `resolver_strategy` and `resolver_payload` (compositional MVP).

## Publication status

Compares latest `storefront_search_alias_publications.published_payload_hash` to hash of current enabled rows (includes destination fields). Storefront reader accepts legacy V1 string entries during transition. Failed publish sets `last_publish_error` on latest publication row; does not clear last-good Shopify asset on failure.

## Exact-intent routing

- Whole trimmed query must match `alias_key` (case-insensitive).
- Destination path is same-origin `/collections/{handle}` only.
- Analytics: `exact_search_intent_routed` via `dataLayer` when present (no UTMs).
- Franchise browse: `g gundam` → `/collections/g-gundam`.
- **Series browse hops** (lexicon): era/subtitle keys such as `0083`, `stardust memory`, `witch from mercury` → matching `gundam-*` series collections (`config/storefront_search.php` → `series_browse_hop_keys_by_handle`).
- **Product-name / MS-shaped queries** (`burning gundam`, `god gundam`, `unicorn gundam`, `gundam x`, `wing gundam`, …) use **normal search** only — listed in `product_title_guard_phrases`; guards run **before** alias collection hops.

## Phrase shaping (theme + ERP preview parity)

When **no** exact alias matches, `ovs-search-query-normalize.js` / `StorefrontSearchQueryNormalizeService` may rewrite the query before Shopify search:

- Multi-word (≥2 tokens) **and** either:
  - at least one token with significant length ≤ 2 (letters/digits only) → `gundam x` → `"gundam x"`, or
  - at least one **ubiquitous catalog token** (`gundam`, `gunpla`) → `burning gundam` → `"burning gundam"`.
- Skips already-quoted queries, field syntax (`title:…`), and `AND` / `OR` / `NOT` operators.
- Applied on full-search submit, direct `/search?q=` load, and predictive search term normalization.
- Purpose: stop ultra-short tokens (especially `x`) from partial-matching inside titles/tags (`MGEX`, `XXXG`, `mk:series:…_x`), and stop store-generic words like `gundam` from flooding multi-word kit searches via AND + semantic expansion.
- Customer-visible search inputs and result copy stay **unquoted**; quotes exist only on the Shopify `q` URL/API value.

## Related tests

- `tests/Unit/Services/Storefront/StorefrontSearchQueryNormalizeServiceTest.php`
- `tests/Feature/Services/Storefront/StorefrontSearchAliasPayloadBuilderTest.php`
- `tests/Feature/Services/Storefront/StorefrontSearchAliasPublishServiceTest.php`
- `tests/Feature/Api/V1/StorefrontSearchAliasesTest.php`
