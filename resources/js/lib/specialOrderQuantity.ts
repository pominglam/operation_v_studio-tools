export const DEFAULT_SPECIAL_ORDER_QUANTITY = 1;

export function specialOrderQuantity(value: number | string | null | undefined): number {
    const numeric = typeof value === 'number' ? value : Number(String(value ?? '').trim());
    if (!Number.isFinite(numeric) || numeric < 1) {
        return DEFAULT_SPECIAL_ORDER_QUANTITY;
    }

    return Math.min(999, Math.floor(numeric));
}

export function formatSpecialOrderProductQtyLabel(
    productName: string | null | undefined,
    quantity: number | string | null | undefined,
): string {
    const name = (productName ?? '').trim();
    const qty = specialOrderQuantity(quantity);
    if (name === '' || qty <= 1) {
        return name;
    }

    return `${name} ×${qty}`;
}

export function scaleSpecialOrderCapCad(
    capCad: string | null | undefined,
    quantity: number | string | null | undefined,
): string | null {
    if (capCad == null || String(capCad).trim() === '') {
        return null;
    }

    const qty = specialOrderQuantity(quantity);
    const amount = Number(String(capCad).trim());
    if (!Number.isFinite(amount) || amount < 0) {
        return null;
    }

    return (amount * qty).toFixed(2);
}
