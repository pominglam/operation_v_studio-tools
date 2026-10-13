# MODEL KIT INDEXABLE CATEGORY PLAN

Read-only planning artifact (2026-10-03). Theme SEO Foundation #1 and gap audit completed separately. ERP taxonomy cleanup ongoing.

**PRODUCTION CHANGES MADE: NO**

---

## Executive summary

Operation V already has **~76 ERP-provisioned model-kit smart collections** (`ModelKitShelfCatalog`) wired into the **OVS model-kit filter engine** (`ovs_mk_filter_handles_csv`, profiles, shelf defaults). The mega menu still sends **75 of ~80 links** to `/collections/model-kits?ovs_mk_*` instead of those shelves.

**Recommended direction:** treat each stable shelf as its **canonical URL** (`/collections/{existing-handle}`), keep the **same grid + filters + index**, add **301s from hub filter URLs** after nav cutover, and finish **taxonomy/tag alignment** so empty or tiny shelves fill in.

**Counts:** Shopify `productsCount` used for indexation (customer-visible). ERP classifier counts were **misaligned** with Shopify during cleanup (`published_on_shopify` / resolver vs live tags) — treat ERP depth as **provisional**.

---

## 1. Mega menu inventory

**Source:** `ovs-shopify-theme/snippets/ovs-model-kits-mega-menu-poc.liquid` (live homepage mega block matches: **80** `href`s).

**ERP mirror:** `ModelKitCollectionFilterHubNavigation` → **87** shelf prefilters (same URLs if regenerated via `liquidUrlCaptureBlock()`).

| Section | Role | Example labels |
| --- | --- | --- |
| Start / topline | CTAs | New arrivals, Shop model kits, Beginner kits |
| Gunpla grades | Grade / subline | EG, SD (+7), HG (+6), RG, MG (+4), PG, RE/100, FM, Mega Size, Option parts, Action bases |
| Gundam series | UC / AU hubs + leaves | Universal Century (+9), Alternate universes (+10) |
| 30 Minutes Label | Product line | 30MM, 30MS, 30MF, 30MP, Option parts |
| Other series | Franchise | Pokémon, Keroro, Armored Core, SRW, Evangelion, Others (+11) |
| Other model kits | Brand line | SNAA, Kotobukiya, Moderoid, PLAMAX, MechatroWeGo, Figure-rise |

**Per-entry pattern (typical filter link):**

| Field | Example (HG) |
| --- | --- |
| Group | Gunpla grades |
| Label | High Grade |
| href | `/collections/model-kits?ovs_mk_grade=hg` |
| Dimension | `ovs_mk_grade` |
| Values | `hg` (single) |
| Multi-value | Comma-separated where noted (e.g. SEED shelf: 5 series keys; Other UC: 14 series) |
| Fixed `/collections/...` | **No** (hub filter) |
| HTTP | **200** (hub loads; filters client-side) |

**Fixed collection links today (5 paths, 6 labels):**

| Label | href | Exists (Shopify) | Notes |
| --- | --- | --- | --- |
| Shop model kits | `/collections/model-kits` | Yes (866) | Hub + gunpla pool index |
| Beginner kits | `/collections/beginner-kits` | Yes (484) | Price rule, not `mk:*` |
| Option parts | `/collections/gunpla-option-parts` | Yes | Already absolute in ERP `ABSOLUTE_SHELF_HANDLES` |
| Action bases | `/collections/action-base` | Yes | Same |
| Figure-rise | `/collections/figure-rise` | Yes (6) | Same |

**Examples (filter-only today, shelf already exists):**

