# Model kit taxonomy — final verification summary

Generated: 2026-10-07T11:36:57-04:00
Scope: active products in `ModelKitTaxonomyAuditService::modelKitScope`, published subset cross-checked live on Shopify.
**PRODUCTION CHANGES MADE: NO**

## Verdict: **PASS WITH EXCEPTIONS**

| Metric | Value |
| --- | --- |
| Active model-kit scope (ERP) | 937 |
| Published model-kit scope | 899 |
| Live Shopify matches (published SKUs) | 899 |
| Cross-system clean (approx, published) | 100% |
| Discrepancy rows (CSV) | 1596 |
| CRITICAL / MATERIAL / MINOR | 0 / 1596 / 0 |
| Shopify stale (any metafield mismatch) products | 0 |
| Missing expected mk:* (products) | 0 |
| Stale mk:* (products) | 0 |
| Shelf membership mismatches logged | 788 |
| Legacy interference (published) | 653 |
| Semantic findings (SKUs) | 135 |
| Derivation disagreements | STORED 11 · RESOLVER 0 · REVIEW 7 |

## 2. Field completeness (published model kits)

| Field | Populated | Blank | Distinct | Notes |
| --- | --- | --- | --- | --- |
| department | 899 (100%) | 0 | 4 | — |
| manufacturer | 892 (99.2%) | 7 | 28 | casing variants: 2; 20 one-off values |
| franchise | 639 (71.1%) | 260 | 16 | one-offs: Doraemon, Digimon, Macross, Rosadoproject, Titanomachia |
| product_line | 839 (93.3%) | 60 | 22 | one-offs: Gundam Artifact, Metal Robot Spirits, ABSOLUTE ACT, Frozen Metal, Frame Arms Girl |
| subline | 217 (24.1%) | 682 | 19 | one-offs: SDBF |
| grade | 546 (60.7%) | 353 | 13 | one-offs: MEGA, UCHG |
| series | 619 (68.9%) | 280 | 79 | 29 one-off values |
| scale | 788 (87.7%) | 111 | 12 | one-offs: 1/24, 1/20 |
| accessory_kind | 52 (5.8%) | 847 | 3 | — |

## 5. Metafield sync (published, ovs_taxonomy)

| Field | MATCH | MISSING | STALE | ERP blank / Shopify set | FORMAT |
| --- | --- | --- | --- | --- | --- |
| department | 899 | 0 | 0 | 0 | 0 |
| manufacturer | 899 | 0 | 0 | 0 | 0 |
| franchise | 899 | 0 | 0 | 0 | 0 |
| product_line | 899 | 0 | 0 | 0 | 0 |
| subline | 899 | 0 | 0 | 0 | 0 |
| grade | 899 | 0 | 0 | 0 | 0 |
| series | 899 | 0 | 0 | 0 | 0 |
| scale | 899 | 0 | 0 | 0 | 0 |
| accessory_kind | 899 | 0 | 0 | 0 | 0 |

## 7. Focus shelves (membership issues in CSV)

Collections audited against resolver tags + live Shopify membership. See CSV `Issue_Type=SHELF_MEMBERSHIP` and shelf handles in `Collection_or_Tag`.

## 10. SEO readiness (field-level)

| Field | Rating |
| --- | --- |
| department | READY |
| manufacturer | READY |
| franchise | NOT READY |
| product_line | READY WITH KNOWN EXCEPTIONS |
| subline | NOT READY |
| grade | NOT READY |
| series | NOT READY |
| scale | NOT READY |

### Category pages

| Category type | Safe to index |
| --- | --- |
| Grades (HG/RG/MG/PG/EG/SD) | NO |
| Gundam series | NO |
| Franchises | NO |
| 30 Minutes lines | YES WITH EXCEPTIONS |
| Manufacturer / product-line shelves | YES WITH EXCEPTIONS |

## Files

- Discrepancies: `docs/planning/model-kit-taxonomy-discrepancies.csv`
- This summary: `docs/planning/model-kit-taxonomy-final-summary.md`
