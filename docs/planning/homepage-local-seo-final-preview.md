# Homepage + local SEO — final evidence merge & implementation preview

**Date:** 2026-10-09  
**Status:** Implemented 2026-10-09 on live Rise (`190542250065`) — see implementation handoff in chat  
**Prior doc:** `docs/planning/homepage-local-seo-preview.md`  
**Live URL:** https://operationvstudio.com/

---

## A. Evidence summary

| Source | Used | Path / notes |
| --- | --- | --- |
| **GSC Canada** | **YES** | `opv-google-seo-data-2026-10-07/search-console/` — homepage queries (`gsc_home_queries_canada_since_launch.csv`), site non-brand (`gsc_queries_canada_since_launch_nonbrand.csv`), pages since launch |
| **GBP owner** | **YES** | `opv-google-sales-channel-audit-2026-10/google-business-profile/gbp_search_terms_owner.csv`, `gbp_owner_access_summary.csv`, `gbp_profile_audit.csv`, `gbp_performance_summary_owner.csv` |
| **Google Trends Canada** | **YES** | `google-trends/google_trends_canada_summary.csv` + Montreal/local + Canada purchase intent rows |
| **Canadian SERPs** | **Partial** | **Primary evidence:** GSC **average position** on Canada-filtered homepage queries (actual Google.ca performance for OPV). Manual live-SERP spot-check for “gunpla montreal” did not yield a reliable HTML snapshot; not used for ranking. |
| **Keyword Planner** | **UNAVAILABLE** | Per research README — no volumes |

**GSC window caveat:** Performance history ~**19 complete days** (from 2026-09-16 per research README). Treat click counts as directional, not annual volume.

**GBP window:** May 2026–Oct 2026 (partial October through 2026-10-09).

**Business model (verified on site + GBP):** Gunpla / Gundam **model kit** retailer, tools & supplies; **physical studio** 852 Bd Décarie, Montréal; **online store** with Canada shipping (announcement bar + pickup/shipping page); build nights / workshops (meta + GBP description). **Not** a generic board-game pub (contrast: other Montreal “game stores” in casual SERP samples).

---

## B. Ranked homepage / local intent table

Trends columns = **relative interest index** (avg 12m / avg 5y from summary CSV). **Not search volume.**  
GBP counts = profile search terms (May–Oct 2026).  
GSC = homepage query export where noted; else site-wide non-brand.

| Keyword / phrase | Source | GSC Clicks | GSC Impr. | GBP count | Trends 12m | Trends 5y | Commercial | Local | Online CA | Homepage fit | Cannibal. risk | **Final role** |
| --- | --- | ---: | ---: | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| operation v studio | GSC home | 129 | 226 | 56 | — | — | Nav | Low | Low | Perfect | None | **PRIMARY** (brand) |
| operation v | GSC home | 49 | 86 | 121 | — | — | Nav | Low | Low | Perfect | None | **SECONDARY** (brand) |
| gunpla montreal | GSC home + nonbrand | 10 | 53 | &lt;15* | sparse 0.0 | 0.28 | High | High | Med | Strong | Low | **PRIMARY** (local commercial) |
| gundam montreal | GSC home + nonbrand | 8 | 21 | 16 | 0.45 | 1.04 | High | High | Med | Strong | Low | **PRIMARY** (local commercial) |
| gundam | GBP | — | — | **515** | — | — | High | Med | Med | Good (breadth) | Med vs collections | **SECONDARY** |
| gunpla | GBP | — | — | **281** | — | — | High | Med | Med | Good | Med vs `/collections/gunpla` | **SECONDARY** |
| kits | GBP | — | — | **455** | — | — | Med | Low | Med | Weak alone | High | **DO NOT TARGET** (noisy) |
| gunpla store montreal | GSC + GBP | 2 | 9 | **22** | sparse | sparse | High | High | Low | Strong | Low | **SECONDARY** |
| gundam store montreal | GSC + GBP | 2 | 10 | &lt;15* | 1.89† | 0.34 | High | High | Low | Strong | Low | **SECONDARY** |
| montreal gundam / gundam shop montreal | GSC | 2–0 | 12–3 | &lt;15* | — | — | High | High | Low | Good | Low | **LOCAL-SUPPORTING** |
| hobby store | GBP + GSC | 0 | 2 | **56** | — | — | Med | High | Low | OK | **Positioning** — OPV is Gunpla-first | **LOCAL-SUPPORTING** (not lead headline) |
| hobby shop | GBP + GSC | 0 | 1 | 17 | — | — | Med | High | Low | OK | Same | **LOCAL-SUPPORTING** |
| gundam model kits | GBP + GSC | 0 | 1 | 16 | — | — | High | Med | Med | Good | Med vs hub | **SECONDARY** |
| model kits canada | Trends | — | — | — | **19.66** | **13.18** | High | Low | **High** | Meta/H1 support | Med vs `/collections/model-kits` | **SECONDARY** (online) |
| gunpla canada | Trends + GBP | — | — | &lt;15* | 1.89 | 1.05 | High | Low | High | Meta | Med | **SUPPORTING** |
| gundam model kits canada | Trends | — | — | — | sparse | 0.47 | High | Low | High | Meta only | High | **SUPPORTING** |
| gunpla near me / gundam store near me | GSC + GBP | 0–1 | 3–7 | &lt;15* | 0.19–1.89† | — | High | High | Low | Meta | Low | **LOCAL-SUPPORTING** |
| model kit store montreal | Trends | — | — | — | sparse | 0.29 | High | High | Low | Supporting | Low | **LOCAL-SUPPORTING** |
| hg gundam / rg gundam / gundam seed / pokemon / 30mm | Trends category set | — | — | — | varies | varies | High | Low | Med | Wrong page | **High** | **DO NOT TARGET** (fixed collections) |

