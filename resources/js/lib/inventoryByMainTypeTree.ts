import {
    compareInventoryByMainTypeRows,
    sumInventoryRows,
    type InventoryByMainTypeReportRow,
    type InventoryByMainTypeReportTotals,
    type InventoryByMainTypeSortKey,
} from './inventoryByMainTypeReport';

export type InventoryTaxonomyTreeNode = {
    key: string;
    label: string;
    depth: 0 | 1 | 2;
    totals: InventoryByMainTypeReportTotals;
    children: InventoryTaxonomyTreeNode[];
    drillDown: InventoryTaxonomyDrillDown;
};

export type InventoryTaxonomyDrillDown = {
    departments: string[];
    productLines: string[];
    workshopShelves: string[];
    grades: string[];
    sublines: string[];
    seriesValues: string[];
    types: string[];
};

const UNSET_LABEL = '(unset)';

const TS_DEPARTMENTS = ['tools', 'supplies', 'paints'] as const;

const MEGA_SECTION_ORDER: Readonly<Record<string, number>> = {
    'model-kits': 10,
    'tools-supplies': 20,
    miscellaneous: 30,
    other: 90,
};

type Placement = {
    section: 'model-kits' | 'tools-supplies' | 'miscellaneous' | 'other';
    midKey: string;
    midLabel: string;
    midOrder: number;
    leafKey: string | null;
    leafLabel: string | null;
    leafOrder: number;
    midKind: NodeKind;
    leafKind: NodeKind | null;
};

type NodeKind =
    | 'section'
    | 'mk-grade'
    | 'mk-subline'
    | 'mk-series'
    | 'mk-line'
    | 'ts-job'
    | 'ts-shelf'
    | 'misc-line'
    | 'other';

type DrillDownFields = {
    department?: boolean;
    product_line?: boolean;
    workshop_shelf?: boolean;
    grade?: boolean;
    subline?: boolean;
    series?: boolean;
};

export const DEFAULT_INVENTORY_TREE_EXPANDED = new Set([
    'model-kits',
    'tools-supplies',
    'miscellaneous',
    'other',
]);

export function buildInventoryTaxonomyTree(
    rows: InventoryByMainTypeReportRow[],
    sortBy: InventoryByMainTypeSortKey,
    sortDir: 'asc' | 'desc',
): InventoryTaxonomyTreeNode[] {
    const buckets = new Map<string, Map<string, MidBucket>>();

    for (const row of rows) {
        const placement = placeRow(row);
        const sectionBuckets = buckets.get(placement.section) ?? new Map<string, MidBucket>();
        const mid = sectionBuckets.get(placement.midKey) ?? {
            key: placement.midKey,
            label: placement.midLabel,
            order: placement.midOrder,
            kind: placement.midKind,
            rows: [],
            leaves: new Map<string, LeafBucket>(),
        };
        mid.rows.push(row);
        if (
            placement.leafKey !== null &&
            placement.leafLabel !== null &&
            placement.leafKind !== null
        ) {
            const leaf = mid.leaves.get(placement.leafKey) ?? {
                key: placement.leafKey,
                label: placement.leafLabel,
                order: placement.leafOrder,
                kind: placement.leafKind,
                rows: [],
            };
            leaf.rows.push(row);
            mid.leaves.set(placement.leafKey, leaf);
        }
        sectionBuckets.set(placement.midKey, mid);
        buckets.set(placement.section, sectionBuckets);
    }

    const tree = [
        buildSectionNode(
            'model-kits',
            'Model kits',
            buckets.get('model-kits'),
            { department: true },
            sortBy,
            sortDir,
        ),
        buildSectionNode(
            'tools-supplies',
            'Tools & Supplies',
            buckets.get('tools-supplies'),
            { department: true, workshop_shelf: true },
            sortBy,
            sortDir,
        ),
        buildSectionNode(
            'miscellaneous',
            'Miscellaneous',
            buckets.get('miscellaneous'),
            { department: true, product_line: true },
            sortBy,
            sortDir,
        ),
        buildSectionNode(
            'other',
            'Other',
            buckets.get('other'),
            { department: true },
            sortBy,
            sortDir,
        ),
    ].filter((section) => section.totals.catalog_skus > 0);

    return sortSectionNodes(tree, sortBy, sortDir);
}

