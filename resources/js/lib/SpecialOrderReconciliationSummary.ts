export type ReconciliationSummaryRow = {
    key: string;
    label: string;
    originalText: string | null;
    quantityText: string | null;
    cadText: string | null;
    isPrimary?: boolean;
    isTotal?: boolean;
    editable?: 'merchandiser-commission';
};

export type BuildSpecialOrderReconciliationSummaryInput = {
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
    payMerchandiserCad: string | null;
    customerPriceCad: string | null;
    opvMarginCad: string | null;
};

function parsePositive(value: string | null | undefined): number | null {
    if (value === null || value === undefined) {
        return null;
    }

    const trimmed = value.trim().replace(/^\$/, '').replace(/,/g, '');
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

/**
 * Effective multiplier from settlement CAD: base × (1 + part/base) = base + part.
 * e.g. commission on landed → "1.05 × landed"; OPV margin on spread → "1.15 × spread".
 */
export function formatEffectiveMultiplierHint(
    baseCad: string | null,
    partCad: string | null,
    baseLabel: 'landed' | 'spread',
): string | null {
    const base = parsePositive(baseCad);
    const part = parsePositive(partCad);
    if (base === null || base <= 0 || part === null) {
        return null;
    }

    return `${(1 + part / base).toFixed(2)} × ${baseLabel}`;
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
    const cad = cadFromForeignAmount(amount, currency, fxRateToCad);
    if (cad === null) {
        return null;
    }

    return (Number(cad) * Math.max(1, quantity)).toFixed(2);
}

function buildCostRow(
    key: string,
    label: string,
    amount: string,
    currency: string,
    currencyLabel: string,
    fxRateToCad: string | null,
    quantity: number,
): ReconciliationSummaryRow {
    const numeric = parsePositive(amount);
    if (numeric === null) {
        return { key, label, originalText: null, quantityText: null, cadText: null };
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
    };
}

function buildCadOnlyRow(
    key: string,
    label: string,
    cad: string | null,
    options: {
        isPrimary?: boolean;
        isTotal?: boolean;
        originalText?: string | null;
        editable?: 'merchandiser-commission';
    } = {},
): ReconciliationSummaryRow {
    const cadValue = parsePositive(cad);
    if (cadValue === null) {
        return {
            key,
            label,
            originalText: options.originalText ?? null,
            quantityText: null,
            cadText: null,
            isPrimary: options.isPrimary,
            isTotal: options.isTotal,
            editable: options.editable,
        };
    }

    return {
        key,
        label,
        originalText: options.originalText ?? null,
        quantityText: null,
        cadText: formatCurrencyAmount(cadValue, 'CAD'),
        isPrimary: options.isPrimary,
        isTotal: options.isTotal,
        editable: options.editable,
    };
}

export function buildSpecialOrderReconciliationSummary(
    input: BuildSpecialOrderReconciliationSummaryInput,
): ReconciliationSummaryRow[] {
    const quantity = Math.max(1, input.quantity);
    const commissionHint = formatEffectiveMultiplierHint(
        input.landedCostCad,
        input.merchandiserCommissionCad,
        'landed',
    );
    const opvMarginHint = formatEffectiveMultiplierHint(
        input.payMerchandiserCad,
        input.opvMarginCad,
        'spread',
    );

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
            {
                originalText: commissionHint,
                editable: 'merchandiser-commission',
            },
        ),
        buildCadOnlyRow('pay-merchandiser', 'Pay merchandiser', input.payMerchandiserCad, {
            isPrimary: true,
        }),
        buildCadOnlyRow('customer-price', 'Customer price', input.customerPriceCad, {
            isTotal: true,
        }),
        buildCadOnlyRow('opv-margin', 'OPV margin', input.opvMarginCad, {
            originalText: opvMarginHint,
        }),
    ];
}

export function reconciliationSummaryHasValues(rows: ReconciliationSummaryRow[]): boolean {
    return rows.some(
        (row) => row.originalText !== null || row.quantityText !== null || row.cadText !== null,
    );
}

export function reconciliationSummaryShowsOriginalColumn(
    rows: ReconciliationSummaryRow[],
): boolean {
    return rows.some((row) => row.originalText !== null);
}

export function formatReconciliationSummaryCell(value: string | null): string {
    if (value === null || value.trim() === '') {
        return '—';
    }

    return value;
}
