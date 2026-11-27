export type InventoryByMainTypeReportRow = {
    type: string;
    type_label: string;
    main_type: string;
    department?: string;
    product_line?: string;
    workshop_shelf?: string;
    grade?: string;
    subline?: string;
    series?: string;
    accessory_kind?: string;
    catalog_skus: number;
    skus_on_hand: number;
    quantity_on_hand: number;
    not_arrived_skus: number;
    not_arrived: number;
    estimated_landed_value: string;
    estimated_not_landed_value: string;
    skus_missing_landed_cost: number;
    units_received: number;
    units_sold: number;
    units_received_mature: number;
    units_sold_mature: number;
    received_cost_value: string;
    sold_cost_value: string;
    sold_revenue_value: string;
    drill_down_departments?: string[];
    drill_down_product_lines?: string[];
    drill_down_workshop_shelves?: string[];
    drill_down_grades?: string[];
    drill_down_sublines?: string[];
    drill_down_series?: string[];
    drill_down_types?: string[];
};

export type InventoryByMainTypeReportTotals = {
    catalog_skus: number;
    skus_on_hand: number;
    quantity_on_hand: number;
    not_arrived_skus: number;
    not_arrived: number;
    estimated_landed_value: string;
    estimated_not_landed_value: string;
    skus_missing_landed_cost: number;
    units_received: number;
    units_sold: number;
    units_received_mature: number;
    units_sold_mature: number;
    received_cost_value: string;
    sold_cost_value: string;
    sold_revenue_value: string;
};

export type InventoryByMainTypeReport = {
    data_source: string;
    scope: string;
    currency: string;
    received_maturity_days: number;
    not_arrived_includes_draft_pos: boolean;
    rows: InventoryByMainTypeReportRow[];
    totals: InventoryByMainTypeReportTotals;
};

export type InventoryByMainTypeNavbarGroup = {
    key: string;
    label: string;
    rows: InventoryByMainTypeReportRow[];
    totals: InventoryByMainTypeReportTotals;
};

export type InventoryByMainTypeSortKey =
    | 'type_label'
    | 'catalog_skus'
    | 'skus_on_hand'
    | 'quantity_on_hand'
    | 'estimated_landed_value'
    | 'estimated_not_landed_value'
    | 'skus_missing_landed_cost'
    | 'not_arrived_skus'
    | 'not_arrived'
    | 'units_received'
    | 'units_sold'
    | 'sold_pct'
    | 'sold_pct_mature'
    | 'received_cost_value'
    | 'sold_cost_value'
    | 'sold_revenue_value';

const TAXONOMY_DEPARTMENT_GROUPS = [
    { key: 'model-kits', label: 'Model kits', departments: ['model kits'] },
    { key: 'tools', label: 'Tools', departments: ['tools'] },
    { key: 'supplies', label: 'Supplies', departments: ['supplies'] },
    { key: 'paints', label: 'Paints', departments: ['paints'] },
    { key: 'figures', label: 'Figures', departments: ['figures'] },
    { key: 'accessories', label: 'Accessories', departments: ['accessories'] },
    { key: 'miscellaneous', label: 'Miscellaneous', departments: ['misc'] },
] as const;

export function parseInventoryByMainTypeReportResponse(
    payload: unknown,
): InventoryByMainTypeReport {
    if (payload === null || typeof payload !== 'object') {
        throw new Error('Inventory by type report response was empty.');
    }

    const body = payload as { data?: InventoryByMainTypeReport };
    const report = body.data;
    if (!report || !Array.isArray(report.rows) || !report.totals) {
        throw new Error('Inventory by type report response was missing rows or totals.');
    }

    return {
        ...report,
        received_maturity_days: report.received_maturity_days ?? 28,
        rows: report.rows.map(normalizeInventoryRow),
        totals: normalizeInventoryTotals(report.totals),
    };
}

function normalizeInventoryRow(row: InventoryByMainTypeReportRow): InventoryByMainTypeReportRow {
    return {
        ...row,
        ...normalizeInventoryTotals(row),
    };
}

function normalizeInventoryTotals(
    totals: Partial<InventoryByMainTypeReportTotals> &
        Pick<
            InventoryByMainTypeReportTotals,
            | 'catalog_skus'
            | 'skus_on_hand'
            | 'quantity_on_hand'
            | 'not_arrived_skus'
            | 'not_arrived'
            | 'estimated_landed_value'
            | 'estimated_not_landed_value'
            | 'skus_missing_landed_cost'
            | 'units_received'
            | 'units_sold'
        >,
): InventoryByMainTypeReportTotals {
    return {
        catalog_skus: totals.catalog_skus,
        skus_on_hand: totals.skus_on_hand,
        quantity_on_hand: totals.quantity_on_hand,
        not_arrived_skus: totals.not_arrived_skus,
        not_arrived: totals.not_arrived,
        estimated_landed_value: totals.estimated_landed_value,
        estimated_not_landed_value: totals.estimated_not_landed_value,
        skus_missing_landed_cost: totals.skus_missing_landed_cost,
        units_received: totals.units_received,
        units_sold: totals.units_sold,
        units_received_mature: totals.units_received_mature ?? 0,
        units_sold_mature: totals.units_sold_mature ?? 0,
        received_cost_value: totals.received_cost_value ?? '0.00',
        sold_cost_value: totals.sold_cost_value ?? '0.00',
        sold_revenue_value: totals.sold_revenue_value ?? '0.00',
    };
}