type MidBucket = {
    key: string;
    label: string;
    order: number;
    kind: NodeKind;
    rows: InventoryByMainTypeReportRow[];
    leaves: Map<string, LeafBucket>;
};

type LeafBucket = {
    key: string;
    label: string;
    order: number;
    kind: NodeKind;
    rows: InventoryByMainTypeReportRow[];
};

function buildSectionNode(
    key: string,
    label: string,
    mids: Map<string, MidBucket> | undefined,
    sectionInclude: DrillDownFields,
    sortBy: InventoryByMainTypeSortKey,
    sortDir: 'asc' | 'desc',
): InventoryTaxonomyTreeNode {
    const midList = [...(mids?.values() ?? [])].sort((left, right) => left.order - right.order);
    const rows = midList.flatMap((mid) => mid.rows);
    const children = sortMidNodes(
        midList.map((mid) => buildMidNode(key, mid, sortBy, sortDir)),
        sortBy,
        sortDir,
    );

    return {
        key,
        label,
        depth: 0,
        totals: sumInventoryRows(rows),
        children,
        drillDown: drillDownFromRows(rows, sectionInclude),
    };
}

function buildMidNode(
    sectionKey: string,
    mid: MidBucket,
    sortBy: InventoryByMainTypeSortKey,
    sortDir: 'asc' | 'desc',
): InventoryTaxonomyTreeNode {
    const leafList = [...mid.leaves.values()].sort((left, right) => left.order - right.order);
    const shouldNestLeaves = leafList.length > 1;
    const children = shouldNestLeaves
        ? sortLeafNodes(
              leafList.map((leaf) =>
                  leafNode(
                      `${sectionKey}:${mid.key}:${leaf.key}`,
                      leaf.label,
                      leaf.rows,
                      leaf.kind,
                  ),
              ),
              sortBy,
              sortDir,
          )
        : [];

    return {
        key: `${sectionKey}:${mid.key}`,
        label: mid.label,
        depth: 1,
        totals: sumInventoryRows(mid.rows),
        children,
        drillDown: drillDownFromRows(mid.rows, includeFor(mid.kind)),
    };
}

function leafNode(
    key: string,
    label: string,
    rows: InventoryByMainTypeReportRow[],
    kind: NodeKind,
): InventoryTaxonomyTreeNode {
    return {
        key,
        label,
        depth: 2,
        totals: sumInventoryRows(rows),
        children: [],
        drillDown: drillDownFromRows(rows, includeFor(kind)),
    };
}

function includeFor(kind: NodeKind): DrillDownFields {
    switch (kind) {
        case 'mk-grade':
            return { department: true, grade: true };
        case 'mk-subline':
            return { department: true, grade: true, subline: true };
        case 'mk-series':
            return { department: true, grade: true, series: true };
        case 'mk-line':
            return { department: true, product_line: true };
        case 'ts-job':
        case 'ts-shelf':
            return { department: true, workshop_shelf: true };
        case 'misc-line':
            return { department: true, product_line: true };
        case 'other':
        case 'section':
            return { department: true };
    }
}

