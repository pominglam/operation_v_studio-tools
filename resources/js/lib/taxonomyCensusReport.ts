export type TaxonomyCensusValueRow = {
    value: string;
    total: number;
    active: number;
    published: number;
    in_stock: number;
    preorder: number;
    pct_published: number;
};

export type TaxonomyCensusCoverage = {
    distinct_values: number;
    published_classified: number;
    published_missing: number;
    coverage_pct: number;
};

export type TaxonomyCensusDimension =
    | 'department'
    | 'manufacturer'
    | 'franchise'
    | 'product_line'
    | 'subline'
    | 'grade'
    | 'series'
    | 'scale'
    | 'workshop_shelf'
    | 'accessory_kind';

export const TAXONOMY_CENSUS_DIMENSIONS: TaxonomyCensusDimension[] = [
    'department',
    'manufacturer',
    'franchise',
    'product_line',
    'subline',
    'grade',
    'series',
    'scale',
    'workshop_shelf',
    'accessory_kind',
];

export const TAXONOMY_CENSUS_DIMENSION_LABELS: Record<TaxonomyCensusDimension, string> = {
    department: 'Department',
    manufacturer: 'Manufacturer',
    franchise: 'Franchise',
    product_line: 'Product line',
    subline: 'Subline',
    grade: 'Grade',
    series: 'Series',
    scale: 'Scale',
    workshop_shelf: 'Workshop shelf',
    accessory_kind: 'Accessory kind',
};

export type TaxonomyCensusReport = {
    generated_at: string;
    definitions: Record<string, string>;
    catalogue: {
        total: number;
        active: number;
        published: number;
        published_in_stock: number;
        published_preorder: number;
    };
    coverage: Record<TaxonomyCensusDimension, TaxonomyCensusCoverage>;
    distribution: Record<TaxonomyCensusDimension, Record<string, number>>;
    by_field: Record<TaxonomyCensusDimension, TaxonomyCensusValueRow[]>;
    manufacturer_detail: Array<{
        manufacturer: string;
        published: number;
        in_stock: number;
        preorder: number;
        departments: string[];
        product_lines: string[];
    }>;
    franchise_detail: Array<{
        franchise: string;
        published: number;
        in_stock: number;
        preorder: number;
        manufacturers: string;
        product_lines: string;
        departments: string;
    }>;
    hierarchy: Array<{
        relation: string;
        parent: string;
        child: string;
        published: number;
    }>;
    workshop_facets: Record<string, Record<string, number>>;
    quality_flags: Array<{
        type: string;
        field?: string;
        detail?: Array<{ label: string; count: number }>;
    }>;
    frontend_decision_dataset: Array<{
        dimension: string;
        value: string;
        published: number;
        in_stock: number;
        depth_note: string;
    }>;
};

const PRODUCTS_FILTER_PARAM: Record<TaxonomyCensusDimension, string> = {
    department: 'departments',
    manufacturer: 'manufacturers',
    franchise: 'franchises',
    product_line: 'product_lines',
    subline: 'sublines',
    grade: 'grades',
    series: 'series_values',
    scale: 'scales',
    workshop_shelf: 'workshop_shelves',
    accessory_kind: 'departments',
};

export function buildTaxonomyCensusProductsUrl(
    dimension: TaxonomyCensusDimension,
    value: string,
): string {
    if (value === '(empty)' || value.trim() === '') {
        return '/products?published=published';
    }

    const param = PRODUCTS_FILTER_PARAM[dimension];
    const params = new URLSearchParams();
    params.set('published', 'published');
    params.append(`${param}[]`, value);
    if (dimension === 'accessory_kind') {
        params.append('departments[]', 'accessories');
    }

    return `/products?${params.toString()}`;
}

function asRecord(value: unknown): Record<string, unknown> | null {
    if (typeof value !== 'object' || value === null) {
        return null;
    }

    return value as Record<string, unknown>;
}

function parseValueRows(raw: unknown): TaxonomyCensusValueRow[] {
    if (!Array.isArray(raw)) {
        return [];
    }

    return raw
        .map((item) => {
            const row = asRecord(item);
            if (!row) {
                return null;
            }

            return {
                value: String(row.value ?? ''),
                total: Number(row.total ?? 0),
                active: Number(row.active ?? 0),
                published: Number(row.published ?? 0),
                in_stock: Number(row.in_stock ?? 0),
                preorder: Number(row.preorder ?? 0),
                pct_published: Number(row.pct_published ?? 0),
            };
        })
        .filter((row): row is TaxonomyCensusValueRow => row !== null);
}