| Label | Current URL | Dimension / values |
| --- | --- | --- |
| Entry Grade | `?ovs_mk_grade=eg` | grade: `eg` |
| MGEX | `?ovs_mk_grade=mgex` | grade: `mgex` |
| Gundam Wing | `?ovs_mk_series=gundam_wing,gundam_wing__endless_waltz` | series: 2 |
| Universal Century (hub) | `?ovs_mk_series=uc-all` | series: synthetic UC rollup |
| 30 Minutes Missions | `?ovs_mk_line=30mm` | line: `30mm` |
| Pokémon | `?ovs_mk_franchise=pokemon` | franchise: `pokemon` |
| SNAA | `?ovs_mk_franchise=snaa` | franchise: `snaa` |
| Others (rollup) | `?ovs_mk_franchise=…&ovs_mk_line=eureka_seven` | **multi-dimension** (franchise OR + line) |

**Broken / 404:** No mega-menu **href** returned 404 (hub and fixed paths **200**). **Gap:** menu points at grades **RE/100** and **Full Mechanics** via hub filters, but **no Shopify collections** `re-100` / `full-mechanics` yet (`mega-size` exists but **0** products).

**Duplicate concepts:**

- **`model-kits` (866)** vs legacy **`gunpla` (564)** — both exist; nav uses **model-kits** only. Risk if SEO targets `gunpla`.
- **MG hub filter** (`grade=mg`) vs shelves **master-grade-mg** (OR mg/mgex/mgsd), **mg-standard**, **mgex**, **mgsd**.
- **UC hub** vs **hg-universal-century** vs per-series leaves.
- **other-series** shelf vs **Others** mega URL (multi-filter) vs individual franchise shelves.

---

## 2. Existing real collections vs menu

**Shopify:** All **76** handles in `scripts/audit-mk-mega-menu-shopify-collections.php` **exist**. **None missing** from that list.

**Not in that audit list but relevant:**

| Handle | In mega menu | Shopify |
| --- | --- | --- |
| `re-100` | Yes (filter) | **Missing** |
| `full-mechanics` | Yes (filter) | **Missing** |
| `mega-size` | Yes (filter) | Exists, **0** products |
| `gunpla` | No | Exists, **564** (legacy overlap) |

**Empty Shopify collections (0 products):** `gundam-other-au-series`, `gundam-hathaway`, `gundam-iron-blooded-orphans`, `gundam-x`, `sakura-wars`, `mega-size` (and possibly more tiny).

**Collections exist but menu still uses filter URL:** **~75 entries** (all catalog shelves except the 5 fixed paths above).

**Model-kit storefront system:** Any handle in `ovs-model-kit-filter-handles.liquid` uses custom grid, OVS index, filters, profiles — **already true for all catalog shelves**, not for `beginner-kits` alone (price collection).

**Handle naming:** ERP canonical handles are **`high-grade-hg`**, **`real-grade-rg`**, **`gundam-wing`**, **`30-minutes-missions`** — not the shorter examples in the brief (`/collections/high-grade`). Prefer **existing handles** unless a deliberate rename + redirect project is approved.

---

## 3. Current inventory depth (provisional)

**Method:** Shopify `productsCount` (primary); ERP `ProductStorefrontClassifier` vs `published_on_shopify` **not reliable** until taxonomy cleanup.

**Hub:** `model-kits` **866** published in collection.

**Sample depths (Shopify count / planning note):**

| Category | Handle | Shopify count |
| --- | --- | --- |
| HG | `high-grade-hg` | 274 |
| RG | `real-grade-rg` | 39 |
| PG | `perfect-grade-pg` | (in top tier; provisioned) |
| MG family | `master-grade-mg` | (provisioned; OR rule) |
| MGEX | `mgex` | 2 |
| MGSD | `master-grade-sd-mgsd` | 6 |
| SEED | `gundam-seed` | 64 |
| Wing | `gundam-wing` | 31 |
| UC hub | `gundam-universal-century` | 172 |
| 30MM | `30-minutes-missions` | 46 |
| Pokémon | `pokemon` | 48 |
| SNAA | `snaa` | 1 |
| Beginner | `beginner-kits` | 484 (price rule) |

**Manufacturers / series distinct counts:** Defer to post-cleanup ERP report; classifier pass did not yield trustworthy per-shelf manufacturer splits while tags are in flux.

