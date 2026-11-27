import { isPurchaseOrderBetaPath } from './purchaseOrderBeta';

export function isFullWidthAppPath(path: string): boolean {
    if (path.startsWith('/price-research')) return true;
    if (path === '/products' || path.startsWith('/products/taxonomy')) return true;
    if (path.startsWith('/purchase-orders/')) return true;
    if (path.startsWith('/restocking/plamod')) return true;
    if (path.startsWith('/reports/inventory-by-main-type')) return true;
    return false;
}

export function isStandaloneAppChromePath(path: string): boolean {
    if (isPurchaseOrderBetaPath(path)) {
        return true;
    }

    return /^\/purchase-orders\/[^/]+\/preorder-pick-list\/?$/.test(path);
}