function placeRow(row: InventoryByMainTypeReportRow): Placement {
    const department = departmentKey(row);

    if (TS_DEPARTMENTS.includes(department as (typeof TS_DEPARTMENTS)[number])) {
        return placeToolsRow(row);
    }

    if (isKeychain(row)) {
        return miscPlacement('keychains', 'Keychains', 10, row);
    }

    if (isCcsToys(row)) {
        return miscPlacement('ccs-toys', 'CCS Toys', 20, row);
    }

    if (isActionBase(row) || isOptionParts(row) || isModelKitShelf(row) || isThirtyMinutes(row)) {
        return placeModelKitRow(row);
    }

    if (department === 'figures' || department === 'accessories' || department === 'misc') {
        const line = fieldValue(row, 'product_line');

        return miscPlacement(
            line === '' ? 'other-products' : `line:${normKey(line)}`,
            line === '' ? 'Other products' : line,
            line === '' ? 90 : 50,
            row,
        );
    }

    return {
        section: 'other',
        midKey: department === '' ? 'uncategorized' : `dept:${department}`,
        midLabel:
            department === '' ? 'Uncategorized' : fieldValue(row, 'department') || row.main_type,
        midOrder: 10,
        leafKey: null,
        leafLabel: null,
        leafOrder: 0,
        midKind: 'other',
        leafKind: null,
    };
}

function placeModelKitRow(row: InventoryByMainTypeReportRow): Placement {
    if (isActionBase(row)) {
        return mkLine('action-bases', 'Action bases', 80, row);
    }

    if (isOptionParts(row)) {
        return mkLine('option-parts', 'Option parts', 70, row);
    }

    const grade = gradeKey(row);
    const subline = sublineKey(row);
    const line = lineKey(row);

    if (grade === 'eg' || grade === 'entry grade') {
        return mkGradeWithSeriesLeaf('entry-grade', 'Entry Grade', 10, row);
    }

    if (grade === 'sd') {
        const sdLeaf = sdLeafFor(subline, line);

        return mkGradeWithLeaf('sd-gundam', 'SD Gundam', 20, sdLeaf, 'mk-subline', row);
    }

    if (grade === 'hg' || grade === 'high grade') {
        return mkGradeWithSeriesLeaf('high-grade', 'High Grade', 30, row);
    }

    if (grade === 'rg' || grade === 'real grade') {
        return mkGradeWithSeriesLeaf('real-grade', 'Real Grade', 40, row);
    }

    if (grade === 'mg' || grade === 'mgex' || grade === 'mgsd') {
        const mgLeaf = mgLeafFor(grade, subline);

        return mkGradeWithLeaf('master-grade', 'Master Grade', 50, mgLeaf, 'mk-subline', row);
    }

    if (grade === 'pg' || grade === 'perfect grade') {
        return mkGradeWithSeriesLeaf('perfect-grade', 'Perfect Grade', 60, row);
    }

    const seriesBucket = seriesPlacement(row);
    if (seriesBucket !== null) {
        return seriesBucket;
    }

    if (grade === 'fm' || grade === 'full mechanics') {
        return mkGradeWithSeriesLeaf('full-mechanics', 'Full Mechanics', 210, row);
    }
    if (grade === 're' || grade === 're/100' || grade === 're_100') {
        return mkGradeWithSeriesLeaf('re-100', 'RE/100', 211, row);
    }
    if (grade === 'mega' || grade === 'mega size' || grade === 'mega_size') {
        return mkGradeWithSeriesLeaf('mega-size', 'Mega Size', 212, row);
    }
    if (grade === 'ng' || grade === 'no grade') {
        return mkGradeWithSeriesLeaf('no-grade', 'No Grade', 213, row);
    }
    if (grade === 'fg' || grade === 'first grade') {
        return mkGradeWithSeriesLeaf('first-grade', 'First Grade', 214, row);
    }

    const productLine = fieldValue(row, 'product_line');
    if (productLine !== '') {
        return mkLine(`line:${normKey(productLine)}`, productLine, 220, row);
    }

    const seriesLabel = fieldValue(row, 'series');
    if (seriesLabel !== '') {
        return mkLine(`series:${normKey(seriesLabel)}`, seriesLabel, 230, row);
    }

    return {
        section: 'model-kits',
        midKey: 'other-kits',
        midLabel: 'Other kits',
        midOrder: 900,
        leafKey: null,
        leafLabel: null,
        leafOrder: 0,
        midKind: 'mk-line',
        leafKind: null,
    };
}