**Mark all menu-driven counts as provisional** until `mk:*` tags match smart collections on live products.

---

## 4–5. Proposals & indexation criteria

**Criteria applied:** search intent, stable taxonomy, distinct landing, enough products to be useful (rough floor **≥3** SKUs on shelf unless strategic grade), not arbitrary multi-filter combos.

| Decision | Count (menu-mapped shelves) | Notes |
| --- | --- | --- |
| **A. INDEXABLE FIXED COLLECTION** | **~62** | Shelf exists, Shopify count ≥3 |
| **B. KEEP AS FILTER ONLY** | **2+** | New arrivals (`ovs_mk_latest_arrival`); intentional **hub-only** combos without a shelf |
| **C. GROUP INTO BROADER** | **~6** | Tiny/empty leaves → parent hub (UC/AU/other-series) |
| **D. NEEDS REVIEW** | **~25** | Empty shelf, <3 SKUs, missing RE/FM collection, taxonomy mismatch |

**Do not index:** arbitrary `grade+series` URLs on hub unless you create a **dedicated shelf** (e.g. don’t index `/collections/high-grade-hg?ovs_mk_series=gundam_wing` as its own page).

---

## Recommended fixed pages (table)

Uses **existing ERP handles** as proposed URLs. **Product count = Shopify (provisional).**

### Tier 1 — grades & major lines (index first)

| Menu label | Current URL / filter | Proposed fixed URL | Taxonomy preset | Count | Reason to index | Collection conflict | Migration |
| --- | --- | --- | --- | --- | --- | --- | --- |
| Entry Grade | `model-kits?ovs_mk_grade=eg` | `/collections/entry-grade-eg` | `mk:grade:eg` | — | High intent grade | None | Low — shelf + defaults exist |
| High Grade | `?ovs_mk_grade=hg` | `/collections/high-grade-hg` | `mk:grade:hg` | 274 | Core Gunpla query | Not `high-grade` (free) | Low |
| Real Grade | `?ovs_mk_grade=rg` | `/collections/real-grade-rg` | `mk:grade:rg` | 39 | Core grade | None | Low |
| Perfect Grade | `?ovs_mk_grade=pg` | `/collections/perfect-grade-pg` | `mk:grade:pg` | — | Premium grade | None | Low |
| Master Grade | `?ovs_mk_grade=mg` | `/collections/master-grade-mg` | OR mg/mgex/mgsd tags | — | Brand grade family | Overlaps sub-shelves | Medium — clarify vs MG/MGEX/MGSD |
| MG / Ver.Ka / MGEX / MGSD | grade filters | `/collections/mg-standard`, `mg-ver-ka`, `mgex`, `master-grade-sd-mgsd` | subline/grade tags | 2–6 for MGEX/MGSD | Subline intent | MG parent OR rule | Medium for MGEX (tiny) |
| SD Gundam (+ sublines) | grade filters | `/collections/sd-gundam`, `sd-ex-standard`, … | grade/subline | — | Grade family | None | Low |
| HG UC / SEED / AC / IBO / BF / BD | subline filters | `/collections/hg-universal-century`, … | `mk:subline:*` | — | Subline + series discovery | None | Low |
| RE/100 | `?ovs_mk_grade=re_100` | `/collections/re-100` | `mk:grade:re_100` | — | Grade intent | **Shelf not provisioned** | **High** — ERP shelf + Shopify create first |
| Full Mechanics | `?ovs_mk_grade=fm` | `/collections/full-mechanics` | `mk:grade:fm` | — | Grade intent | **Shelf missing** | **High** |
| Mega Size | `?ovs_mk_grade=mega_size` | `/collections/mega-size` | `mk:grade:mega_size` | 0 | Grade intent | Exists, empty | Block until stocked/tagged |

### Tier 2 — Gundam series (index hubs + strong leaves)

