import { parseMoney } from './money';

export const DEFAULT_CATALOG_MARGIN = 1.5;

export function resolveLandedUnitCost(
    latestLanded: string | null | undefined,
    latestUnit: string | null | undefined,
): number | null {
    return parseMoney(latestLanded ?? latestUnit);
}

export function formatMultiplier(selling: string | null | undefined, landed: number | null): string | null {
    const sell = parseMoney(selling);
    if (sell === null || landed === null || landed <= 0) {
        return null;
    }

    return (sell / landed).toFixed(2);
}

export function formatTargetSellingPrice(landed: number | null, multiplier = DEFAULT_CATALOG_MARGIN): string | null {
    if (landed === null || landed <= 0) {
        return null;
    }

    return (landed * multiplier).toFixed(2);
}