function seriesPlacement(row: InventoryByMainTypeReportRow): Placement | null {
    const line = lineKey(row);
    const grade = gradeKey(row);

    if (line.includes('30 minutes missions') || grade === '30mm') {
        return mkLine('30mm', '30 Minutes Missions', 90, row);
    }
    if (line.includes('30 minutes sisters') || grade === '30ms') {
        return mkLine('30ms', '30 Minutes Sisters', 91, row);
    }
    if (line.includes('30 minutes fantasy') || grade === '30mf') {
        return mkLine('30mf', '30 Minutes Fantasy', 92, row);
    }
    if (line.includes('30 minutes preference') || grade === '30mp') {
        return mkLine('30mp', '30 Minutes Preference', 93, row);
    }
    if (line.includes('pokemon') || grade === 'pokemon') {
        return mkLine('pokemon', 'Pokémon', 100, row);
    }
    if (line === 'moderoid') {
        return mkLine('moderoid', 'MODEROID', 120, row);
    }
    if (line.includes('keroro')) {
        return mkLine('keroro', 'Keroro', 130, row);
    }
    if (line === 'snaa') {
        return mkLine('snaa', 'SNAA', 140, row);
    }
    if (line === 'mechatrowego') {
        return mkLine('mechatrowego', 'MechatroWeGo', 150, row);
    }
    if (line === 'plamax' || grade === 'plamax') {
        return mkLine('plamax', 'PLAMAX', 160, row);
    }
    if (line.includes('evangelion')) {
        return mkLine('evangelion', 'Evangelion', 170, row);
    }
    if (line === 'kotobukiya' || grade === 'kotobukiya') {
        return mkLine('kotobukiya', 'Kotobukiya', 110, row);
    }

    return null;
}

function placeToolsRow(row: InventoryByMainTypeReportRow): Placement {
    const shelf = shelfKey(row);
    const job = toolsJobForShelf(shelf);

    return {
        section: 'tools-supplies',
        midKey: job.key,
        midLabel: job.label,
        midOrder: job.order,
        leafKey: job.shelfKey,
        leafLabel: job.shelfLabel,
        leafOrder: job.shelfOrder,
        midKind: 'ts-job',
        leafKind: 'ts-shelf',
    };
}

function toolsJobForShelf(shelf: string): {
    key: string;
    label: string;
    order: number;
    shelfKey: string;
    shelfLabel: string;
    shelfOrder: number;
} {
    if (shelf === 'nippers & knives' || shelf === 'cutting' || shelf === 'nippers') {
        return jobShelf('building', 'Building', 10, 'nippers', 'Nippers & knives', 10);
    }
    if (shelf === 'sanding') {
        return jobShelf('building', 'Building', 10, 'sanding', 'Sanding', 20);
    }
    if (shelf === 'tweezers') {
        return jobShelf('building', 'Building', 10, 'tweezers', 'Tweezers', 30);
    }
    if (shelf === 'adhesives') {
        return jobShelf('building', 'Building', 10, 'adhesives', 'Adhesives', 40);
    }
    if (shelf === 'panel liners') {
        return jobShelf('detailing', 'Detailing', 20, 'panel-liners', 'Panel liners', 10);
    }
    if (shelf === 'markers') {
        return jobShelf('detailing', 'Detailing', 20, 'markers', 'Markers', 20);
    }
    if (shelf === 'decals') {
        return jobShelf('detailing', 'Detailing', 20, 'decals', 'Decals', 30);
    }
    if (shelf === 'weathering') {
        return jobShelf('detailing', 'Detailing', 20, 'weathering', 'Weathering', 40);
    }
    if (shelf === 'brushes') {
        return jobShelf('painting', 'Painting', 30, 'brushes', 'Brushes', 10);
    }
    if (shelf === 'airbrush' || shelf === 'airbrushes') {
        return jobShelf('painting', 'Painting', 30, 'airbrush', 'Airbrush', 20);
    }
    if (shelf === 'tapes') {
        return jobShelf('painting', 'Painting', 30, 'tapes', 'Tapes', 30);
    }
    if (shelf === 'paints') {
        return jobShelf('painting', 'Painting', 30, 'paints', 'Paints', 40);
    }
    if (shelf === 'scribing tools' || shelf === 'scribing') {
        return jobShelf('customization', 'Customization', 40, 'scribing', 'Scribing tools', 10);
    }
    if (shelf === 'drills & bits' || shelf === 'drills') {
        return jobShelf('customization', 'Customization', 40, 'drills', 'Drills', 20);
    }
    if (shelf === 'scratch-building' || shelf === 'scratch building') {
        return jobShelf(
            'customization',
            'Customization',
            40,
            'scratch-building',
            'Scratch-building',
            30,
        );
    }
    if (
        shelf === '' ||
        shelf === 'other' ||
        shelf === 'workshop-misc' ||
        shelf === 'workshop misc'
    ) {
        return jobShelf('building', 'Building', 10, 'other', 'Other', 90);
    }

    return jobShelf('building', 'Building', 10, `shelf:${shelf}`, fieldLabel(shelf), 90);
}