| Menu label | Current filter | Proposed URL | Preset | Count | Reason | Conflict | Migration |
| --- | --- | --- | --- | --- | --- | --- | --- |
| Universal Century | `series=uc-all` | `/collections/gundam-universal-century` | UC OR tag set | 172 | Major timeline hub | vs HGUC | Low |
| Alternate universes | `series=au-all` | `/collections/gundam-alternate-universes` | AU OR tags | — | AU hub | None | Low |
| Gundam SEED | multi series | `/collections/gundam-seed` | 5× `mk:series:*` | 64 | Strong AU franchise | None | Low |
| Gundam Wing | multi series | `/collections/gundam-wing` | 2× series | 31 | Strong AU franchise | None | Low |
| Gundam 00, IBO, Mercury, Build Fighters, … | series filter(s) | `/collections/gundam-00`, `gundam-iron-blooded-orphans`, … | series tags | 0–many | Leaf/hub intent | **IBO shelf 0** = review | Medium until tags fixed |
| Other UC / Other AU | multi series | `/collections/gundam-other-uc-series`, `gundam-other-au-series` | small-series OR | 0 AU | Roll-up intent | AU other empty | Keep hub; fix tags |
| Per-series leaves (0079, Zeta, Unicorn, …) | single/multi | `/collections/gundam-mobile-suit-gundam`, … | `mk:series:*` | varies | Long-tail SEO | Some tiny (1–2) | Low; noindex tiny until stock |

### Tier 3 — 30 Minutes, franchises, brands

| Menu label | Current filter | Proposed URL | Preset | Count | Reason | Conflict | Migration |
| --- | --- | --- | --- | --- | --- | --- | --- |
| 30 Minutes Missions | `line=30mm` | `/collections/30-minutes-missions` | `mk:grade:30mm` | 46 | Product line brand | None | Low |
| 30MS / 30MF / 30MP / accessories | line filters | `/collections/30-minutes-sisters`, … | line/grade tags | — | Line intent | `30-minutes-armored-core` shelf exists but **not in menu** | Low |
| Pokémon, Evangelion, Kotobukiya, … | franchise filter | `/collections/pokemon`, … | franchise/line tags | varies | Franchise/brand queries | None | Low |
| SNAA | franchise | `/collections/snaa` | SNAA line tag | 1 | Brand nav | Tiny | Review — index when count ≥3 |
| Others (rollup) | multi franchise+line | `/collections/other-series` | OR small franchises | 23 | Catch-all | Duplicates child shelves | Medium — menu URL should match shelf, drop multi-filter URL |
| Beginner kits | fixed | `/collections/beginner-kits` | price < $35 | 484 | Strong intent | Not mk shelf | **Already done** |
| Option parts / Action bases / Figure-rise | fixed | unchanged | accessory/brand tags | — | Accessory intent | None | **Already done** |

**Conceptual URL note:** Marketing may prefer `/collections/high-grade`; **`high-grade-hg` already live** — changing handles implies redirects and ERP catalog key updates.

---

## 6. Page reuse architecture (recommended)

**Already built — extend, don’t fork:**

1. **Shopify smart collection** per shelf (`ModelKitShelfCatalog` rules on `mk:*` tags) → native collection product pool.
2. **Same template** `collection.json` → `main-collection-product-grid.liquid`.
3. **Eligibility:** handle ∈ `ovs-model-kit-filter-handles.liquid` → OVS filters, index cache, cards, sort, mobile drawer.
4. **Filter profile** per handle (`ovs-model-kit-filter-profile.liquid` / manifest) → which facet groups show (hub vs series-leaf vs 30mm-leaf).
5. **Shelf preset without query params:** `ModelKitCollectionFilterShelfDefaults` → Liquid pre-check + `window.OVS_MK_SHELF_DEFAULTS` → landing on `/collections/high-grade-hg` behaves like `?ovs_mk_grade=hg` but **URL stays clean**.
6. **Hub pool:** only `model-kits` + `latest-arrivals` set `OVS_MK_USE_GUNPLA_POOL` — dedicated shelves use **their own** collection products for the index (already in grid logic).
7. **Additional filters in scope:** customer on `/collections/high-grade-hg` may add `ovs_mk_series`, `ovs_mk_franchise`, etc.; JS intersects within indexed catalog **scoped to collection pool**.