export function inventorySoldPercent(received: number, sold: number): number | null {
    if (received <= 0) {
        return null;
    }

    return (sold / received) * 100;
}

export function formatInventorySoldPercent(received: number, sold: number): string {
    const percent = inventorySoldPercent(received, sold);
    if (percent === null) {
        return '—';
    }

    return `${percent.toFixed(1)}%`;
}

export function formatInventoryLandedValue(amount: string, currency = 'CAD'): string {
    const parsed = Number.parseFloat(amount);
    if (!Number.isFinite(parsed)) {
        return amount;
    }

    return new Intl.NumberFormat(undefined, {
        style: 'currency',
        currency,
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    }).format(parsed);
}

export function compareInventoryByMainTypeRows(
    left: InventoryByMainTypeReportRow,
    right: InventoryByMainTypeReportRow,
    sortBy: InventoryByMainTypeSortKey,
    sortDir: 'asc' | 'desc',
): number {
    let result = 0;

    if (sortBy === 'type_label') {
        result = left.type_label.localeCompare(right.type_label, undefined, {
            sensitivity: 'base',
        });
    } else if (sortBy === 'sold_pct') {
        result = compareNullablePercents(
            inventorySoldPercent(left.units_received, left.units_sold),
            inventorySoldPercent(right.units_received, right.units_sold),
        );
    } else if (sortBy === 'sold_pct_mature') {
        result = compareNullablePercents(
            inventorySoldPercent(left.units_received_mature, left.units_sold_mature),
            inventorySoldPercent(right.units_received_mature, right.units_sold_mature),
        );
    } else {
        const leftValue = left[sortBy];
        const rightValue = right[sortBy];
        result =
            typeof leftValue === 'number' && typeof rightValue === 'number'
                ? leftValue - rightValue
                : String(leftValue).localeCompare(String(rightValue), undefined, { numeric: true });
    }

    return sortDir === 'asc' ? result : -result;
}

function compareNullablePercents(leftPercent: number | null, rightPercent: number | null): number {
    if (leftPercent === null || rightPercent === null) {
        if (leftPercent === null && rightPercent === null) {
            return 0;
        }

        return leftPercent === null ? 1 : -1;
    }

    return leftPercent - rightPercent;
}

export function groupInventoryRowsByStorefrontNavbar(
    rows: InventoryByMainTypeReportRow[],
    sortBy: InventoryByMainTypeSortKey,
    sortDir: 'asc' | 'desc',
): InventoryByMainTypeNavbarGroup[] {
    const knownGroups = TAXONOMY_DEPARTMENT_GROUPS.map((definition) => ({
        key: definition.key,
        label: definition.label,
        rows: rows.filter((row) =>
            (definition.departments as readonly string[]).includes(departmentKey(row)),
        ),
    }));
    const knownDepartments = new Set(
        TAXONOMY_DEPARTMENT_GROUPS.flatMap(
            (definition) => definition.departments as readonly string[],
        ),
    );
    const otherRows = rows.filter((row) => !knownDepartments.has(departmentKey(row)));
    const groups = [...knownGroups, { key: 'other', label: 'Other', rows: otherRows }].filter(
        (group) => group.rows.length > 0,
    );

    const result = groups.map((group) => {
        const mergedRows = mergeInventoryRowsByType(group.rows);

        return {
            ...group,
            rows: sortGroupRows(mergedRows, sortBy, sortDir),
            totals: sumInventoryRows(mergedRows),
        };
    });

    if (sortBy === 'type_label') {
        return sortDir === 'asc' ? result : result.reverse();
    }

    return result.sort((left, right) =>
        compareInventoryByMainTypeRows(
            groupAsComparableRow(left),
            groupAsComparableRow(right),
            sortBy,
            sortDir,
        ),
    );
}

function departmentKey(row: InventoryByMainTypeReportRow): string {
    return (row.department || row.main_type).trim().toLocaleLowerCase();
}

function normalizeTypeKey(type: string): string {
    return type.trim().toLocaleLowerCase();
}

