import type { StorePreorderRow } from '../types/storePreorder';

/** Merge a PATCH row onto the list row; keep Shopify stats when the API omits them. */
export function mergeStorePreorderRowPatch(
    previous: StorePreorderRow,
    updated: StorePreorderRow,
): StorePreorderRow {
    return {
        ...updated,
        order_count: updated.order_count ?? previous.order_count,
        unit_qty: updated.unit_qty ?? previous.unit_qty,
    };
}
