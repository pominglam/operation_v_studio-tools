import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';

import StorePreordersToolbar from '../StorePreordersToolbar.vue';

function mountToolbar() {
    return mount(StorePreordersToolbar, {
        props: {
            search: '',
            status: 'open',
            sortBy: 'closing',
            closesOn: '',
            closingDates: [],
            hasUnits: false,
            loading: false,
            selectedCount: 0,
            bulkBusy: false,
            pushBusy: false,
            orderTotals: { order_count: 0, unit_qty: 0 },
        },
        global: {
            stubs: {
                RouterLink: {
                    template: '<a><slot /></a>',
                },
            },
        },
    });
}

describe('StorePreordersToolbar', () => {
    it('runs search instead of push to store when Enter is pressed in search', async () => {
        const wrapper = mountToolbar();
        const search = wrapper.get('#store-preorders-search');

        await search.setValue('snaa');
        await search.trigger('keydown', { key: 'Enter' });

        expect(wrapper.emitted('search')).toHaveLength(1);
        expect(wrapper.emitted('push-shopify')).toBeUndefined();
    });

    it('renders Push to store as a secondary button', () => {
        const wrapper = mountToolbar();
        const push = wrapper.get('[data-testid="store-preorders-push-shopify"]');

        expect(push.classes()).toContain('bg-white');
        expect(push.classes()).toContain('border-slate-300');
        expect(push.classes()).not.toContain('bg-slate-900');
    });
});