function jobShelf(
    key: string,
    label: string,
    order: number,
    shelfKey: string,
    shelfLabel: string,
    shelfOrder: number,
): {
    key: string;
    label: string;
    order: number;
    shelfKey: string;
    shelfLabel: string;
    shelfOrder: number;
} {
    return { key, label, order, shelfKey, shelfLabel, shelfOrder };
}

function sdLeafFor(subline: string, line: string): { key: string; label: string; order: number } {
    if (subline === 'ex-standard') {
        return { key: 'ex-standard', label: 'EX-Standard', order: 10 };
    }
    if (subline === 'cross silhouette' || subline === 'cross_silhouette') {
        return { key: 'cross-silhouette', label: 'Cross Silhouette', order: 20 };
    }
    if (subline === 'sdw' || subline === 'sd world heroes') {
        return { key: 'sdw', label: 'SD World Heroes', order: 30 };
    }
    if (subline === 'bb senshi' || subline === 'bb_senshi' || subline === 'bb') {
        return { key: 'bb-senshi', label: 'BB Senshi', order: 40 };
    }
    if (subline === 'g generation' || subline === 'g_generation') {
        return { key: 'g-generation', label: 'G Generation', order: 50 };
    }
    if (
        subline === 'sangoku soketsuden' ||
        subline === 'sangoku' ||
        subline === 'sangokusoketsuden'
    ) {
        return { key: 'sangoku', label: 'Sangoku Soketsuden', order: 65 };
    }
    if (subline === 'sdbf' || subline === 'build fighters') {
        return { key: 'sdbf', label: 'Build Fighters', order: 60 };
    }
    if (subline === 'gunpla-kun' || subline === 'gunpla_kun' || line === 'gunpla-kun') {
        return { key: 'gunpla-kun', label: 'Gunpla-kun', order: 70 };
    }

    return { key: 'other-sd', label: 'Other', order: 90 };
}

function seriesLeafFor(row: InventoryByMainTypeReportRow): {
    key: string;
    label: string;
    order: number;
} {
    const series = fieldValue(row, 'series');
    if (series === '') {
        return { key: 'series-unset', label: '(unset series)', order: 900 };
    }

    return {
        key: `series:${normKey(series)}`,
        label: series,
        order: 100,
    };
}

function mgLeafFor(grade: string, subline: string): { key: string; label: string; order: number } {
    if (grade === 'mgex' || subline === 'mgex') {
        return { key: 'mgex', label: 'MGEX', order: 30 };
    }
    if (grade === 'mgsd' || subline === 'mgsd') {
        return { key: 'mgsd', label: 'MGSD', order: 40 };
    }
    if (subline === 'ver.ka' || subline === 'ver ka' || subline === 'ver_ka') {
        return { key: 'ver-ka', label: 'MG Ver.Ka', order: 20 };
    }

    return { key: 'mg', label: 'MG', order: 10 };
}

