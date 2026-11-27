export type NavRouteContext = {
    path: string;
    routeName: string | symbol | null | undefined;
};

export type NavChildLink = {
    id: string;
    label: string;
    path: string;
    isActive: (ctx: NavRouteContext) => boolean;
};

export type NavGroup = {
    kind: 'group';
    id: string;
    label: string;
    children: NavChildLink[];
    isActive: (ctx: NavRouteContext) => boolean;
};

export type NavLink = {
    kind: 'link';
    id: string;
    label: string;
    path: string;
    isActive: (ctx: NavRouteContext) => boolean;
};

export type NavEntry = NavGroup | NavLink;

function pathStartsWith(prefix: string) {
    return ({ path }: NavRouteContext): boolean => path.startsWith(prefix);
}

function routeIs(name: string) {
    return ({ routeName }: NavRouteContext): boolean => routeName === name;
}

function anyActive(
    ctx: NavRouteContext,
    matchers: Array<(ctx: NavRouteContext) => boolean>,
): boolean {
    return matchers.some((match) => match(ctx));
}

/** Admin top navigation — grouped to limit horizontal sprawl. */
export const ADMIN_NAV_ENTRIES: NavEntry[] = [
    {
        kind: 'group',
        id: 'catalog',
        label: 'Catalog',
        isActive: (ctx) =>
            anyActive(ctx, [
                routeIs('products'),
                routeIs('store-preorders'),
                routeIs('product-taxonomy'),
                pathStartsWith('/inventory-check'),
                pathStartsWith('/inventory-sites') || pathStartsWith('/inventory-placements'),
                pathStartsWith('/price-research'),
            ]),
        children: [
            {
                id: 'products',
                label: 'Products',
                path: '/products',
                isActive: routeIs('products'),
            },
            {
                id: 'store-preorders',
                label: 'Store preorders',
                path: '/store-preorders',
                isActive: routeIs('store-preorders'),
            },
            {
                id: 'product-taxonomy',
                label: 'Taxonomy',
                path: '/products/taxonomy',
                isActive: routeIs('product-taxonomy'),
            },
            {
                id: 'inventory-check',
                label: 'Inventory Check',
                path: '/inventory-check',
                isActive: pathStartsWith('/inventory-check'),
            },
            {
                id: 'inventory-sites',
                label: 'Sites',
                path: '/inventory-sites',
                isActive:
                    pathStartsWith('/inventory-sites') || pathStartsWith('/inventory-placements'),
            },
            {
                id: 'price-research',
                label: 'Pricing',
                path: '/price-research',
                isActive: pathStartsWith('/price-research'),
            },
        ],
    },
    {
        kind: 'group',
        id: 'procurement',
        label: 'Procurement',
        isActive: (ctx) =>
            anyActive(ctx, [
                pathStartsWith('/purchase-orders'),
                pathStartsWith('/special-orders'),
                routeIs('preorders'),
                pathStartsWith('/restocking/plamod'),
                routeIs('plamod-stock-watch'),
            ]),
        children: [
            {
                id: 'purchase-orders',
                label: 'Purchase Orders',
                path: '/purchase-orders',
                isActive: pathStartsWith('/purchase-orders'),
            },
            {
                id: 'special-orders',
                label: 'Special Order',
                path: '/special-orders',
                isActive: pathStartsWith('/special-orders'),
            },
            {
                id: 'preorders',
                label: 'Plamod preorders',
                path: '/preorders',
                isActive: routeIs('preorders'),
            },
            {
                id: 'plamod-restock',
                label: 'Plamod Restock',
                path: '/restocking/plamod',
                isActive: pathStartsWith('/restocking/plamod'),
            },
            {
                id: 'plamod-stock-watch',
                label: 'Plamod stock watch',
                path: '/plamod/stock-watch',
                isActive: routeIs('plamod-stock-watch'),
            },
        ],
    },
    {
        kind: 'link',
        id: 'shopify-orders',
        label: 'Sales',
        path: '/orders',
        isActive: pathStartsWith('/orders'),
    },
    {
        kind: 'group',
        id: 'events',
        label: 'Events',
        isActive: (ctx) =>
            anyActive(ctx, [
                routeIs('store-events'),
                routeIs('marketing-notes'),
                routeIs('tcg-events'),
                routeIs('event-rsvp-openings'),
                routeIs('event-rsvp-defaults'),
                routeIs('event-rsvp-opening-new'),
                routeIs('event-rsvp-opening-edit'),
                routeIs('event-rsvp-opening-detail'),
            ]),
        children: [
            {
                id: 'store-events',
                label: 'Store events',
                path: '/store-events',
                isActive: routeIs('store-events'),
            },
            {
                id: 'event-rsvp-openings',
                label: 'Table space RSVP',
                path: '/event-rsvp/openings',
                isActive: (ctx) =>
                    anyActive(ctx, [
                        routeIs('event-rsvp-openings'),
                        routeIs('event-rsvp-opening-new'),
                        routeIs('event-rsvp-opening-edit'),
                        routeIs('event-rsvp-opening-detail'),
                    ]),
            },
            {
                id: 'event-rsvp-defaults',
                label: 'RSVP defaults',
                path: '/event-rsvp/defaults',
                isActive: routeIs('event-rsvp-defaults'),
            },
            {
                id: 'marketing-notes',
                label: 'Marketing notes',
                path: '/marketing-notes',
                isActive: routeIs('marketing-notes'),
            },
            {
                id: 'tcg-events',
                label: 'TCG Events',
                path: '/tcg-events',
                isActive: routeIs('tcg-events'),
            },
        ],
    },
    {
        kind: 'link',
        id: 'reports',
        label: 'Reports',
        path: '/reports/staff-orders',
        isActive: pathStartsWith('/reports'),
    },
    {
        kind: 'group',
        id: 'storefront',
        label: 'Storefront',
        isActive: (ctx) => anyActive(ctx, [routeIs('storefront-search-aliases')]),
        children: [
            {
                id: 'storefront-search-aliases',
                label: 'Search aliases',
                path: '/storefront/search-aliases',
                isActive: routeIs('storefront-search-aliases'),
            },
        ],
    },
    {
        kind: 'group',
        id: 'system',
        label: 'System',
        isActive: (ctx) =>
            anyActive(ctx, [
                routeIs('maintenance'),
                routeIs('sync-progress'),
                routeIs('shopify-webhooks'),
            ]),
        children: [
            {
                id: 'maintenance',
                label: 'Maintenance',
                path: '/maintenance',
                isActive: routeIs('maintenance'),
            },
            {
                id: 'sync-progress',
                label: 'Sync progress',
                path: '/sync-progress',
                isActive: routeIs('sync-progress'),
            },
            {
                id: 'shopify-webhooks',
                label: 'Webhook logs',
                path: '/shopify/webhooks',
                isActive: routeIs('shopify-webhooks'),
            },
        ],
    },
];

export function navRouteContext(
    path: string,
    routeName: string | symbol | null | undefined,
): NavRouteContext {
    return { path, routeName };
}
