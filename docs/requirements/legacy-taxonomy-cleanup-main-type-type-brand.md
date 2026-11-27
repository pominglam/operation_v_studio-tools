# Legacy taxonomy cleanup: `main_type`, `type`, `brand`

**Status:** Planning only (not started). **Created:** 2026-11-18.  
**Out of scope:** `vendor` (supplier, internal only), `grade`, `series`, `scale` (retained canonical fields).

## Operator intent

- Remove overloaded legacy classification columns after canonical taxonomy is trusted everywhere.
- Keep **additive** history in mind: canonical columns were added 2026-08-26 (`351df265`) **without** dropping `main_type`, `type`, or `brand`. Spec: `docs/requirements/product-taxonomy-and-verification.md`.
- Products grid filters already hide legacy trio; canonical + grade/series/scale + vendor remain (`docs/features/screens/products.md`).

## Canonical mapping (locked)

| Legacy | Replacement | Notes |
| --- | --- | --- |
| `main_type` | `department` | e.g. `model kit` → `model kits` |
| `type` | **Split** | Model kits → `grade` / `subline` / `product_line` / `accessory_kind`. T&S → `department` + `workshop_shelf` (not `product_line` for PAINT/MARKERS buckets) |
| `brand` | `franchise` (IP) | Maker names in `brand` → `manufacturer` or drop; never public Shopify identity |

## Git / schema proof (read-only audit)

| When | Migration / event |
| --- | --- |
| 2025-12-12 | `products.type` on create table |
| 2025-12-17 | `vendor` |
| 2026-01-26 | `grade`, `series`, `scale` |
| 2026-02-11 | `brand` |
| 2026-04-02 | `main_type` (default `model kit`) |
| 2026-08-26 | `department`, `manufacturer`, `franchise`, `product_line`, `subline` (+ taxonomy review stack) |

No forward migration drops `brand`, `main_type`, or legacy `type`.

## Who relies on legacy fields (inventory)

### `main_type`

- **Storefront:** `ModelKitStorefrontTagResolver` (gate `model kit`); `MiscStorefrontTagResolver`; `DecalProductResolver` (`water decals`).
- **Derivation:** `ProductTaxonomyDerivationService` (`isModelKitLegacyType`, `normalizedLegacyDepartment`).
- **Jobs/commands:** MG classify, model-kit ERP classify, workshop leftovers, DSPIAE renames, wave-2 apply, racing miku sets (many **write** legacy + canonical).
- **Config:** `config/latest_arrival.php` `exclude_main_types_from_auto_latest_arrival`.
- **Merchant Center:** eligibility `LOWER(main_type) = model kit`.
- **ERP API/UI:** `main_types[]` filter, sort, `distinctMainTypes()`; saved views / URL; `ProductsTable` inline edit; Add product still stores default via create path.
- **Export:** CSV column Main Type (`ProductExportService`).
- **Shopify:** `ProductStorefrontClassifier::legacyTags()` for strip-on-repush (not primary `mk:`/`ts:` tags).
- **Reports:** Inventory-by-type report aliases `department` as `main_type` in SQL output (response key name is legacy). Grouping/placement uses canonical fields only (`department`, `grade`, `subline`, `series`, `product_line`, `workshop_shelf`, `accessory_kind`) — not legacy `type`.

### `type` (dual meaning)

**Model-kit shorthand (HG, MGEX, HGBF, …)**

- `ModelKitStorefrontTagResolver` (grade/subline fallback from type slug).
- `ProductGradeResolver`, `ProductGunplaMgClassificationResolver`, MG / model-kit classify jobs (writes `type`).
- `LatestArrivalPushProductSortService` + `config/latest_arrival.php` `type_to_rank`.
- Shopify **`productType`** from ERP `type` (`ShopifyProductUpsertFromErpService`, create from ERP).

**T&S buckets (PAINT, MARKERS, SANDING, …)**

- `ProductStorefrontClassifier` and `app/Support/Products/Storefront/*ProductResolver.php`.
- `ProductTaxonomyDerivationService` department/product_line branches.
- PO import / product import / `ProductTypeBackfillService` / `ProductTypeRecomputeService` (derive from title → `type`).
- ~~Inventory report groups by legacy `type`.~~ **Done:** report groups by canonical taxonomy; SPA tree places HG/RG/EG/PG by `series`, SD/MG by `subline`/`grade`.

### `brand`

- `ProductTaxonomyDerivationService::franchise()` fallback from `brand`.
- `ProductModelKitErpClassifyService`, `ModelKitSeriesInferenceService` (evidence text).
- **Newtype scrape writes `brand`** (`NewtypeContentSyncService`).
- `ProductTaxonomyEvidenceEnrichmentService`.
- API `ProductResource` exposes `brand` (no Products filter).
- Shopify: `brand` in `NEVER_PUBLISH_SOURCE_FIELDS` (`ShopifyProductPublicationContract`).
- Storefront search intent lexicon uses slot name `brand` (should bind to manufacturer/franchise, not ERP column).

## Phased migration plan (when approved)

### Phase 0 — Metrics (read-only)

- SQL: canonical null but legacy set; canonical vs legacy conflicts per field.
- Sign-off thresholds before column drop.

### Phase 1 — Read adapter (single module)

- `effectiveDepartment`, `effectiveFranchise`, MK grade/subline from type rules, T&S from workshop_shelf/department.
- Switch readers: MK tag resolver → T&S resolvers → derivation → jobs/queries → grade/latest-arrival → API filters.

### Phase 2 — ERP backfill

- `main_type` → `department` (normalized map; conflicts → taxonomy review).
- `brand` → `franchise` / `manufacturer` via derivation rules.
- `type` → MK: grade/subline; T&S: department + `workshop_shelf` (not blind copy to `product_line`).

### Phase 3 — Stop writes

- Scrapers, import, maintenance commands, create/update/bulk, model-kit classify: canonical only; optional short mirror period.

### Phase 4 — Surface cleanup

- Remove legacy API filters/export columns/resource fields; migrate saved views `main_types` → `departments`; table inline edit; Add form.

### Phase 5 — Shopify / ops

- `productType` from canonical label; latest-arrival rank from grade/subline; repush as needed.

### Phase 6 — Drop columns

- After backup + grep gate + operator approval: drop `main_type`, `type`, `brand`.

## Dependency order

Storefront tag resolvers and Shopify `productType` still read legacy in hot paths. **Backfill + read adapter before stop-writes or drop.**

## Resume checklist for agents

1. Read this file and `product-taxonomy-and-verification.md` (legacy table).
2. Run Phase 0 SQL overlap report (script TBD or ad-hoc).
3. Do not drop columns or stop writes until Phase 1 adapter exists.
4. Chat context: agent transcript `89a6cad9-01ce-4eeb-a53b-bd491fcbbd31` (taxonomy + filter UI discussion).

## Related docs

- `docs/requirements/product-taxonomy-and-verification.md`
- `docs/features/screens/products.md` (filters, export, taxonomy review)
- `docs/shopify-integration/public-data-safety-audit.md` (`vendor` vs `manufacturer`)