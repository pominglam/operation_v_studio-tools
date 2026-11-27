# Storefront search intent (requirements)

**Status:** Phase 2 — **compositional shelf lexicon (MVP)** + **anonymous search telemetry** shipped in ERP/theme. Golden matrix remains the regression contract; extend as Shopify exports arrive.

**Algorithm v2 (shipped):** [storefront-search-algorithm-v2.md](./storefront-search-algorithm-v2.md) — tokenize → synonym kinds → name include → taxonomy filter; **taxonomy-only → collection hop**; name+taxonomy → `/search`.

**Related:** [storefront-search-aliases feature catalog](../features/screens/storefront-search-aliases.md) · [model-kit storefront shelves](./model-kit-storefront-shelves.md) · Theme resolver `ovs-shopify-theme/assets/ovs-search-query-normalize.js` · ERP `StorefrontSearchQueryNormalizeService`

---

## Problem

Customers type **nicknames, reversed word order, grades, and kit names** into storefront search. Today we combine:

1. **Exact whole-query aliases** (optional collection hop) — ERP → `ovs-search-query-aliases.js`
2. **Compositional lexicon** — shelf phrases + variants from `ModelKitShelfCatalog` → `ovs-search-intent-lexicon.js` (`StorefrontSearchIntentResolveService` / theme mirror)
3. **Product-title guards** — config list forces **search-only** (no shelf hop) for kit-name queries (`burning gundam`, …)
4. **Phrase shaping** — multi-word queries with a short token and/or `gundam`/`gunpla` → quoted Shopify `q`
5. **Telemetry** — theme POSTs submit / results / click events → `storefront_search_telemetry_events` (see below)

**Nav remains collection-only** per shelf policy; this doc covers **header search / predictive search / `/search`**, not mega menu links.

---

## Intent taxonomy

Classify every studied query into **one primary intent**. Secondary tags (e.g. `grade_series`) are optional.

| Code | Name | Customer goal | Preferred outcome | Example queries |
| --- | --- | --- | --- | --- |
| **P** | Product / kit title | Find specific MS or SKU family | **`/search`** with tight phrase; top results are title matches | `burning gundam`, `kamiki burning`, `nu gundam` |
| **S** | Series / franchise shelf | Browse a curated series line | **`/collections/{handle}`** when shelf exists in `ModelKitShelfCatalog` | `g gundam`, `gundam x`, `witch from mercury` |
| **G** | Grade / subline shelf | Browse a grade hub or subline | **Collection** when handle exists; else search with filters | `entry grade`, `high grade` (TBD aliases) |
| **B** | Brand / third-party shelf | Browse one manufacturer line | **Collection** (e.g. SNAA) | `snaa` |
| **L** | Product line (non-Gundam) | Browse 30MM, Moderoid, etc. | **Collection** or search per catalog | `30 minute missions`, `30mm` |
| **M** | Mixed grade + series | Narrow list, not full shelf | **Search** (future: guided filters) | `hg wing`, `real grade nu` |
| **A** | Ambiguous / broad | Explore catalog | **Search**; avoid wrong collection hop | `gunpla`, `plamo`, `gundam` |
| **V** | Variant / order | Same intent, different token order | **Same outcome as canonical form** | `x gundam` ↔ `gundam x`, `seed gundam` ↔ `gundam seed` |

---

## Decision table (search vs collection)

Use when adding or reviewing an ERP search alias (`destination_type = collection`).

| Condition | Route to collection? | Notes |
| --- | --- | --- |
| Query is **exact alias** and operator set **Exact-intent → collection** | **Yes** | Validate handle in Shopify; publish aliases asset. |
| Intent **P** — phrase appears in **multiple product titles** as the kit name | **No** | Phrase-shaped search only; do not hop to series shelf (see `burning gundam`). |
| Intent **S** — query matches series/franchise browse, **no** strong single-kit title dominance | **Yes** (if shelf exists) | Prefer alias cluster for word-order variants (**V**). |
| Intent **V** — reorder tokens to catalog canonical before alias lookup | **Follow canonical** | Not implemented yet; document in golden matrix until rule exists. |
| Intent **A** — single generic token | **No** | Fail-open search. |
| No alias; phrase shaping only | **Search** | Shopify `q` may be quoted; visible input stays unquoted. |

**Forbidden:** inferring shelves from fuzzy title search in theme Liquid or `/search?q=` in nav. Collections must remain **`/collections/{handle}`** from ERP taxonomy.

---

## Resolution pipeline (production)

