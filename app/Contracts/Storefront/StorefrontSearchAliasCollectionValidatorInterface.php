<?php

declare(strict_types=1);

namespace App\Contracts\Storefront;

interface StorefrontSearchAliasCollectionValidatorInterface
{
    /**
     * @throws \App\Services\Storefront\SearchAliases\Exceptions\StorefrontSearchAliasValidationException
     */
    public function assertCollectionAvailableOnOnlineStore(string $handle): void;
}
