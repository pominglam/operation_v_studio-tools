import { describe, expect, it } from 'vitest';

import {
    customerPriceMatchesFormulaSelling,
    resolveOpvMarginCad,
    resolveSellingPriceCad,
    syncPricesAfterMerchandiserCommissionChange,
} from '../SpecialOrderPricingMath';

describe('SpecialOrderPricingMath — selling price with OPV margin cap', () => {
    const baseInput = {
        landedCostCad: '2767.98',
        merchandiserMultiplier: '1.00',
        ourPriceMultiplier: '1.40',
        merchandiserPriceCad: '',
        customerPriceCad: '',
        formulaMerchandiserPriceCad: null,
        formulaOurPriceCad: null,
        merchandiserCommissionOverrideCad: '',
        opvMarginOverrideCad: '',
        merchandiserCommissionCapCad: '50.00',
        opvMarginCapCad: '150.00',
    };

    it('uses spread + capped OPV margin, not spread × multiplier', () => {
        expect(resolveOpvMarginCad(baseInput)).toBe('150.00');
        expect(resolveSellingPriceCad(baseInput)).toBe('2917.98');
    });

    it('syncs customer price after merchandiser change with capped OPV margin', () => {
        const synced = syncPricesAfterMerchandiserCommissionChange(baseInput, 0);
        expect(synced.customerPriceCad).toBe('2917.98');
    });

    it('matches formula helper rejects stale spread × multiplier price', () => {
        const input = { ...baseInput, landedCostCad: '3779.15' };
        expect(resolveSellingPriceCad({ ...input, customerPriceCad: '' })).toBe('3929.15');
        expect(customerPriceMatchesFormulaSelling('5290.81', input)).toBe(false);
        expect(customerPriceMatchesFormulaSelling('3929.15', input)).toBe(true);
    });
});