export function parseTaxonomyCensusReportResponse(payload: unknown): TaxonomyCensusReport | null {
    const root = asRecord(payload);
    const data = root ? asRecord(root.data) : null;
    if (!data) {
        return null;
    }

    const catalogue = asRecord(data.catalogue);
    if (!catalogue) {
        return null;
    }

    const byFieldRaw = asRecord(data.by_field) ?? {};
    const by_field = {} as Record<TaxonomyCensusDimension, TaxonomyCensusValueRow[]>;
    for (const dim of TAXONOMY_CENSUS_DIMENSIONS) {
        by_field[dim] = parseValueRows(byFieldRaw[dim]);
    }

    const coverageRaw = asRecord(data.coverage) ?? {};
    const coverage = {} as Record<TaxonomyCensusDimension, TaxonomyCensusCoverage>;
    for (const dim of TAXONOMY_CENSUS_DIMENSIONS) {
        const c = asRecord(coverageRaw[dim]);
        coverage[dim] = {
            distinct_values: Number(c?.distinct_values ?? 0),
            published_classified: Number(c?.published_classified ?? 0),
            published_missing: Number(c?.published_missing ?? 0),
            coverage_pct: Number(c?.coverage_pct ?? 0),
        };
    }

    const distributionRaw = asRecord(data.distribution) ?? {};
    const distribution = {} as Record<TaxonomyCensusDimension, Record<string, number>>;
    for (const dim of TAXONOMY_CENSUS_DIMENSIONS) {
        const d = asRecord(distributionRaw[dim]);
        distribution[dim] = d ? Object.fromEntries(Object.entries(d).map(([k, v]) => [k, Number(v)])) : {};
    }

    const manufacturer_detail = (Array.isArray(data.manufacturer_detail) ? data.manufacturer_detail : [])
        .map((item) => {
            const row = asRecord(item);
            if (!row) {
                return null;
            }

            const dept = row.departments;
            const lines = row.product_lines;

            return {
                manufacturer: String(row.manufacturer ?? ''),
                published: Number(row.published ?? 0),
                in_stock: Number(row.in_stock ?? 0),
                preorder: Number(row.preorder ?? 0),
                departments: Array.isArray(dept)
                    ? dept.map(String)
                    : String(dept ?? '')
                          .split(';')
                          .map((s) => s.trim())
                          .filter(Boolean),
                product_lines: Array.isArray(lines)
                    ? lines.map(String)
                    : String(lines ?? '')
                          .split(';')
                          .map((s) => s.trim())
                          .filter(Boolean),
            };
        })
        .filter((row): row is TaxonomyCensusReport['manufacturer_detail'][number] => row !== null);

    const franchise_detail = (Array.isArray(data.franchise_detail) ? data.franchise_detail : [])
        .map((item) => {
            const row = asRecord(item);
            if (!row) {
                return null;
            }

            return {
                franchise: String(row.franchise ?? ''),
                published: Number(row.published ?? 0),
                in_stock: Number(row.in_stock ?? 0),
                preorder: Number(row.preorder ?? 0),
                manufacturers: String(row.manufacturers ?? ''),
                product_lines: String(row.product_lines ?? ''),
                departments: String(row.departments ?? ''),
            };
        })
        .filter((row): row is TaxonomyCensusReport['franchise_detail'][number] => row !== null);

    const hierarchy = (Array.isArray(data.hierarchy) ? data.hierarchy : [])
        .map((item) => {
            const row = asRecord(item);
            if (!row) {
                return null;
            }

            return {
                relation: String(row.relation ?? ''),
                parent: String(row.parent ?? ''),
                child: String(row.child ?? ''),
                published: Number(row.published ?? 0),
            };
        })
        .filter((row): row is TaxonomyCensusReport['hierarchy'][number] => row !== null);

    const workshop_facets: Record<string, Record<string, number>> = {};
    const facetsRaw = asRecord(data.workshop_facets);
    if (facetsRaw) {
        for (const [dim, values] of Object.entries(facetsRaw)) {
            const valueMap = asRecord(values);
            if (!valueMap) {
                continue;
            }
            workshop_facets[dim] = Object.fromEntries(
                Object.entries(valueMap).map(([k, v]) => [k, Number(v)]),
            );
        }
    }

    const quality_flags = (Array.isArray(data.quality_flags) ? data.quality_flags : []).map((item) => {
        const row = asRecord(item);
        if (!row) {
            return { type: 'unknown' };
        }

        const detail = Array.isArray(row.detail)
            ? row.detail
                  .map((d) => {
                      const dr = asRecord(d);
                      if (!dr) {
                          return null;
                      }

                      return { label: String(dr.label ?? ''), count: Number(dr.count ?? 0) };
                  })
                  .filter((d): d is { label: string; count: number } => d !== null)
            : undefined;

        return {
            type: String(row.type ?? ''),
            field: row.field !== undefined ? String(row.field) : undefined,
            detail,
        };
    });

    const frontend_decision_dataset = (Array.isArray(data.frontend_decision_dataset)
        ? data.frontend_decision_dataset
        : []
    )
        .map((item) => {
            const row = asRecord(item);
            if (!row) {
                return null;
            }

            return {
                dimension: String(row.dimension ?? ''),
                value: String(row.value ?? ''),
                published: Number(row.published ?? 0),
                in_stock: Number(row.in_stock ?? 0),
                depth_note: String(row.depth_note ?? ''),
            };
        })
        .filter((row): row is TaxonomyCensusReport['frontend_decision_dataset'][number] => row !== null);

    return {
        generated_at: String(data.generated_at ?? ''),
        definitions: asRecord(data.definitions)
            ? Object.fromEntries(
                  Object.entries(data.definitions).map(([k, v]) => [k, String(v)]),
              )
            : {},
        catalogue: {
            total: Number(catalogue.total ?? 0),
            active: Number(catalogue.active ?? 0),
            published: Number(catalogue.published ?? 0),
            published_in_stock: Number(catalogue.published_in_stock ?? 0),
            published_preorder: Number(catalogue.published_preorder ?? 0),
        },
        coverage,
        distribution,
        by_field,
        manufacturer_detail,
        franchise_detail,
        hierarchy,
        workshop_facets,
        quality_flags,
        frontend_decision_dataset,
    };
}

export type TaxonomyValueSortKey =
    | 'value'
    | 'total'
    | 'active'
    | 'published'
    | 'in_stock'
    | 'preorder'
    | 'pct_published';