1. Normalize phrase key (trim, lowercase, strip punctuation).
2. **Exact alias** → optional `exact_destination` + `canonical_query`.
3. **Product-title guard** → phrase-shaped search only.
4. **Compositional lexicon** — longest shelf phrase match; **series / brand / line / grade** slots route to `/collections/{handle}` on key hit (spoken names, parenthetical abbrevs, glued compact forms, primary tag short codes like `rg` / `30mf`); variants include **reversed two-token** titles and **`x gundam`** for Gundam X. Mixed grade+kit (`real grade nu`) stays on search.
5. **Phrase shape** — short token and/or ubiquitous `gundam`/`gunpla`.
6. Shopify search or collection navigation.

ERP: `StorefrontSearchIntentResolveService`. Theme: `ovs-search-query-normalize.js` (must stay in parity). Publish **Search aliases** pushes aliases + lexicon + telemetry config JS.

Fail-open: unknown queries behave as Dawn search; never block checkout or nav.

---

## Search telemetry (anonymous)

**Purpose:** Log every search submit, results count on `/search`, and product clicks from search results. Sessions with **submit + results** but **no click** flag candidate zero-intent or missing catalog rows (operator SQL / future UI).

| Event | When | Key fields |
| --- | --- | --- |
| `submit` | Header / predictive search form submit | `raw_query`, `shopify_q`, `resolver_strategy`, `destination_path` |
| `results` | `/search` page load (performed) | `raw_query`, `results_count` |
| `click` | Product link click on search results grid | `raw_query`, `product_handle`, `click_position` |

| Item | Value |
| --- | --- |
| POST | `/api/v1/storefront/search-telemetry` (bypasses external-access cookie; requires header) |
| Header | `X-Storefront-Search-Telemetry-Key: {STOREFRONT_SEARCH_TELEMETRY_PUBLIC_KEY}` |
| Body | `{ "events": [ { "event_uuid", "session_uuid", "event_type", ... } ] }` |
| Table | `storefront_search_telemetry_events` |
| Theme | `ovs-search-telemetry.js`, `ovs-search-telemetry-config.js` (from publish) |

**Enable:** set `STOREFRONT_SEARCH_TELEMETRY_PUBLIC_KEY` in ERP `.env`, run **Publish** on Search aliases, deploy theme Liquid/JS. Config uses `APP_URL` for `api_base`.

**Operator report:** `php artisan storefront:search-telemetry-report` (`--days=7`, `--limit=30`, `--json`) — top zero-result `raw_query` rows and queries where sessions saw `results_count > 0` but never emitted `click`.

---

## Taxonomy AND / product OR (Phase 0 contract)

**Taxonomy slots (AND between slots):** each slot that appears in the parsed query must match (ERP `mk:*` tags preferred; title rules as fallback).

**Phase 3 (partial — live):** `/search` product rows expose `data-ovs-mk-grade` (and related mk attrs via `ovs-model-kit-filter-data-attrs`). Mixed grade+product guard uses **tag grade when present**, else title heuristics — e.g. `mg` filter excludes `mk:grade:mgex` even when the title contains “MG”.

**Subline + kit (live):** queries like `verka nu` resolve to `subline_kit_search` — Shopify `q` becomes `nu ver ka`, filter key `ver_ka nu` matches `data-ovs-mk-sublines` + Nu/Ver.Ka in title. **Grade + product guard:** `mg god gundam` tries strict MG + God Gundam; if none match, storefront falls back to **God Gundam** product-guard results (there is no MG God Gundam in catalog).

| Slot | ERP / tag source |
| --- | --- |
| Grade | `grade` → `mk:grade:*` |
| Subline | `subline` → `mk:subline:*` (HGUC, Ver.Ka, …) |
| Series | `series` → `mk:series:*` / Gundam series shelves |
| Line | `product_line` → `mk:line:*` (Gunpla, 30MM, option parts, …) |
| Brand | third-party MK brand → brand shelves |
| Franchise | where distinct from series (usually folded into series shelves) |

**Product keywords (OR within a group):** kit / MS names and guard phrases — synonyms and variants match with **OR**; intersect taxonomy with **AND** when both appear (intent **M**).

| Example | Logic |
| --- | --- |
| `mg guncannon` | **grade(MG) AND product(guncannon)** — Shopify `q` uses kit token; theme filters titles |
| `real grade nu` | **grade(RG) AND product(nu)** — spoken grade phrase maps to `rg`; filter uses `rg nu`, Shopify `q` = `nu` |
| `hg wing` | **grade(HG) AND product(wing)** — same mixed-grade pipeline as abbreviations |
| `god gundam` | **product(god OR burning gundam)** — search-only guard |
| `gundam x` | **series shelf** — collection hop, not multi-slot AND on `/search` |

**Pass (Tier 1 live):** parsed slots satisfied; product group OR satisfied; no junk titles on page 1 after client purity filter (or simulated filter in CLI).

**Out of scope for taxonomy AND:** bare `gunpla` / `gundam` (**A**), ERP `vendor`, Tools & Supplies (`ts:*` — separate catalog).

---

## Regression automation (Phase 1)