function mkGradeWithSeriesLeaf(
    key: string,
    label: string,
    order: number,
    row: InventoryByMainTypeReportRow,
): Placement {
    return mkGradeWithLeaf(key, label, order, seriesLeafFor(row), 'mk-series', row);
}

function mkGradeWithLeaf(
    key: string,
    label: string,
    order: number,
    leaf: { key: string; label: string; order: number },
    leafKind: 'mk-subline' | 'mk-series',
    _row: InventoryByMainTypeReportRow,
): Placement {
    return {
        section: 'model-kits',
        midKey: key,
        midLabel: label,
        midOrder: order,
        leafKey: leaf.key,
        leafLabel: leaf.label,
        leafOrder: leaf.order,
        midKind: 'mk-grade',
        leafKind,
    };
}

function mkLine(
    key: string,
    label: string,
    order: number,
    _row: InventoryByMainTypeReportRow,
): Placement {
    return {
        section: 'model-kits',
        midKey: key,
        midLabel: label,
        midOrder: order,
        leafKey: null,
        leafLabel: null,
        leafOrder: 0,
        midKind: 'mk-line',
        leafKind: null,
    };
}

function miscPlacement(
    key: string,
    label: string,
    order: number,
    _row: InventoryByMainTypeReportRow,
): Placement {
    return {
        section: 'miscellaneous',
        midKey: key,
        midLabel: label,
        midOrder: order,
        leafKey: null,
        leafLabel: null,
        leafOrder: 0,
        midKind: 'misc-line',
        leafKind: null,
    };
}

function isModelKitShelf(row: InventoryByMainTypeReportRow): boolean {
    const department = departmentKey(row);
    if (department === 'model kits') {
        return true;
    }

    return lineKey(row) === 'gunpla' && (department === 'misc' || department === 'accessories');
}

function isThirtyMinutes(row: InventoryByMainTypeReportRow): boolean {
    const line = lineKey(row);
    const grade = gradeKey(row);

    return (
        line.includes('30 minutes') ||
        grade === '30mm' ||
        grade === '30ms' ||
        grade === '30mf' ||
        grade === '30mp'
    );
}

function isActionBase(row: InventoryByMainTypeReportRow): boolean {
    const accessory = accessoryKey(row);

    return (
        lineKey(row) === 'action base' ||
        accessory === 'display_stand' ||
        accessory === 'scene_base'
    );
}

function isOptionParts(row: InventoryByMainTypeReportRow): boolean {
    const line = lineKey(row);
    const accessory = accessoryKey(row);

    return (
        line === 'builders parts hd' ||
        line === 'option system' ||
        accessory === 'option_parts' ||
        accessory === 'detail_parts'
    );
}

function isKeychain(row: InventoryByMainTypeReportRow): boolean {
    return lineKey(row) === 'keychains' || lineKey(row) === 'keychain';
}

function isCcsToys(row: InventoryByMainTypeReportRow): boolean {
    return lineKey(row) === 'ccs toys' || gradeKey(row) === 'ccs_toys';
}

function drillDownFromRows(
    rows: InventoryByMainTypeReportRow[],
    include: DrillDownFields,
): InventoryTaxonomyDrillDown {
    return {
        departments: include.department ? uniqueKeys(rows.map((row) => departmentKey(row))) : [],
        productLines: include.product_line
            ? uniqueKeys(rows.map((row) => row.product_line ?? ''))
            : [],
        workshopShelves: include.workshop_shelf
            ? uniqueKeys(rows.map((row) => row.workshop_shelf ?? ''))
            : [],
        grades: include.grade ? uniqueKeys(rows.map((row) => row.grade ?? '')) : [],
        sublines: include.subline ? uniqueKeys(rows.map((row) => row.subline ?? '')) : [],
        seriesValues: include.series ? uniqueKeys(rows.map((row) => row.series ?? '')) : [],
        types: [],
    };
}

function departmentKey(row: InventoryByMainTypeReportRow): string {
    return normKey(row.department || row.main_type);
}

function gradeKey(row: InventoryByMainTypeReportRow): string {
    return normKey(row.grade ?? '');
}