**Implementation shape (later):**

- Regenerate mega menu URLs from `ModelKitCollectionFilterHubNavigation` with **all shelves** in `ABSOLUTE_SHELF_HANDLES` (or always `/collections/{handle}`).
- Optional: hub `model-kits` remains full catalog; shelves get defaults via existing defaults map (extend to series/franchise shelves if landing should pre-check facets).

---

## 7. Canonical / filter behavior (proposal)

| URL type | Canonical |
| --- | --- |
| `/collections/high-grade-hg` | Self |
| `/collections/high-grade-hg?ovs_mk_series=gundam_wing` | **`/collections/high-grade-hg`** (params not indexed unless separate shelf) |
| `/collections/model-kits` | Self |
| `/collections/model-kits?ovs_mk_grade=hg` | **`/collections/high-grade-hg`** after migration (301 + canonical) |
| New combo you want indexed | Only if **`ModelKitShelfCatalog` + new handle** exists |

**Coexistence with `ovs_*` engine:** Query params remain **client-side filter state**; theme or small Liquid override sets `<link rel="canonical">` to collection base URL when `collection.handle` is an MK shelf and any `ovs_mk_*` param present. Hub legacy URLs → **301** to shelf canonicals.

---

## 8. Mega menu migration (future mapping)

**Pattern:** `CURRENT` hub filter → `FUTURE` `/collections/{handle from ModelKitShelfCatalog}`.

**Stay filter-only (examples):**

| Current | Future |
| --- | --- |
| `/collections/model-kits?ovs_mk_latest_arrival=y` | Keep (operational; not a stable category) |
| `/collections/model-kits` (Shop all) | Keep as **full catalog hub** |
| Multi-dimension **Others** URL until aligned | → `/collections/other-series` only |

**Sample migrations (representative):**

| Current menu link | Future fixed link |
| --- | --- |
| `model-kits?ovs_mk_grade=hg` | `/collections/high-grade-hg` |
| `model-kits?ovs_mk_grade=rg` | `/collections/real-grade-rg` |
| `model-kits?ovs_mk_series=gundam_wing,…` | `/collections/gundam-wing` |
| `model-kits?ovs_mk_series=uc-all` | `/collections/gundam-universal-century` |
| `model-kits?ovs_mk_line=30mm` | `/collections/30-minutes-missions` |
| `model-kits?ovs_mk_franchise=pokemon` | `/collections/pokemon` |
| `/collections/beginner-kits` | unchanged |
| `/collections/gunpla-option-parts` | unchanged |

Full set = **87** shelf mappings in `ModelKitCollectionFilterHubNavigation::prefiltersByHandle()` plus RE/FM once shelves exist.

---

## 9. Legacy / redirect / collision

| Proposed / target | Risk |
| --- | --- |
| `high-grade-hg` | **`high-grade` unused** — safe if you keep ERP handle |
| `model-kits` | **`gunpla` (564)** overlap — **301 policy needed** (gunpla → model-kits or deprecate gunpla collection) |
| `re-100`, `full-mechanics` | **No collection** — create before nav/index |
| `mega-size` | Handle taken, **empty** — safe once stocked |
| `beginner-kits` | Live, price rule — keep |
| Hub filter URLs | **No redirect conflicts** until you add 301s from old query URLs |
| `30-minutes-armored-core` | Shelf exists, **not in menu** — optional future nav |

Do not create redirects in this planning task.

---

## 10. SEO content placeholders (conceptual only)

For each **indexable shelf**, plan later:

| Element | Concept |
| --- | --- |
| Primary topic | Grade / series / line / brand the shelf represents |
| H1 | Match collection title (e.g. “High Grade (HG) Gunpla”) |
| Search intent | Buy/browse that category at Operation V |
| SEO title | Category + brand + “Montreal / online” pattern (TBD) |
| Meta description | Unique per shelf (avoid shop-wide duplicate) |
| Short intro | 1–2 sentences under H1 on hub/grade pages |
| FAQ / supporting copy | Hubs (UC, AU, HG) benefit most; tiny leaves optional |

