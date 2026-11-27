<?php

declare(strict_types=1);

namespace App\Services\PurchaseOrders\Exceptions;

use RuntimeException;

/**
 * Apply received found open store-preorder offers; SPA must confirm close before continuing.
 */
final class PurchaseOrderOpenStorePreordersRequireConfirmException extends RuntimeException
{
    /**
     * @param  list<array{id: string, sku: string, name: string}>  $offers
     */
    public function __construct(
        private readonly array $offers,
    ) {
        $count = count($offers);
        parent::__construct(
            $count === 1
                ? 'Confirm closing 1 open store-preorder offer before applying received stock.'
                : sprintf('Confirm closing %d open store-preorder offers before applying received stock.', $count),
        );
    }

    /**
     * @return list<array{id: string, sku: string, name: string}>
     */
    public function offers(): array
    {
        return $this->offers;
    }
}
