import { describe, expect, it } from 'vitest';
import { computed } from 'vue';

import { useClientTableSort } from '../useClientTableSort';

describe('useClientTableSort', () => {
    it('sorts rows ascending and toggles to descending', () => {
        const sort = useClientTableSort<'cost'>();
        const rows = [
            { sku: 'HIGH', cost: '30.00' },
            { sku: 'LOW', cost: '10.00' },
        ];

        const sorted = computed(() => {
            const column = sort.sortBy.value;
            const direction = sort.sortDir.value;
            if (column === null) return rows;

            return [...rows].sort((left, right) => {
                const result = Number(left.cost) - Number(right.cost);
                return direction === 'asc' ? result : -result;
            });
        });

        expect(sorted.value.map((row) => row.sku)).toEqual(['HIGH', 'LOW']);

        sort.toggleSort('cost');

        expect(sorted.value.map((row) => row.sku)).toEqual(['LOW', 'HIGH']);
        expect(sort.sortIndicator('cost')).toBe(' ▲');

        sort.toggleSort('cost');

        expect(sorted.value.map((row) => row.sku)).toEqual(['HIGH', 'LOW']);
        expect(sort.sortIndicator('cost')).toBe(' ▼');
    });

    it('keeps legacy sortedRows/headerClass so month retention table can mount', () => {
        const sort = useClientTableSort<'month'>();
        sort.sortBy.value = 'month';
        sort.sortDir.value = 'desc';

        const rows = [
            { month: '2026-01', buyers: 1 },
            { month: '2026-02', buyers: 2 },
        ];

        const sorted = sort.sortedRows(rows, (left, right, column) =>
            left[column].localeCompare(right[column]),
        );

        expect(sorted.map((row) => row.month)).toEqual(['2026-02', '2026-01']);
        expect(sort.headerClass('month')).toBe('text-slate-900');
        expect(typeof sort.sortedRows).toBe('function');
        expect(typeof sort.headerClass).toBe('function');
    });
});