---

## FINAL REPORT (structured)

### Mega menu

| Metric | Value |
| --- | --- |
| **Total clickable category entries** | **~80** (live desktop mega; mobile same targets) |
| **Existing fixed collections (menu)** | **5** paths (+ beginner already fixed) |
| **Filter-only links** | **~75** to hub + **New arrivals** filter |
| **Broken/404 links** | **0** observed |
| **Duplicate concepts** | `model-kits` vs `gunpla`; MG/MGEX/MGSD overlap; UC vs HGUC; Others rollup vs shelf |

### Recommendation summary

| Bucket | ~Count |
| --- | --- |
| **INDEXABLE FIXED COLLECTION** | **62** |
| **KEEP AS FILTER ONLY** | New arrivals; full hub browse; transient combos |
| **GROUP INTO BROADER PAGE** | Empty/tiny AU/UC leaves → UC/AU/other-series hubs |
| **NEEDS REVIEW** | **25** (empty, <3 SKUs, missing RE/FM shelves, IBO/Hathaway zeros) |

### ARCHITECTURE

| Area | Recommendation |
| --- | --- |
| **Reuse approach** | One collection template + `ModelKitShelfCatalog` rules + shelf defaults + OVS index/filters; expand absolute nav URLs |
| **ERP involvement** | Finalize taxonomy → consistent `mk:*` tags; add **RE/100 + Full Mechanics** to catalog; run shelf provisioning + tag push; align classifier with Shopify |
| **Shopify collection work** | Mostly **done**; create **re-100**, **full-mechanics**; fix **empty** shelves (IBO, Hathaway, mega-size, etc.) |
| **Theme work** | Canonical strip for `ovs_mk_*` on shelf pages; optional rel/meta only — **no new grid** |
| **Navigation work** | Regenerate mega menu captures → `/collections/{handle}` (`HubNavigation` / generator) |
| **Redirect needs** | 301 hub filter URLs → shelf URLs; resolve **`gunpla` vs `model-kits`** |

### RISKS

| Risk | Detail |
| --- | --- |
| **Taxonomy must finalize first** | Series/subline/grade tags drive smart collections **and** OVS index |
| **Handle collisions** | Legacy **`gunpla`**; free **`high-grade`** vs **`high-grade-hg`** |
| **Other blockers** | Empty shelves indexed too early; ERP vs Shopify count drift; **MGEX/tiny** pages thin content |

---

**Safe to implement AFTER taxonomy cleanup:** **YES WITH EXCEPTIONS**

- **Yes** for bulk cutover to **existing** shelves with **≥3** products and stable tags.
- **Exceptions:** provision **RE/100** and **Full Mechanics**; fix **zero-product** shelves (IBO, Hathaway, mega-size, other-au, etc.); decide **`gunpla`** legacy; defer indexing **<3 SKU** leaves or keep them as filter-only inside hubs.

**Safe to close planning phase:** **YES**

---

## Key repo references (for reviewer)

| Path | Role |
| --- | --- |
| `ovs-shopify-theme/snippets/ovs-model-kits-mega-menu-poc.liquid` | Mega menu URLs |
| `pricing-tool/app/Support/Products/Storefront/ModelKitShelfCatalog.php` | Smart collection catalog |
| `pricing-tool/app/Support/Products/Storefront/ModelKitCollectionFilterHubNavigation.php` | Hub prefilters + liquid URL generator |
| `pricing-tool/app/Support/Products/Storefront/ModelKitCollectionFilterShelfDefaults.php` | Shelf landing defaults |
| `ovs-shopify-theme/docs/model-kit-collection-filters.json` | Filter profiles per handle |
| `pricing-tool/scripts/audit-mk-mega-menu-shopify-collections.php` | Shopify shelf existence audit |