function lineKey(row: InventoryByMainTypeReportRow): string {
    return normKey(row.product_line ?? '');
}

function sublineKey(row: InventoryByMainTypeReportRow): string {
    return normKey(row.subline ?? '');
}

function accessoryKey(row: InventoryByMainTypeReportRow): string {
    return normKey(row.accessory_kind ?? '');
}

function shelfKey(row: InventoryByMainTypeReportRow): string {
    return normKey(row.workshop_shelf ?? '');
}

function fieldValue(
    row: InventoryByMainTypeReportRow,
    field: 'product_line' | 'department' | 'series',
): string {
    if (field === 'department') {
        return (row.department || row.main_type).trim();
    }

    return (row[field] ?? '').trim();
}

function fieldLabel(value: string): string {
    return value === '' ? UNSET_LABEL : value;
}

function uniqueKeys(values: string[]): string[] {
    return [...new Set(values.map((value) => value.trim()))];
}

function normKey(value: string): string {
    return value.trim().toLocaleLowerCase();
}

function sortSectionNodes(
    nodes: InventoryTaxonomyTreeNode[],
    sortBy: InventoryByMainTypeSortKey,
    sortDir: 'asc' | 'desc',
): InventoryTaxonomyTreeNode[] {
    if (sortBy === 'type_label') {
        return [...nodes].sort((left, right) => {
            const result =
                (MEGA_SECTION_ORDER[left.key] ?? 50) - (MEGA_SECTION_ORDER[right.key] ?? 50);

            return sortDir === 'asc' ? result : -result;
        });
    }

    return sortByTotals(nodes, sortBy, sortDir);
}

function sortMidNodes(
    nodes: InventoryTaxonomyTreeNode[],
    sortBy: InventoryByMainTypeSortKey,
    sortDir: 'asc' | 'desc',
): InventoryTaxonomyTreeNode[] {
    if (sortBy === 'type_label') {
        return nodes;
    }

    return sortByTotals(nodes, sortBy, sortDir);
}

function sortLeafNodes(
    nodes: InventoryTaxonomyTreeNode[],
    sortBy: InventoryByMainTypeSortKey,
    sortDir: 'asc' | 'desc',
): InventoryTaxonomyTreeNode[] {
    if (sortBy === 'type_label') {
        return [...nodes].sort((left, right) => {
            const unsetRank = (label: string): number =>
                label.startsWith('(unset') || label === 'Other' ? 1 : 0;
            const byUnset = unsetRank(left.label) - unsetRank(right.label);
            if (byUnset !== 0) {
                return sortDir === 'asc' ? byUnset : -byUnset;
            }

            const byLabel = left.label.localeCompare(right.label, undefined, {
                sensitivity: 'base',
            });

            return sortDir === 'asc' ? byLabel : -byLabel;
        });
    }

    return sortByTotals(nodes, sortBy, sortDir);
}

function sortByTotals(
    nodes: InventoryTaxonomyTreeNode[],
    sortBy: InventoryByMainTypeSortKey,
    sortDir: 'asc' | 'desc',
): InventoryTaxonomyTreeNode[] {
    const sorted = [...nodes];
    sorted.sort((left, right) =>
        compareInventoryByMainTypeRows(
            {
                type: left.key,
                type_label: left.label,
                main_type: left.key,
                ...left.totals,
            },
            {
                type: right.key,
                type_label: right.label,
                main_type: right.key,
                ...right.totals,
            },
            sortBy,
            sortDir,
        ),
    );

    return sorted;
}

export function flattenVisibleInventoryTree(
    nodes: InventoryTaxonomyTreeNode[],
    expanded: Set<string>,
): InventoryTaxonomyTreeNode[] {
    const visible: InventoryTaxonomyTreeNode[] = [];
    for (const node of nodes) {
        visible.push(node);
        if (node.children.length > 0 && expanded.has(node.key)) {
            visible.push(...flattenVisibleInventoryTree(node.children, expanded));
        }
    }

    return visible;
}