\*GBP shows “&lt;15” for many exact-match local phrases; treat as **confirmed demand** but not precise count.  
†Trends comparison anchor term average (not the phrase in isolation).

**Merged primary homepage intent (non-brand):** **Montreal Gunpla & Gundam model kit retail** — discover store + shop online.  
**Secondary:** **Canada-wide online shopping** + **Gunpla/Gundam** category breadth + **brand** in title.

---

## C. SEO title candidates + winner

| # | Title | Len | Primary supported | Secondary | GSC | GBP | Trends | SERP (CA) | Comm. | Local | Verdict |
| --- | --- | ---: | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| 1 | `Gunpla & Gundam Model Kits in Montreal \| Operation V Studio` | 58 | gunpla montreal, gundam montreal, model kits | brand | Strong clicks + pos 1.5–3.2 | gunpla, gundam, store montreal | model kits canada (secondary term) | Pos evidence | High | High | **Recommended** |
| 2 | `Montreal Gunpla & Gundam Model Kits \| Operation V Studio` | 52 | local lead + both primaries | brand | Same | Same + montreal queries | gundam montreal 12m | Same | High | High | Strong alternate |
| 3 | `Operation V Studio \| Gunpla & Gundam — Montreal & Canada` | 54 | brand first | Canada online | Brand 129 clicks | brand 56 | model kits canada | Weaker for non-brand local | Med | Med | Reject lead — wastes non-brand local |
| 4 | `Gundam Store Montreal \| Gunpla Model Kits \| Operation V Studio` | 61 | gundam store montreal | gunpla | Lower click share vs “gunpla montreal” | store montreal | store montreal spike | OK | High | High | Reject — “store” twice; long |
| 5 | `Montreal Gunpla Store \| Gundam Kits Online \| Operation V Studio` | 60 | gunpla store montreal | online | Partial | 22 store montreal | sparse gunpla store | OK | High | High | Reject — “store” overfits; “kits online” thin in GSC home |

### **Winner (title tag)**

```text
Gunpla & Gundam Model Kits in Montreal | Operation V Studio
```

**Why:** Best balance of **GSC-proven** local queries (gunpla montreal, gundam montreal), **GBP** Gunpla/Gundam demand, natural **model kits** wording, and **brand** for navigational queries — without leading with brand-only (current 18-char title) or category SKU terms (HG/RG).

---

## D. Meta description candidates + winner

| # | Meta (approx len) | Pros | Cons |
| --- | --- | --- | --- |
| 1 | Montreal Gunpla store and online shop for Gundam model kits, tools, and supplies. Canada-wide shipping. Visit our build studio on Décarie or shop HG, MG, and more. (~155) | Local + online + studio; trim vs today | “HG, MG” slightly category — keep or drop “and more” only |
| 2 | Gunpla and Gundam model kits in Montréal — shop online across Canada or visit Operation V Studio on Décarie. Tools, paints, workshops, and build nights. (~150) | Dual value prop; workshop angle | Slightly long if brand repeated |
| 3 | Montréal Gunpla & Gundam model kit store. Order online with shipping across Canada. In-store shopping and builder workshops on Blvd Décarie. (~130) | Short, clear | Less “tools/supplies” breadth |

