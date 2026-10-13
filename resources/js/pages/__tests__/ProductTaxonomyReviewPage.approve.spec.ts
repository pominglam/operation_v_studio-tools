import { flushPromises, mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vitest';

import ProductTaxonomyReviewPage from '../ProductTaxonomyReviewPage.vue';
import type { TaxonomyVerification } from '../../types/productTaxonomy';

vi.mock('../../lib/api', () => ({
    api: {
        get: vi.fn(),
        post: vi.fn(),
        patch: vi.fn(),
    },
}));

import { api } from '../../lib/api';

const values = {
    department: 'model kits',
    manufacturer: 'Bandai Spirits',
    franchise: 'Gundam',
    product_line: 'Gunpla',
    subline: null,
    grade: 'RG',
    series: 'G Gundam',
    scale: '1/144',
    workshop_shelf: null,
    workshop_facets: {},
    accessory_kind: null,
};

function verification(status: TaxonomyVerification['status'] = 'proposed'): TaxonomyVerification {
    return {
        id: 'ver-1',
        status,
        research_version: 'v1',
        overall_confidence: 83,
        research_method: 'rules',
        proposed_values: values,
        previous_values: values,
        evidence: {},
        operator_notes: null,
        series_resolution: {
            erp: 'G Gundam',
            plamod: null,
            rules: 'G Gundam',
            wiki: null,
            bandai: null,
            final_decision: 'G Gundam',
            confidence: 'high',
            plamod_url: null,
            wiki_url: null,
            bandai_url: null,
            decision_reason: null,
        },
        product: {
            ...values,
            id: 'prod-1',
            sku: '5063208',
            description: 'RG Burning Gundam',
            archived: false,
            published_on_shopify: true,
        },
    };
}

describe('ProductTaxonomyReviewPage approve', () => {
    beforeEach(() => {
        vi.clearAllMocks();
    });

    it('updates the approved row without reloading the queue', async () => {
        const getMock = api.get as unknown as ReturnType<typeof vi.fn>;
        const patchMock = api.patch as unknown as ReturnType<typeof vi.fn>;
        const row = verification();

        getMock.mockImplementation(async (url: string) => {
            if (url === '/api/v1/products/taxonomy/summary') {
                return {
                    data: {
                        data: {
                            total: 1209,
                            proposed: 16,
                            verified: 10,
                            overridden: 0,
                            low_confidence: 2,
                        },
                    },
                };
            }
            if (url === '/api/v1/products/taxonomy/verifications') {
                return {
                    data: {
                        data: [row],
                        meta: { last_page: 1, total: 1 },
                    },
                };
            }
            if (url === '/api/v1/products/taxonomy/filter-options') {
                return {
                    data: {
                        data: {
                            departments: [],
                            manufacturers: [],
                            franchises: [],
                            product_lines: [],
                            sublines: [],
                            grades: [],
                            series: [],
                            scales: [],
                            workshop_shelves: [],
                            accessory_kinds: [],
                        },
                    },
                };
            }
            throw new Error(`unexpected GET ${url}`);
        });
        patchMock.mockResolvedValue({
            data: { data: verification('verified') },
        });

        const wrapper = mount(ProductTaxonomyReviewPage);
        await flushPromises();

        expect(wrapper.get('[data-testid="taxonomy-approve"]').text()).toBe('Approve');
        getMock.mockClear();

        await wrapper.get('[data-testid="taxonomy-approve"]').trigger('click');
        await flushPromises();

        expect(patchMock).toHaveBeenCalledOnce();
        expect(getMock).not.toHaveBeenCalled();
        expect(wrapper.text()).toContain('Approved 5063208.');
        expect(wrapper.text()).toContain('15 proposed');
        expect(wrapper.text()).toContain('11 verified');
        expect(wrapper.find('[data-testid="taxonomy-approve"]').exists()).toBe(false);
        expect(wrapper.text()).toContain('G Gundam');
    });
});
