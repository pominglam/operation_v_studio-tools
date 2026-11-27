# Storefront search algorithm v2 (draft → implementation contract)

**Status:** **Implemented (2026-11-04)** on live Rise + AI Dev (lexicon publish + theme search assets). Glue/cement title precision still parked (bare `glue`/`cement` → adhesives collection hop). Bare `stedi`/`dspiae` stay on `/search` until a spanning brand collection exists (type and brand+type hops work).

**Related:** [storefront-search-intent.md](./storefront-search-intent.md) (legacy Phase 2 pipeline + golden matrix) · [storefront-search-aliases feature catalog](../features/screens/storefront-search-aliases.md) · Theme: `ovs-search-query-normalize.js`, product-token / taxonomy search assets · Sims (analysis only): `scripts/simulate-draft-search-strategy.php`, `-v2.php`, `-ts.php`

**Replaces (when shipped):** ad-hoc mix of exact aliases + compositional shelf lexicon + product-title guards + product-token index as the *primary* intent path. Exact aliases and telemetry remain supporting layers.

---

## Goals

1. Match **customer search intent** for model kits and Tools & Supplies with one algorithm.
2. Prefer **collection pages** when the query is **taxonomy-only**.
3. Prefer **search results** when any token is a **product / kit / attribute name**.
4. Accept ~**5%** residual noise; tune from telemetry and operator review — not perfection before ship.

---

## Pipeline (normative)

```
raw query
  → normalize (lowercase; hyphen "-" → space; strip most punctuation; ν → nu)
  → recognize curated multi-word phrases (taxonomy first, then known kit phrases)
  → tokenize remaining words
  → expand synonyms (typed — see below); flag expansions as synonyms
  → classify each token/phrase: product_name | taxonomy_* 
  → branch:
       A) ALL tokens taxonomy_*  → collection hop filtered by those values
       B) ≥1 product_name        → include by name → filter by taxonomy → /search
```

### Step detail

