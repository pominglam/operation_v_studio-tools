import { describe, expect, it } from 'vitest';

import {
    buildInventoryByMainTypeCatalogSkusUrl,
    buildInventoryByMainTypeProductsUrl,
    drillDownTargetFromReportRow,
    mainTypeToProductsFilter,
    typeToProductsFilter,
} from '../inventoryByMainTypeProductsLinks';
import {
    PRODUCTS_FILTER_EMPTY_MAIN_TYPE,
    PRODUCTS_FILTER_EMPTY_TYPE,
} from '../productsUrlFilters';

describe('inventoryByMainTypeProductsLinks', () => {
    it('maps unset main type and type to the products empty sentinels', () => {
        expect(mainTypeToProductsFilter('')).toBe(PRODUCTS_FILTER_EMPTY_MAIN_TYPE);
        expect(mainTypeToProductsFilter('model kit')).toBe('model kit');
        expect(typeToProductsFilter('')).toBe(PRODUCTS_FILTER_EMPTY_TYPE);
        expect(typeToProductsFilter('HG')).toBe('HG');
    });

    it('builds catalog SKU drill-down URLs with department filters', () => {
        const url = buildInventoryByMainTypeCatalogSkusUrl({
            departments: ['model kits'],
            grades: ['HG'],
        });
        expect(url).toContain('/products?');
        expect(url).toContain('filters_from=url');
        expect(url).toContain('archived=active');
        expect(url).not.toContain('store_preorder=');
        expect(url).toContain('departments%5B%5D=model+kits');
        expect(url).toContain('grades%5B%5D=HG');
    });

    it('builds drill-down URLs with multiple departments when a section spans buckets', () => {
        const url = buildInventoryByMainTypeProductsUrl('catalog_skus', {
            departments: ['model kits', 'accessories'],
        });
        expect(url).toContain('departments%5B%5D=model+kits');
        expect(url).toContain('departments%5B%5D=accessories');
        expect(url).not.toContain('store_preorder=');
    });

    it('builds on-hand unique SKU drill-down URLs with available_min=1', () => {
        const url = buildInventoryByMainTypeProductsUrl('skus_on_hand', {
            departments: ['tools'],
            workshopShelves: ['pliers'],
        });
        expect(url).toContain('available_min=1');
        expect(url).toContain('archived=active');
        expect(url).toContain('departments%5B%5D=tools');
        expect(url).toContain('workshop_shelves%5B%5D=pliers');
    });

    it('builds missing-landed drill-down without forcing store_preorder=all', () => {
        const url = buildInventoryByMainTypeProductsUrl('skus_missing_landed_cost', {
            departments: ['model kits', 'accessories'],
        });
        expect(url).toContain('available_min=1');
        expect(url).toContain('missing_landed_cost=1');
        expect(url).not.toContain('store_preorder=');
        expect(url).toContain('departments%5B%5D=model+kits');
        expect(url).toContain('departments%5B%5D=accessories');
    });

    it('uses merged drill-down filters from report rows', () => {
        const target = drillDownTargetFromReportRow({
            main_type: 'tools',
            type: 'PAINT',
            department: 'tools',
            drill_down_departments: ['tools', 'supplies', 'paints'],
        });
        expect(target).toEqual({
            departments: ['tools', 'supplies', 'paints'],
            productLines: [],
            workshopShelves: [],
            grades: [],
            sublines: [],
            seriesValues: [],
            types: [],
        });
    });

    it('builds totals drill-down URLs without department filters', () => {
        const url = buildInventoryByMainTypeCatalogSkusUrl(null);
        expect(url).toContain('filters_from=url');
        expect(url).toContain('archived=active');
        expect(url).not.toContain('departments');
        expect(url).not.toContain('types');
    });
});
