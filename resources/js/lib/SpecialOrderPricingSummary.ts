export type PricingSummaryRow = {
    key: string;
    label: string;
    originalText: string | null;
    quantityText: string | null;
    cadText: string | null;
    editable: 'merchandiser-commission' | 'opv-markup' | 'customer-price' | 'deposit' | null;
    tierControls?: 'merchandiser' | 'our-offer' | null;
};

export type BuildSpecialOrderPricingSummaryInput = {
    quantity: number;
    productCostAmount: string;
    productCostCurrency: string;
    productCostCurrencyLabel: string;
    productFxRateToCad: string | null;
    shippingCostAmount: string;
    shippingCostCurrency: string;
    shippingCostCurrencyLabel: string;
    shippingFxRateToCad: string | null;
    landedCostCad: string | null;
    merchandiserCommissionCad: string | null;
    opvMarkupCad: string | null;
    sellingPriceCad: string | null;
    depositCad: string | null;
    remainingCad: string | null;
};

function parsePositive(value: string | null | undefined): number | null {
    if (value === null || value === undefined) {
        return null;
    }

    const trimmed = value.trim();
    if (trimmed === '') {
        return null;
    }

    const numeric = Number(trimmed);
    if (!Number.isFinite(numeric) || numeric < 0) {
        return null;
    }

    return numeric;
}

function formatCurrencyAmount(value: number, currencyLabel: string): string {
    return `${value.toFixed(2)} ${currencyLabel}`;
}

function cadFromForeignAmount(
    amount: string,
    currency: string,
    fxRateToCad: string | null,
): string | null {
    const numeric = parsePositive(amount);
    if (numeric === null) {
        return null;
    }

    if (currency === 'CAD') {
        return numeric.toFixed(2);
    }

    const fx = parsePositive(fxRateToCad);
    if (fx === null) {
        return null;
    }

    return (numeric * fx).toFixed(2);
}

function quantityLabel(quantity: number): string {
    return `×${Math.max(1, quantity)}`;
}

function lineCadFromUnit(
    amount: string,
    currency: string,
    fxRateToCad: string | null,
    quantity: number,
): string | null {
    const unitCad = cadFromForeignAmount(amount, currency, fxRateToCad);
    if (unitCad === null) {
        return null;
    }

    return (Number(unitCad) * Math.max(1, quantity)).toFixed(2);
}

function buildCostRow(
    key: string,
    label: string,
    amount: string,
    currency: string,
    currencyLabel: string,
    fxRateToCad: string | null,
    quantity: number,
): PricingSummaryRow {
    const numeric = parsePositive(amount);
    if (numeric === null) {
        return {
            key,
            label,
            originalText: null,
            quantityText: null,
            cadText: null,
            editable: null,
        };
    }

    const lineCad = lineCadFromUnit(amount, currency, fxRateToCad, quantity);
    const originalText =
        currency === 'CAD' ? null : formatCurrencyAmount(numeric, currencyLabel || currency);

    return {
        key,
        label,
        originalText,
        quantityText: quantityLabel(quantity),
        cadText: lineCad !== null ? formatCurrencyAmount(Number(lineCad), 'CAD') : null,
        editable: null,
    };
}

function buildCadOnlyRow(
    key: string,
    label: string,
    cad: string | null,
    editable: PricingSummaryRow['editable'] = null,
    tierControls: PricingSummaryRow['tierControls'] = null,
): PricingSummaryRow {
    const cadValue = parsePositive(cad);
    if (cadValue === null) {
        return {
            key,
            label,
            originalText: null,
            quantityText: null,
            cadText: null,
            editable,
            tierControls,
        };
    }

    return {
        key,
        label,
        originalText: null,
        quantityText: null,
        cadText: formatCurrencyAmount(cadValue, 'CAD'),
        editable,
        tierControls,
    };
}

export function buildSpecialOrderPricingSummary(
    input: BuildSpecialOrderPricingSummaryInput,
): PricingSummaryRow[] {
    const quantity = Math.max(1, input.quantity);

    return [
        buildCostRow(
            'source-cost',
            'Source cost',
            input.productCostAmount,
            input.productCostCurrency,
            input.productCostCurrencyLabel,
            input.productFxRateToCad,
            quantity,
        ),
        buildCostRow(
            'shipping-cost',
            'Shipping cost',
            input.shippingCostAmount,
            input.shippingCostCurrency,
            input.shippingCostCurrencyLabel,
            input.shippingFxRateToCad,
            quantity,
        ),
        buildCadOnlyRow('landed-cost', 'Landed cost', input.landedCostCad),
        buildCadOnlyRow(
            'merchandiser-commission',
            'Merchandiser commission',
            input.merchandiserCommissionCad,
            'merchandiser-commission',
            'merchandiser',
        ),
        buildCadOnlyRow('opv-markup', 'OPV markup', input.opvMarkupCad, 'opv-markup', 'our-offer'),
        buildCadOnlyRow('selling-price', 'Selling price', input.sellingPriceCad, 'customer-price'),
        buildCadOnlyRow('deposit', 'Deposit', input.depositCad, 'deposit'),
        buildCadOnlyRow('remaining', 'Remaining', input.remainingCad),
    ];
}

export function pricingSummaryHasValues(rows: PricingSummaryRow[]): boolean {
    return rows.some(
        (row) => row.originalText !== null || row.quantityText !== null || row.cadText !== null,
    );
}

export function pricingSummaryShowsOriginalColumn(rows: PricingSummaryRow[]): boolean {
    return rows.some((row) => row.originalText !== null);
}

export function formatPricingSummaryCell(value: string | null): string {
    if (value === null || value.trim() === '') {
        return '—';
    }

    return value;
}