### **Winner (meta description)**

```text
Montreal Gunpla store and online shop for Gundam model kits, tools, and supplies. Canada-wide shipping. Visit our build studio on Décarie — or browse Gunpla from HG to PG.
```

**Length:** ~158 characters (trim “from HG to PG” to “and more” if SERP preview truncates harshly).  
**Intent map:** local PRIMARY, gundam model kits SECONDARY, model kits canada / online SECONDARY, studio LOCAL-SUPPORTING. Avoid repeating “Montreal” 3×.

---

## E. H1 candidates + winner

| # | H1 | Pros | Cons |
| --- | --- | --- | --- |
| 1 | Montreal Gunpla & Gundam model kits | Matches merged PRIMARY; human-readable | Close to title — acceptable (not identical) |
| 2 | Gunpla & Gundam model kits in Montréal | Natural local | Slightly mirrors title order |
| 3 | Your Montreal model kit studio & Gunpla store | Studio angle | “Your” marketing; weaker keyword alignment |

### **Winner (visible H1)**

```text
Montreal Gunpla & Gundam model kits
```

**Note:** Demote logo wrapper from sole `<h1>` on index (implementation §J).

---

## F. Supporting line (one sentence)

```text
Shop Gunpla online across Canada or visit our model kit studio on Décarie — tools, supplies, and builder workshops.
```

**Evidence:** GBP **1,266 website clicks** + **1,297 direction requests** (May–Oct) → dual local + online prop; GSC local + Trends **model kits canada** for online; business truth (not generic hobby store).

---

## G. GBP ↔ site consistency

| Field | GBP (owner / public audit) | Live site | Match? |
| --- | --- | --- | --- |
| Business name | Operation V Studio | Operation V Studio (logo alt / org schema) | **Yes** |
| Address | 852 Bd Décarie, Montréal, QC H4L 3L9 | 852 Boulevard Décarie, Montréal, QC H4L 3L9 (footer) | **Yes** |
| Phone | **Not provided** (prompt to add) | **Not in footer** (no `tel:` found in theme footer) | **Yes (both missing)** — schema must **omit** phone until verified & published |
| Hours | Fri 3–9; Sat–Sun 12–5; Mon–Wed closed; Thu 4–8 | Same pattern in footer | **Yes** |
| Website | https://operationvstudio.com/ | Same | **Yes** |
| Primary category | **Hobby store** | Positioning: **Gunpla / model kits** (meta, nav “Model kits”) | **Positioning gap** — not NAP; homepage/GBP **description** should say Gunpla-first; changing GBP category is **out of scope** |
| Description | Social / promos / workshops (FB/IG) | Meta: Gunpla + kits + workshops + shop/visit | **Partial** — GBP description underplays retail/online; **flag for separate GBP copy review**, not fixed in this theme pass |
| Social | Facebook, Instagram | Org JSON-LD: Facebook, Instagram, TikTok, YouTube | **Superset on site** — use verified URLs only in schema |

**NAP discrepancies:** **None** on address/hours/name/URL.  
**Phone:** absent everywhere — add only after operator publishes same number on **both** GBP and site.

---

## H. Structured data proposal (do not deploy)

**Current live (unchanged):** `Organization` + `WebSite` + `SearchAction` in `sections/header.liquid`.

**Gap:** No **local store** entity with address/hours despite verified NAP.