| Layer | Command | Timing |
| --- | --- | --- |
| ERP resolver | `php artisan storefront:search-intent-regression` | **avg_ms** per resolve (Tier 1 matrix) |
| Live Shopify `/search` | `php artisan storefront:search-intent-regression --live` | **avg_ms / min / max** HTTP per row with `live` config |
| Pest (CI, no network) | `tests/Unit/Services/Storefront/StorefrontSearchIntentTier1RegressionTest.php` | resolver only |
| Playwright (live Rise) | `npm run test:e2e:storefront-search-intent` | Per-case **search_submit_to_ready_ms**; asserts min visible count, title purity (`titleMatch`), forbidden titles, guard DOM count parity, collection hops, direct URL landings, mobile `/search` clones |

Manifest (registry — add a row before shipping search behavior): `ovs-shopify-theme/docs/storefront-search-intent.manifest.json` — `submitCases`, `collectionHopCases`, `directNavCases`, `mobileTemplateSubmitCaseIds`. Workflow + operator flags: **`ovs-shopify-theme/docs/storefront-search-intent-regression.md`**.

| Manifest verify (no network) | `php artisan shopify:storefront-search-intent-manifest-verify` | Validates JSON, ids, theme assets; lists **`regressionReview.status: flagged`** cases |
| npm alias | `npm run verify:storefront-search-intent-manifest` | Same |

**Operator flag:** If a Playwright case fails but the contract is wrong or disputed, agents must **not** delete or weaken the case. Add `regressionReview: { "status": "flagged", "reason": "…" }` on that manifest row; Playwright skips until you clear the flag or update expectations.

**Storefront contract (2026-11-01):** `?q=` on `/search` is the only source of truth for visible search input, guard filtering, and result counts. No `sessionStorage` display side channel; no silent rewrite of `q` to a shorter canonical (grade/subline/phrase) except routing to an exact collection alias destination.

**Baseline (2026-10-31, local Docker → live Rise):** resolver **~1–2 ms** avg across 12 Tier 1 queries; live `/search` **~450–670 ms** per HTTP GET (grade+kit rows), aggregate avg **~550 ms**; Playwright submit→guard-ready typically **&lt;12 s** (includes navigation + Shopify HTML). Use `--json` on the Artisan command for resolver/live HTTP averages.

Tier 1 rows live in `App\Support\Storefront\StorefrontSearchIntentTier1Matrix` (extend before Tier 2 lexicon sweep).

```powershell
docker exec pricing-tool-php php artisan storefront:search-intent-regression
docker exec pricing-tool-php php artisan storefront:search-intent-regression --live
docker exec pricing-tool-php php artisan test tests/Unit/Services/Storefront/StorefrontSearchIntentTier1RegressionTest.php
```

---

## Golden query matrix

**How to use:** Each row is a regression contract. **Resolver** columns come from ERP preview (`StorefrontSearchQueryNormalizeService` + enabled alias rows). **Storefront (live)** is manual or scripted check on `operationvstudio.com` — refresh after alias publish.

**Legend — storefront status**

| Status | Meaning |
| --- | --- |
| **Pass** | Matches expected outcome on live Rise (2026-10-31 spot-check where noted). |
| **Fail** | Customer-visible wrong or empty vs expected. |
| **TBD** | Not spot-checked on live yet; resolver-only. |
| **Target** | Expected future behavior; not implemented. |

### Matrix (seed set v1)

