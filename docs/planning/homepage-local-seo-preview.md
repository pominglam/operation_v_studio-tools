# Homepage + local SEO — audit & implementation preview (read-only)

**Date:** 2026-10-09  
**Live URL audited:** https://operationvstudio.com/  
**Research folder:** `C:\Users\plam\OneDrive\Documents\OPV\opv-google-seo-data-2026-10-07` (accessible)  
**Production changes:** None (preview only)

---

## 1. Research basis (Canada-first)

| Source | Status | Notes |
| --- | --- | --- |
| Search Console (Canada, since launch ~19 days) | Available | Homepage query + page exports used |
| Google Trends (Canada, Web Search) | Available | Summary CSV + Montreal/local + Canada purchase intent exports |
| Keyword Planner volumes | **Not available** | No Ads account / no exports — do not cite numeric search volume |
| Google Business Profile | **Not audited** in this checkpoint | Hours/address taken from live footer only |
| US / worldwide demand | **Not used** | — |

**Evidence hierarchy for wording:** GSC homepage queries (clicks/impressions/position) → Trends relative interest (not volume) → OPV services on site (footer, shipping banner, nav).

---

## 2. Live homepage audit (2026-10-09)

| Signal | Value |
| --- | --- |
| HTTP | 200 |
| `<title>` | `Operation V Studio` |
| Title length | **18** characters |
| Meta description | Montreal Gunpla hobby store specializing in Gundam model kits, tools, paints, and accessories. Operation V Studio supports builders of all levels with community build nights, workshops, and events. Shop online or visit our studio. |
| Meta length | **230** characters (likely truncated in SERPs; target ~150–160) |
| Canonical | `https://operationvstudio.com/` |
| Robots | *(none on homepage — indexable)* |
| H1 count | **1** |
| H1 content | **Logo-only** — `<h1 class="header__heading">` wraps linked logo image; no visible topical text |
| Visible primary headline (hero) | Hero slideshow slides have **empty** headings; first screen is imagery + nav |
| First ~500 words (visible) | Announcement bar (free shipping Canada $100+), mega menu labels, **Featured Products**, **Latest Arrivals**, **Other Collections** (MG, Armored Core, SNAA, MGSD), footer **Hours & location** (852 Blvd Décarie, Montréal), social CTA slide (“FOLLOW US ON IG/FB…”) |
| Primary CTAs | Product cards (no collection CTAs on featured rows per OPV rule), **Check out** (cart), mega menu **Shop model kits** / **Beginner kits**, **View all** (Latest Arrivals), **Get directions** (footer) |
| Montreal / local in above-fold copy | **Weak above fold**; address + hours in **footer** |
| Canada shipping | Announcement: **“Free Shipping across canada for orders over $100”**; pickup/shipping page linked from footer |
| Store hours | Footer: Thu–Sun hours; Mon–Wed closed |

**H1 diagnosis:** Yes — the only H1 is effectively the **logo**, not a customer- or crawler-friendly topical headline. Slideshow headings render as **`<h2>`** (even when size class is `h1`), so they do not fix the document outline.

---

## 3. Homepage keyword intent map

Trends = **relative interest index** (0–100), not search volume. GSC = **actual OPV homepage performance** (Canada, since launch).

### A. Local / physical store intent

| Keyword | Source evidence | Commercial | Local | Homepage fit | Cannibalization | Role |
| --- | --- | --- | --- | --- | --- | --- |
| gunpla montreal | GSC: **10 clicks**, 53 imp, pos **3.19**; Trends sparse term | High | High | Strong | Low vs grade/series collections | **PRIMARY** (local) |
| gundam montreal | GSC: **8 clicks**, 21 imp, pos **1.48**; Trends avg 0.45 (12m) | High | High | Strong | Low | **PRIMARY** (local) |
| gundam store montreal | GSC: 2 clicks, 10 imp, pos 2.2; Trends spike in comparison | High | High | Strong | Low | **SECONDARY** |
| gunpla store montreal | GSC: 2 clicks, 9 imp, pos 2.11; Trends flat/sparse | High | High | Good | Low | **SECONDARY** |
| model kit store montreal | Trends sparse; GSC minimal | Medium | High | Supporting | Low | **SUPPORTING** |
| gunpla near me / gundam store near me | GSC impressions; Trends secondary | High | High | Meta/supporting copy | Low | **SUPPORTING** (not title lead) |

### B. Canada online purchase intent

