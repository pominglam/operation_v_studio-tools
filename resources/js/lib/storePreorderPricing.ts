import { parseMoney } from './money';

/** Same rounding as `PlamodRestockCostCalculator::newLandedBreakdown`. */
export function estimatedShippingFromCost(
    productCost: string | number | null | undefined,
    shippingPercent: number,
): string | null {
    const product = parseMoney(productCost);
    if (product === null || product <= 0) {
        return null;
    }

    const percent = Number.isFinite(shippingPercent) ? Math.max(0, shippingPercent) : 5;
    const shipping = Math.round(product * (percent / 100) * 100) / 100;

    return shipping.toFixed(2);
}

/** Same rounding as `PlamodRestockCostCalculator::newLandedBreakdown`. */
export function estimatedLandedFromCost(
    productCost: string | number | null | undefined,
    shippingPercent: number,
): string | null {
    const product = parseMoney(productCost);
    if (product === null || product <= 0) {
        return null;
    }

    const shipping = estimatedShippingFromCost(productCost, shippingPercent);
    const ship = parseMoney(shipping);
    if (ship === null) {
        return null;
    }

    const landed = Math.round((product + ship) * 100) / 100;

    return landed.toFixed(2);
}

/** Sell $ ÷ estimated landed, two decimals — same as PO set-prices Mult. */
export function multiplierFromSellAndLanded(
    sellPrice: string | number | null | undefined,
    landed: string | null | undefined,
): string | null {
    const sell = parseMoney(sellPrice);
    const cost = parseMoney(landed);
    if (sell === null || cost === null || sell <= 0 || cost <= 0) {
        return null;
    }

    return (sell / cost).toFixed(2);
}

export function suggestedSellFromLanded(
    landed: string | number | null | undefined,
    multiplier: number,
): string | null {
    const cost = parseMoney(landed);
    if (cost === null || cost <= 0 || !Number.isFinite(multiplier) || multiplier <= 0) {
        return null;
    }

    const target = cost * multiplier;
    const low = Math.floor(target) - 0.01;
    const high = Math.floor(target) + 0.99;
    const pick = Math.abs(high - target) <= Math.abs(target - low) ? high : low;

    return Math.max(0.99, pick).toFixed(2);
}

export function formatShippingPercentLabel(shippingPercent: number): string {
    if (!Number.isFinite(shippingPercent)) {
        return '5%';
    }

    const rounded = Math.round(shippingPercent * 100) / 100;
    const label = Number.isInteger(rounded)
        ? String(rounded)
        : rounded.toFixed(2).replace(/0+$/, '').replace(/\.$/, '');

    return `${label}%`;
}
