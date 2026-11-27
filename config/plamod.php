<?php

declare(strict_types=1);

return [
    'purchase_order_reconcile' => [
        /**
         * Supplier order IDs that must never be deleted or line-reimported by reconcile
         * (shipping-only updates are still allowed).
         */
        'immutable_supplier_order_ids' => array_values(array_filter(array_map(
            static fn (string $id): string => trim($id),
            explode(',', (string) env('PLAMOD_PO_RECONCILE_IMMUTABLE_SUPPLIER_ORDER_IDS', '16863066')),
        ))),
    ],
];