| Keyword | Source evidence | Commercial | Canada | Homepage fit | Cannibalization | Role |
| --- | --- | --- | --- | --- | --- | --- |
| model kits canada | Trends: **strongest** purchase-intent term in set (avg rel. **19.66**, 12m); GSC not on homepage rows | High | High | Good in meta/supporting | Medium vs `/collections/model-kits` | **SECONDARY** (online) |
| gunpla canada | Trends sparse but present; peaks in raw 12m CSV | High | High | Good | Medium vs hub/collections | **SECONDARY** |
| gundam model kits canada | Trends sparse | High | High | Meta only | High vs category pages | **SUPPORTING** |
| buy gunpla canada | Trends sparse | High | High | Meta | Low | **SUPPORTING** |

### C. Brand / navigational

| Keyword | Source evidence | Role |
| --- | --- | --- |
| operation v studio | GSC: **129 clicks**, 226 imp, pos **1.35** | **PRIMARY** (brand — keep in title) |
| operation v | GSC: 49 clicks | **SECONDARY** (brand) |

### D. Category intent (do not target on homepage)

| Examples | Role |
| --- | --- |
| hg gundam, rg gundam, gundam seed, pokemon model kits, … | **DO NOT TARGET** on homepage — dedicated `/collections/{handle}` pages (Batch 1) |

---

## 4. Gap audit (summary)

| Question | Assessment |
| --- | --- |
| Title targets commercial/local intent? | **No** — brand only; misses GSC winners (gunpla/gundam montreal) and online Canada angle |
| Meta too long / generic? | **Long** (230); content is **on-message** (Montreal + Gunpla + online/visit) but needs trimming |
| H1 explains what OPV is? | **No** — logo H1 only |
| Montreal in visible copy? | **Footer only** for address; meta has Montreal; weak above fold |
| Canada shipping obvious? | **Yes** — announcement bar; footer pickup/shipping |
| Explains store + studio + online? | **Partial** — meta + footer; hero does not |
| Links to fixed SEO collections? | **Mega menu / nav** includes Batch 1 handles; **homepage body** “Other Collections” still highlights legacy sets (Armored Core, SNAA, MGSD) — **gap for merchandising + SEO paths** |
| Overlap with category pages? | Low risk if homepage stays **store + Montreal + Canada**, not grade/series primary |
| Local info for Google/users? | **Footer strong** (NAP + hours + Maps link); **no LocalBusiness JSON-LD** |

---

## 5. Structured data audit (live homepage)

| Type | Present | Details |
| --- | --- | --- |
| Organization | **Yes** | Name, logo URL, `sameAs` (Facebook, Instagram, TikTok, YouTube; empty strings for unused networks) |
| WebSite | **Yes** | SearchAction → `/search?q={search_term_string}` |
| LocalBusiness / Store | **No** | Address/hours only in HTML footer |
| Duplicate entities | **No** conflict observed | Single Organization + WebSite |
| Telephone / priceRange | **Not in JSON-LD** | Do not invent without GBP/operator confirm |

**Future (post-GBP audit):** Consider `HobbyShop` or `Store` with `@id`, address, `openingHoursSpecification`, `areaServed: CA`, `hasMap` — **only with verified NAP/hours matching GBP**.

---

## 6. Internal link audit (homepage)

**Batch 1 handles — visibility on homepage HTML (nav + body links, clean URLs):**

| Handle | Linked from homepage? |
| --- | --- |
| high-grade-hg | Yes (mega menu) |
| real-grade-rg | Yes (mega menu) |
| master-grade-mg | Yes (mega menu + **Other Collections** tile) |
| perfect-grade-pg | Yes (mega menu) |
| sd-gundam | Yes (mega menu) |
| gundam-universal-century | Yes (mega menu) |
| gundam-seed | Yes (mega menu) |
| gundam-wing | Yes (mega menu) |
| gundam-00 | Yes (mega menu) |
| gundam-witch-from-mercury | Yes (mega menu) |
| 30-minutes-missions | Yes (mega menu) |
| 30-minutes-sisters | Yes (mega menu) |
| pokemon | Yes (mega menu) |
| evangelion | Yes (mega menu) |
| entry-grade-eg | Yes (mega menu) |

**No `ovs_*` filter URLs** observed on homepage collection links.

**Merchandising gap (optional, not required for SEO):** Body modules do not surface UC / SEED / Wing / Pokémon / 30MM tiles; discovery is **nav-heavy**. Recommendation: add **one** optional “Shop categories” row (3–4 tiles max) if approved — e.g. HG, RG, Gundam UC, 30MM — without listing all 15.

---

## 7. CURRENT vs PROPOSED (preview — do not publish)

### CURRENT