| Step | Rule |
| --- | --- |
| **Normalize** | Trim; lowercase; `-` is a word break; compact forms may still hit synonym keys. |
| **Phrases** | Longest-first. **Must** cover stable taxonomy phrases (`real grade`, `panel liner`, `ver ka`, `stardust memory`, `30 minutes`, …). Kit name phrases (`z gundam`, `god gundam`) only where token-split fails; **do not** try to phrase-table every new kit — rely on tokens + MS synonym catalog. |
| **Synonyms** | See [Synonym kinds](#synonym-kinds). Same-thing / MS-family expand for **include**. Shelf/hypernym words classify as taxonomy type — do not OR into unrelated titles. |
| **Classify** | Known grade / subline / line / series / brand / T&S type-shelf → `taxonomy_*`. Else → `product_name`. Brand match uses **manufacturer / brand / shelf membership**, not title substring alone. |
| **Include (search path)** | Product must match **every** product-name group (**AND** across groups). Within a group: query token **OR** same-thing/MS-family synonyms (**OR**). |
| **Filter (search path)** | Product must match **every** taxonomy group present (**AND**). Within a group: aliases/synonyms (**OR**). |
| **Hop (taxonomy-only)** | Zero `product_name` tokens → navigate to `/collections/{handle}` (or hub + filter params) for the resolved taxonomy value(s). Multiple taxonomy tokens → **combined** collection filters (e.g. `stedi` + `markers`). If a dedicated brand collection is missing (e.g. Koto), hop to **model-kits** (or the right department hub) **filtered by that brand**. Do **not** leave taxonomy-only queries on `/search`. |
| **Fail-open** | Unknown queries → normal Dawn `/search`; never block checkout or nav. |

### Destination examples

| Query | Classification | Destination |
| --- | --- | --- |
| `koto` | brand | Collection: Koto/Kotobukiya shelf if exists; else model-kits filtered to Koto |
| `stedi` | brand | Stedi tools/supplies collection (or brand filter) |
| `real grade` | grade | RG collection |
| `panel liner` | type | Panel liners shelf |
| `stedi markers` | brand + type | Collection with **both** filters |
| `dspiae paint` | brand + type | Collection with both filters |
| `nu hg` / `hg nu` | name + grade | **Search** — Nu kits ∩ HG (order-independent) |
| `fluorescent paint` | name + type | **Search** — tolerable fluorescent ∩ paint-dept/type |
| `zeta` / `z-gundam` | name (+ phrase/syn) | **Search** — Zeta / Lightning Z / Z Gundam family |
| `hinu` | name | **Search** — Hi-Nu / Hi-v only (**not** plain Nu) |
| `god gundam` / `burning gundam` | name (same MS) | **Search** — God ↔ Burning synonyms |
| `glue` | type (parked precision) | Collection → adhesives shelf; title synonyms refined later |

---

## Synonym kinds

| Kind | Meaning | Examples | Use |
| --- | --- | --- | --- |
| **Same thing** | Typo, EN/JP, nickname for the same item | `scribbers`→`scriber`; God↔Burning; Zephyranthes↔GP01; `panel line`→`panel liner` | OR inside name (or type alias) group |
| **Same MS family** | Same mobile suit line / variants | `zeta`↔`z gundam`↔Lightning Z | OR inside name group |
| **Shelf / hypernym** | Broader category | `glue`→`adhesive` as title OR (pulls sandpaper) | **Do not** blind-OR into titles; map bare token → taxonomy type / adhesives shelf |

**Hi-Nu ≠ Nu:** different mobile suits. `hinu` / Hi-v must **not** expand into plain Nu needles.

**Parked:** `glue` / `cement` / `adhesive` title-synonym width — v1 hops bare `glue`/`cement` to adhesives shelf; refine later.

---

## Data sources

| Signal | Source |
| --- | --- |
| Kit nicknames / MS orthography | `StorefrontSearchMsSynonymCatalog` / lexicon `ms_synonym_groups` |
| Grade / series / line / brand shelves | `ModelKitShelfCatalog`, misc/workshop catalogs, existing collection handles |
| T&S type shelves | `workshop_shelf` / type / department + Tools & Supplies collection filters |
| Brand membership | ERP `manufacturer` / `brand` / shelf tags — **not** title substring (avoids `koto`⊂`MIKOTO`) |
| Product titles | Shopify/ERP description for name include on `/search` |

---

## Explicit non-goals (v1)

- Perfect ranking among large brand result sets (e.g. 200 Stedi hits on a collection).
- Phrase entry for every new Bandai kit title.
- Zero false positives (5% tolerance; fix from telemetry).
- Replacing mega-menu nav (still absolute `/collections/{handle}` only).

---

## Migration notes (for implementers)

- Taxonomy-only hops supersede “stay on `/search` with a brand title filter” for bare brand/type/grade queries.
- Mixed grade+kit stays on search (already partially live); make **order-independent** and drive include→filter from this contract.
- Product-token path and MS synonym catalog remain the kit-name recall engine; wire classify→include to the same synonym typing rules.
- Keep publish path: ERP lexicon/aliases → theme assets; ERP/theme resolver parity.
- Update `ovs-shopify-theme/docs/storefront-search-intent.manifest.json` + Tier 1 matrix in the same change set as behavior.

---

## Test plan

### A. Intent contracts (must write before coding each slice)

For every case below: **When** [query on live Rise] **→ expect** [destination + visible outcome].

### B. Offline simulation (pre-merge, no theme required)

| Suite | Command / artifact | Pass bar |
| --- | --- | --- |
| MK product + hop | Extend `scripts/simulate-draft-search-strategy-v2.php` (or successor service tests) | Product cases match contracts; taxonomy-only → hop signal |
| T&S | `scripts/simulate-draft-search-strategy-ts.php` | Brand/type/combo; no title-substring brand false hop blockers |
| Synonym typing | Unit: same-thing expands; hypernym does **not** OR into sandpaper for `glue` title path | Explicit assertions |

### C. Resolver / ERP regression

```powershell
docker exec pricing-tool-php php artisan storefront:search-intent-regression
docker exec pricing-tool-php php artisan storefront:search-intent-regression --live
```

Extend `StorefrontSearchIntentTier1Matrix` (+ Pest unit mirror if present) with v2 rows before ship.

### D. Manifest + Playwright (live Rise — default)

Registry: `ovs-shopify-theme/docs/storefront-search-intent.manifest.json`

```powershell
npm run test:e2e:storefront-search-intent
```

**Minimum new/updated rows:**

| Case | Expect |
| --- | --- |
| `zeta`, `z-gundam`, `z gundam` | Search; Zeta + Lightning Z family; not series hop |
| `hinu` | Search; Hi-Nu/Hi-v only; plain Nu absent |
| `nu hg` and `hg nu` | Search; same HG Nu set; order-independent |
| `god gundam` / `burning gundam` | Search; shared God/Burning set |
| `gp01` / `zephyranthes` | Search; GP-01 family |
| `koto` (or `kotobukiya`) | **Collection** hop (brand shelf or model-kits + brand filter) — not `/search` |
| `stedi`, `real grade`, `panel liner` | Collection hop (taxonomy-only) |
| `stedi markers` | Collection with brand+type (or documented dual filter) |
| `dspiae paint` | Collection brand+type |
| `fluorescent paint` | Search; fluorescent hits tolerable |
| `scribbers` | Scriber/scribing shelf or search with scriber family — no crash; document destination |
| `keroro` | Search; Keroro kits (product name) |

Assert: path (`/search` vs `/collections/…`), min visible count, title purity / forbidden noise, listing CTAs where required, no orphan pagination on empty filtered grids.

### E. Browser QA (agent — before handoff)

| Viewport | Checks |
| --- | --- |
| Desktop ≥990px | Submit header search for ≥1 row per class: taxonomy-only hop, name-only search, name+grade search, T&S brand hop, T&S brand+type |
| Mobile ≤749px | Same submits from drawer/header search; landing layout normal |

Hard refresh after theme push. Live Rise (`operationvstudio.com`, no `preview_theme_id`) unless operator asks dest.

### F. Telemetry follow-up (post-ship, ongoing)

```powershell
php artisan storefront:search-telemetry-report --days=7
```

Triage zero-result queries and results-with-no-click; feed synonym / phrase / brand-shelf fixes within 5% tolerance.

### G. Retest loop

Per workspace rule: after implementation, **3 full iterations** over the changed search case set (MK + T&S contracts above). Fix → retest full set each iteration.

### H. Layout / visual gate

UI-visible search landings require **`### Layout verification`** (mobile + desktop screenshots of search grid or collection landing) before verified handoff.

---

## Operator sign-off checklist (pre-implement)

- [x] Synonym kinds agreed (same-thing / MS-family / shelf hypernym)
- [x] Brand taxonomy-only → collection (Koto rule)
- [x] Taxonomy phrases curated; kit phrases only when split fails
- [x] ~5% error tolerance + telemetry tuning
- [x] Taxonomy-only → collection; any product_name → search
- [ ] Glue/cement title precision parked for later
- [ ] Operator says **go** to implement (live Rise default)

---

## Revision history

| Date | Change |
| --- | --- |
| 2026-11-04 | Spec locked from draft strategy sims + operator clarifications; test plan added; implementation not started. |
