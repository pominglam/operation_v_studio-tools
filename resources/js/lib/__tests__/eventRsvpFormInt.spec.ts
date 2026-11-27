import { describe, expect, it } from 'vitest';
import { parseOptionalFormInt } from '../eventRsvp';

describe('parseOptionalFormInt', () => {
    it('accepts numeric input from v-model.number', () => {
        expect(parseOptionalFormInt(12)).toBe(12);
    });

    it('accepts string input and trims', () => {
        expect(parseOptionalFormInt('  8 ')).toBe(8);
    });

    it('returns null for empty string and blank', () => {
        expect(parseOptionalFormInt('')).toBeNull();
        expect(parseOptionalFormInt('   ')).toBeNull();
        expect(parseOptionalFormInt(null)).toBeNull();
        expect(parseOptionalFormInt(undefined)).toBeNull();
    });
});