function uniqueNonEmpty(values: string[]): string[] {
    return [...new Set(values.map((value) => value.trim()).filter(Boolean))];
}

/** Same products.type label can appear under multiple main_type buckets within one navbar group. */
export function mergeInventoryRowsByType(
    rows: InventoryByMainTypeReportRow[],
): InventoryByMainTypeReportRow[] {
    const buckets = new Map<string, InventoryByMainTypeReportRow[]>();

    for (const row of rows) {
        const key = normalizeTypeKey(row.type);
        const bucket = buckets.get(key) ?? [];
        bucket.push(row);
        buckets.set(key, bucket);
    }

    return [...buckets.values()].map((bucket) => mergeTypeBucket(bucket));
}

function mergeTypeBucket(rows: InventoryByMainTypeReportRow[]): InventoryByMainTypeReportRow {
    const primary = [...rows].sort((left, right) => right.catalog_skus - left.catalog_skus)[0]!;
    const totals = sumInventoryRows(rows);
    const departments = uniqueNonEmpty(rows.map((row) => row.department || row.main_type));
    const productLines = uniqueNonEmpty(rows.map((row) => row.product_line ?? ''));
    const workshopShelves = uniqueNonEmpty(rows.map((row) => row.workshop_shelf ?? ''));
    const types = uniqueNonEmpty(rows.map((row) => row.type));

    return {
        ...primary,
        ...totals,
        type_label: primary.type_label,
        main_type: primary.department || primary.main_type,
        department: primary.department || primary.main_type,
        product_line: primary.product_line ?? '',
        workshop_shelf: primary.workshop_shelf ?? '',
        drill_down_departments: departments.length > 1 ? departments : undefined,
        drill_down_product_lines: productLines.length > 1 ? productLines : undefined,
        drill_down_workshop_shelves: workshopShelves.length > 1 ? workshopShelves : undefined,
        drill_down_types: types.length > 1 ? types : undefined,
    };
}

function sortGroupRows(
    rows: InventoryByMainTypeReportRow[],
    sortBy: InventoryByMainTypeSortKey,
    sortDir: 'asc' | 'desc',
): InventoryByMainTypeReportRow[] {
    const sorted = [...rows];
    sorted.sort((left, right) => compareInventoryByMainTypeRows(left, right, sortBy, sortDir));

    return sorted;
}

export function sumInventoryRows(
    rows: InventoryByMainTypeReportRow[],
): InventoryByMainTypeReportTotals {
    return rows.reduce<InventoryByMainTypeReportTotals>(
        (totals, row) => ({
            catalog_skus: totals.catalog_skus + row.catalog_skus,
            skus_on_hand: totals.skus_on_hand + row.skus_on_hand,
            quantity_on_hand: totals.quantity_on_hand + row.quantity_on_hand,
            not_arrived_skus: totals.not_arrived_skus + row.not_arrived_skus,
            not_arrived: totals.not_arrived + row.not_arrived,
            estimated_landed_value: addDecimalStrings(
                totals.estimated_landed_value,
                row.estimated_landed_value,
            ),
            estimated_not_landed_value: addDecimalStrings(
                totals.estimated_not_landed_value,
                row.estimated_not_landed_value,
            ),
            skus_missing_landed_cost:
                totals.skus_missing_landed_cost + row.skus_missing_landed_cost,
            units_received: totals.units_received + row.units_received,
            units_sold: totals.units_sold + row.units_sold,
            units_received_mature: totals.units_received_mature + row.units_received_mature,
            units_sold_mature: totals.units_sold_mature + row.units_sold_mature,
            received_cost_value: addDecimalStrings(
                totals.received_cost_value,
                row.received_cost_value,
            ),
            sold_cost_value: addDecimalStrings(totals.sold_cost_value, row.sold_cost_value),
            sold_revenue_value: addDecimalStrings(
                totals.sold_revenue_value,
                row.sold_revenue_value,
            ),
        }),
        {
            catalog_skus: 0,
            skus_on_hand: 0,
            quantity_on_hand: 0,
            not_arrived_skus: 0,
            not_arrived: 0,
            estimated_landed_value: '0.00',
            estimated_not_landed_value: '0.00',
            skus_missing_landed_cost: 0,
            units_received: 0,
            units_sold: 0,
            units_received_mature: 0,
            units_sold_mature: 0,
            received_cost_value: '0.00',
            sold_cost_value: '0.00',
            sold_revenue_value: '0.00',
        },
    );
}

function addDecimalStrings(left: string, right: string): string {
    return (Number.parseFloat(left) + Number.parseFloat(right)).toFixed(2);
}

function groupAsComparableRow(group: InventoryByMainTypeNavbarGroup): InventoryByMainTypeReportRow {
    return {
        type: group.key,
        type_label: group.label,
        main_type: group.key,
        ...group.totals,
    };
}
