import { asTrimmedString } from './asTrimmedString';

export type StorePreorderAddOfferFields = {
    sku: unknown;
    product_name: unknown;
    description_html: unknown;
    selling_price: unknown;
    po_cost_cad: unknown;
    deposit_percent: unknown;
    cap_qty: unknown;
    window_ends_on: unknown;
    eta_date: unknown;
    photo_ids: string[];
};

export type StorePreorderAddOfferBody = {
    sku: string;
    product_name: string;
    description_html: string | null;
    selling_price: string;
    po_cost_cad: string | null;
    deposit_percent: string;
    cap_qty: number | null;
    window_ends_on: string | null;
    eta_date: string | null;
    photo_ids: string[];
};

export function storePreorderAddOfferPayload(
    fields: StorePreorderAddOfferFields,
): StorePreorderAddOfferBody {
    const capRaw = asTrimmedString(fields.cap_qty);
    const description = asTrimmedString(fields.description_html);
    const closing = asTrimmedString(fields.window_ends_on);
    const eta = asTrimmedString(fields.eta_date);
    const poCost = asTrimmedString(fields.po_cost_cad);

    return {
        sku: asTrimmedString(fields.sku),
        product_name: asTrimmedString(fields.product_name),
        description_html: description === '' ? null : description,
        selling_price: asTrimmedString(fields.selling_price),
        po_cost_cad: poCost === '' ? null : poCost,
        deposit_percent: asTrimmedString(fields.deposit_percent),
        cap_qty: capRaw === '' ? null : Number(capRaw),
        window_ends_on: closing === '' ? null : closing,
        eta_date: eta === '' ? null : eta,
        photo_ids: fields.photo_ids,
    };
}

export function storePreorderAddOfferCanSave(fields: {
    product_name: unknown;
    sku: unknown;
    selling_price: unknown;
}): boolean {
    return (
        asTrimmedString(fields.product_name) !== '' &&
        asTrimmedString(fields.sku) !== '' &&
        asTrimmedString(fields.selling_price) !== ''
    );
}
