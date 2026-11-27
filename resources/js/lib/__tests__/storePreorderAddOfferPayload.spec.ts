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

    it('includes operator ETA from Add offer in the manual open payload', () => {
        const body = storePreorderAddOfferPayload({
            sku: '5074319',
            product_name: 'GUNDAM ASSEMBLE STARTER SET 01 [ST01]',
            description_html: null,
            selling_price: 45.99,
            deposit_percent: 20,
            cap_qty: 10,
            window_ends_on: '2026-11-15',
            eta_date: '2026-12-03',
            photo_ids: [],
        });

        expect(body.eta_date).toBe('2026-12-03');
        expect(body.window_ends_on).toBe('2026-11-15');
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
