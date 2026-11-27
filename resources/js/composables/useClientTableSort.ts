import { ref, type Ref } from 'vue';

export type ClientSortDirection = 'asc' | 'desc';

/**
 * Client-side table sort helper.
 *
 * Supports both call styles used in the SPA:
 * - Legacy: `useClientTableSort<Col>()` + `sortedRows` / `headerClass`
 * - Newer: `useClientTableSort<Col>('col', 'asc')` + `sortItems` / `sortHeaderClass`
 */
export function useClientTableSort<TColumn extends string>(
    defaultColumn?: TColumn,
    defaultDirection: ClientSortDirection = 'asc',
): {
    sortBy: Ref<TColumn | null>;
    sortDir: Ref<ClientSortDirection>;
    toggleSort: (column: TColumn) => void;
    sortIndicator: (column: TColumn) => string;
    headerClass: (column: TColumn, inactiveClass?: string) => string;
    sortHeaderClass: (column: TColumn) => string;
    reset: () => void;
    sortedRows: <TRow>(
        rows: TRow[],
        compare: (a: TRow, b: TRow, column: TColumn) => number,
    ) => TRow[];
    sortItems: <TRow>(
        rows: TRow[],
        valueFor: (row: TRow, column: TColumn) => string | number | boolean | null | undefined,
    ) => TRow[];
} {
    const sortBy = ref<TColumn | null>(defaultColumn ?? null) as Ref<TColumn | null>;
    const sortDir = ref<ClientSortDirection>(defaultDirection);

    function toggleSort(column: TColumn): void {
        if (sortBy.value === column) {
            sortDir.value = sortDir.value === 'asc' ? 'desc' : 'asc';
            return;
        }

        sortBy.value = column;
        sortDir.value = 'asc';
    }

    function sortIndicator(column: TColumn): string {
        if (sortBy.value !== column) {
            return '';
        }

        return sortDir.value === 'asc' ? ' ▲' : ' ▼';
    }

    function headerClass(column: TColumn, inactiveClass = 'text-slate-500'): string {
        return sortBy.value === column ? 'text-slate-900' : inactiveClass;
    }

    function sortHeaderClass(column: TColumn): string {
        return headerClass(column, 'text-slate-600');
    }

    function reset(): void {
        sortBy.value = defaultColumn ?? null;
        sortDir.value = defaultDirection;
    }

    function sortedRows<TRow>(
        rows: TRow[],
        compare: (a: TRow, b: TRow, column: TColumn) => number,
    ): TRow[] {
        if (sortBy.value === null) {
            return rows;
        }

        const column = sortBy.value;
        const direction = sortDir.value;

        return [...rows].sort((left, right) => {
            const result = compare(left, right, column);
            return direction === 'asc' ? result : -result;
        });
    }

    function sortItems<TRow>(
        rows: TRow[],
        valueFor: (row: TRow, column: TColumn) => string | number | boolean | null | undefined,
    ): TRow[] {
        if (sortBy.value === null) {
            return rows;
        }

        const column = sortBy.value;
        const multiplier = sortDir.value === 'asc' ? 1 : -1;

        return [...rows].sort((left, right) => {
            const a = valueFor(left, column);
            const b = valueFor(right, column);

            if (a === b) {
                return 0;
            }
            if (a === null || a === undefined) {
                return 1;
            }
            if (b === null || b === undefined) {
                return -1;
            }

            if (typeof a === 'number' && typeof b === 'number') {
                return (a - b) * multiplier;
            }

            if (typeof a === 'boolean' && typeof b === 'boolean') {
                return (Number(a) - Number(b)) * multiplier;
            }

            return (
                String(a).localeCompare(String(b), undefined, { sensitivity: 'base' }) * multiplier
            );
        });
    }

    return {
        sortBy,
        sortDir,
        toggleSort,
        sortIndicator,
        headerClass,
        sortHeaderClass,
        reset,
        sortedRows,
        sortItems,
    };
}