**Recommended type:** [`HobbyShop`](https://schema.org/HobbyShop) (subclass of `Store` / `LocalBusiness`) — aligns with GBP **Hobby store** while more specific than generic `LocalBusiness`. Do **not** add a second competing `Organization`; link via `parentOrganization`.

**Omit unless verified:** `telephone`, `geo` / `latitude`/`longitude`, `priceRange`, `aggregateRating` (use Google’s review snippet rules; do not copy 5.0/38 in schema without matching visible on-page policy).

**Proposed JSON-LD** (homepage only; `@id` pattern avoids duplication):

```json
{
  "@context": "https://schema.org",
  "@type": "HobbyShop",
  "@id": "https://operationvstudio.com/#hobbyshop",
  "name": "Operation V Studio",
  "url": "https://operationvstudio.com/",
  "image": "https://operationvstudio.com/cdn/shop/files/OperationV_logo.png?v=1768015184&width=500",
  "description": "Montreal Gunpla and Gundam model kit retailer with online shopping across Canada and a build studio on Décarie.",
  "parentOrganization": {
    "@id": "https://operationvstudio.com/#organization"
  },
  "address": {
    "@type": "PostalAddress",
    "streetAddress": "852 Boulevard Décarie",
    "addressLocality": "Montréal",
    "addressRegion": "QC",
    "postalCode": "H4L 3L9",
    "addressCountry": "CA"
  },
  "openingHoursSpecification": [
    { "@type": "OpeningHoursSpecification", "dayOfWeek": ["Thursday"], "opens": "16:00", "closes": "20:00" },
    { "@type": "OpeningHoursSpecification", "dayOfWeek": ["Friday"], "opens": "15:00", "closes": "21:00" },
    { "@type": "OpeningHoursSpecification", "dayOfWeek": ["Saturday", "Sunday"], "opens": "12:00", "closes": "17:00" }
  ],
  "sameAs": [
    "https://www.facebook.com/operation.v.studio",
    "https://www.instagram.com/operation_v_studio/",
    "https://www.tiktok.com/@operation_v_studio",
    "https://www.youtube.com/@Operation_V_Studio"
  ],
  "areaServed": { "@type": "Country", "name": "Canada" }
}
```

**Follow-up when implementing:** Add `"@id": "https://operationvstudio.com/#organization"` to existing Organization block in `header.liquid` (or snippet) so `parentOrganization` resolves.

---

## I. Internal link recommendation

**Current:** Batch-1 collections in **mega menu**; homepage body **Other Collections** = MG, Armored Core, SNAA, MGSD (legacy merchandising).

**Recommend:** Replace or supplement **Other Collections** with **4 tiles** (clean URLs, no `ovs_*`):

| Tile label (customer) | URL | Rationale |
| --- | --- | --- |
| High Grade (HG) | `/collections/high-grade-hg` | GSC collection traction; grade entry |
| Real Grade (RG) | `/collections/real-grade-rg` | Batch 1 + grade breadth |
| Gundam Universal Century | `/collections/gundam-universal-century` | Series hub; mega menu parity |
| 30 Minutes Missions | `/collections/30-minutes-missions` | Non-Gundam kit line; sales diversity |

**Do not add** all 15. **Optional 5th:** `/collections/pokemon` only if operator wants PLP push — weak homepage GSC signal.

**Nav:** No change required for SEO (links already exist).

---

## J. Implementation map (approval only)

| Item | Where | Overwrite risk | Mobile / design |
| --- | --- | --- | --- |
| **SEO title** | Shopify Admin → **Online Store → Preferences** (homepage title) | Overrides theme default `page_title` for index | None |
| **Meta description** | Same Preferences field | Same | None |
| **H1** | Theme: new **`sections/ovs-home-intro.liquid`** (or first slideshow heading text) + **`sections/header.liquid`**: on `request.page_type == 'index'`, change site title wrapper from `<h1>` to `<div>`/`<p class="header__heading">` | Theme editor can reset if not documented | **~2 lines** at 390px if intro strip sits below announcement bar |
| **Supporting line** | Same intro section | — | Minimal padding |
| **HobbyShop JSON-LD** | New **`snippets/ovs-schema-hobbyshop.liquid`**, render from `layout/theme.liquid` when `request.page_type == 'index'`; add `@id` to existing Organization JSON-LD in `header.liquid` | Must not duplicate `name`/`url` as second Organization | None |
| **Internal links** | **`templates/index.json`** → `collection-list` block handles (Theme Editor) | Theme JSON auto-generated warning — document handle choices | Tile row matches existing collection-list CSS |

**Do not implement** until human approves this document.

---

## Current live baseline (2026-10-09)

| Field | Value |
| --- | --- |
| Title | Operation V Studio (18 chars) |
| Meta | 230 chars — Montreal Gunpla… shop online or visit studio |
| H1 | Logo-only (empty text) |
| JSON-LD | Organization + WebSite only |

---

## Document control

| | |
| --- | --- |
| Production changes | **NONE** |
| Shopify / ERP / theme / GBP | **NO** |
| Safe for final human approval before implementation | **YES** — NAP/hours aligned; phone intentionally omitted everywhere; optional GBP **description/category** copy is a separate marketing task |