| Query | Intent | Expected outcome | Resolver (alias / Shopify `q`) | Storefront | Notes |
| --- | --- | --- | --- | --- | --- |
| `snaa` | B | `/collections/snaa` | alias → SNAA, `/collections/snaa` | Pass | Brand shelf pilot. |
| `gundam x` | S | `/collections/gundam-x` | alias → Gundam X, `/collections/gundam-x` | Pass | |
| `after war gundam x` | S | `/collections/gundam-x` | alias → Gundam X, `/collections/gundam-x` | TBD | |
| `x gundam` | V + S | Same as `gundam x` | compositional → `/collections/gundam-x` | **Pass** (compositional MVP) | Lexicon variant key `x gundam`. |
| `g gundam` | S | `/collections/g-gundam` | alias → G Gundam, `/collections/g-gundam` | TBD | Franchise browse. |
| `burning gundam` | P | Search; ≥1 Burning-titled kit in results | phrase `"burning gundam"`, no alias | Pass (7 results) | Collection aliases removed 2026-10-31. |
| `god gundam` | P | Search; **only** God/Burning-titled kits (no Nobell/Shining/Vidar noise) | phrase `"god gundam"` + theme title guard filter | Pass | Shopify phrase alone is too loose; `ovs-search-guard-result-filter.js` hides non-matching titles. |
| `kamiki burning` | P | Search; Kamiki Burning kit visible | unshaped `kamiki burning` | TBD | No ubiquitous-token phrase rule. |
| `wing gundam zero` | P | Search; Wing Zero kits | phrase `"wing gundam zero"` | TBD | |
| `gundam seed` | S | `/collections/gundam-seed` or strong SEED search | phrase `"gundam seed"` | TBD | **Target:** series alias optional. |
| `seed gundam` | V + S | Same as `gundam seed` | phrase `"seed gundam"` | TBD | Order variant. |
| `witch from mercury` | S | `/collections/gundam-witch-from-mercury` | unshaped | TBD | **Target:** alias. |
| `hg wing` | M | Search; HG + Wing purity | phrase `"hg wing"` | TBD | |
| `mgex` | G | Search; MGEX kits, not random X matches | unshaped `mgex` | TBD | Single token; phrase rule N/A. |
| `30mm` | L | 30MM kits | unshaped | TBD | |
| `30 minute missions` | L | `/collections/30-minutes-missions` or search | phrase `"30 minute missions"` | TBD | |
| `nu gundam` | P | Search; Nu kits | phrase `"nu gundam"` | TBD | |
| `unicorn gundam` | P | Search; Unicorn kits | phrase `"unicorn gundam"` | TBD | |
| `char counterattack` | S | `/collections/gundam-chars-counterattack` or search | unshaped | TBD | |
| `entry grade` | G | `/collections/entry-grade-eg` | unshaped | TBD | **Target:** grade alias. |
| `real grade nu` | M | Search; RG Nu | phrase `"real grade nu"` | TBD | |
| `hgbf` | M | Search; Build Fighters HG | unshaped | TBD | |
| `build fighters` | S | `/collections/gundam-build-fighters` | unshaped | TBD | **Target:** alias. |
| `gunpla` | A | Broad search; no collection hop | unshaped | TBD | Policy: never route to `model-kits` from one token alone. |
| `plamo` | A | Define (all kits vs Gunpla) | unshaped | TBD | Operator decision. |

### Regenerating resolver columns

From repo root (Docker):

```powershell
docker exec pricing-tool-php php scripts/golden-search-intent-matrix.php
```

*(Add `scripts/golden-search-intent-matrix.php` when promoting seed script from research; until then use Search aliases **Preview** in ERP for ad hoc rows.)*

---

## Research workflow (Phase 1)

Fill and extend the matrix before bulk alias work.

| Step | Owner | Action |
| --- | --- | --- |
| 1 | Operator | Export **top searches** and **no-result searches** from Shopify Search & Discovery / Analytics (weekly during study). |
| 2 | Operator | Append high-volume queries as new golden rows; tag intent **P/S/G/…** using taxonomy above. |
| 3 | Dev/agent | Run ERP preview; record resolver columns; spot-check live URL and result count. |
| 4 | Operator | Mark **Pass/Fail**; failed rows become alias candidates or **Target** rules (variants, new shelves). |
| 5 | Dev | Implement only **Target** rows approved in chat/PR; publish aliases; re-run live column. |

**Analytics gap (known):** Theme emits `exact_search_intent_routed` only on collection hops. General search submit / zero-result events are **not** in ERP yet — Phase 2 instrumentation optional after matrix stabilizes.

---

## Implementation backlog (from seed matrix — not approved)

Prioritized by customer pain observed in study:

1. **V — `x gundam`:** alias key `x gundam` → same destination as `gundam x`, *or* commutative reorder before alias lookup.
2. **S — high-traffic series without aliases:** e.g. `witch from mercury`, `build fighters`, `gundam seed` (+ variants).
3. **G — grade shortcuts:** e.g. `entry grade` → `entry-grade-eg` (only if search volume justifies; nav already exposes grades).
4. **Copy — empty search state:** avoid doubled quotes when `search.terms` includes phrase-shaping quotes (theme `main-search.liquid` + locale).

Do **not** implement backlog items until operator confirms priority from Shopify export + matrix review.

---

## Version history

| Date | Change |
| --- | --- |
| 2026-10-31 | Initial taxonomy, decision table, seed golden matrix (26 queries); documents `x gundam` fail and `burning gundam` pass. |
| 2026-11-01 | Phase 0 AND/OR contract; Tier 1 matrix + `storefront:search-intent-regression` (resolver + live avg ms). |
| 2026-11-01 | Tier 1 live rows for `burning gundam` / `god gundam`; Playwright manifest + `test:e2e:storefront-search-intent`. |
| 2026-11-01 | Mixed grade+product: spoken grades (`real grade nu` → filter `rg nu`); short product tokens use full grade+product Shopify `q`; theme `filter_phrase_key` in guard filter. |
| 2026-11-01 | Phase 3 (partial): mk grade tags on search grid cards; guard filter + live regression use `data-ovs-mk-grade` when set. |