| Field | Value |
| --- | --- |
| SEO title | Operation V Studio |
| Meta description | *(230-char Montreal Gunpla paragraph — see §2)* |
| H1 | Logo (no visible topical text) |
| Primary visible headline | *(none — hero images)* |
| Local / Canada signals | Meta + footer NAP/hours + shipping banner |

### PROPOSED (80/20 — minimal)

| Field | Draft | Intent supported |
| --- | --- | --- |
| **SEO title** | `Gunpla & Gundam Model Kits in Montreal \| Operation V Studio` (~58 chars) | gunpla montreal, gundam montreal (PRIMARY local); brand (PRIMARY); model kits (SUPPORTING) |
| **Meta description** | `Montreal Gunpla store and online shop for Gundam model kits, tools, and supplies. Canada-wide shipping. Visit our build studio on Décarie or shop HG, MG, RG, and more.` (~155 chars) | Local PRIMARY/SECONDARY; model kits canada / online (SECONDARY); category pages via “shop …” not grade-stuffing |
| **H1** | `Montreal Gunpla & Gundam model kits` | gunpla montreal + gundam montreal (PRIMARY local); category DO NOT TARGET kept generic |
| **Supporting subheadline** (one line, optional) | `Shop online across Canada or visit our model kit studio in Montréal.` | Canada shipping + local visit |
| **Internal links** (optional) | Replace or augment **Other Collections** with 3–4 Batch 1 tiles (e.g. HG, RG, UC, 30MM) using `/collections/{handle}` only | Category SUPPORTING paths; no new URLs |

**Not proposed:** FAQ block, long SEO paragraphs, Manufacturer/Scale facets, homepage targeting of “HG Gundam” as primary keyword.

---

## 8. Implementation plan (when approved — not executed)

| Change | Where it lives |
| --- | --- |
| SEO title + meta description | **Shopify Admin → Online Store → Preferences** (homepage title/description feed `page_title` / `page_description` on index) — verify live values match Preferences after edit |
| H1 (logo issue) | **Theme** — preferred minimal options: (1) `sections/header.liquid`: on `request.page_type == 'index'`, render logo wrapper as `<p>` or `<div>` and add **visually styled** topical `<h1>` in a new small section **above** hero; OR (2) first slideshow slide: short heading text + set semantic `<h1>` via a dedicated one-line section/snippet (avoid second H1 in header) |
| Supporting sentence | Same as H1 — e.g. new **`sections/ovs-home-intro.liquid`** (single line) placed in `templates/index.json` **after** announcement, **before** hero; or Theme Editor text block |
| Structured data | **Theme** — e.g. `snippets/ovs-local-business-schema.liquid` included from `layout/theme.liquid` on index only, **after GBP NAP/hours audit** |
| Internal links | **`templates/index.json`** → `collection-list` block handles (Theme Editor) or snippet swap for “Shop categories” |
| Slideshow IG/FB slide | Keep as `<h2>` (already); do not promote to H1 |

**Files likely touched (approval only):**

- Shopify Admin Preferences (no git)
- `ovs-shopify-theme/sections/header.liquid` *(H1 demote on home — optional pattern)*
- `ovs-shopify-theme/templates/index.json` *(section order / collection-list)*
- New: `ovs-shopify-theme/sections/ovs-home-intro.liquid` *(optional)*

---

## 9. Mobile / design impact preview

| Area | Impact |
| --- | --- |
| Proposed H1 + one subline | **~2 lines at 390px** if placed between announcement and hero; does not replace logo |
| Hero / slideshow | Unchanged if intro strip is thin (12–16px padding) |
| Merchandising | Featured / Latest Arrivals remain first interactive product real estate |
| Risk | Avoid large text block; **no** extra FAQ or multi-paragraph SEO |

---

## 10. GSC homepage context (since launch, Canada)

- Homepage: **219 clicks**, 588 impressions, CTR 37%, avg position **2.75** (`gsc_pages_canada_since_launch.csv`).
- Top non-brand homepage queries already local: **gunpla montreal**, **gundam montreal**, store montreal variants.
- **No** homepage GSC rows yet for `gunpla canada` / `model kits canada` — support via meta, not title stuffing.

---

## Checkpoint status

**HOMEPAGE + LOCAL SEO AUDIT:** **READY FOR REVIEW** (with **NEEDS DATA**: Keyword Planner volumes, GBP parity audit)

**Safe for human review after Google Business Profile audit:** **NO** — run GBP vs footer NAP/hours before publishing LocalBusiness schema or finalizing local phrases.

**Production changes made:** NONE  
**Shopify / ERP / theme:** NO changes
