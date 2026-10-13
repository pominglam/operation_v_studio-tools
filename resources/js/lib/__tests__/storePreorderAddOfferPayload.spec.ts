import { describe, expect, it } from 'vitest';

import { asTrimmedString } from '../asTrimmedString';
import {
    storePreorderAddOfferCanSave,
    storePreorderAddOfferPayload,
} from '../storePreorderAddOfferPayload';

describe('storePreorderAddOfferPayload', () => {
    it('does not throw when deposit, sell, and cap were coerced to numbers', () => {
        const body = storePreorderAddOfferPayload({
            sku: 'OVS-e2e-laevatein',
            product_name: 'E2E Laevatein',
            description_html: null,
            selling_price: 208.99,
            deposit_percent: 20,
            cap_qty: 2,
            window_ends_on: '',
            eta_date: '',
            photo_ids: [],
        });

        expect(body.selling_price).toBe('208.99');
        expect(body.deposit_percent).toBe('20');
        expect(body.cap_qty).toBe(2);
        expect(body.sku).toBe('OVS-e2e-laevatein');
    });

    it('treats a numeric sell $ as filled so Open stays enabled', () => {
        expect(
            storePreorderAddOfferCanSave({
                product_name: 'E2E Laevatein',
                sku: 'OVS-e2e-laevatein',
                selling_price: 208.99,
            }),
        ).toBe(true);
        expect(asTrimmedString(20)).toBe('20');
    });
});
