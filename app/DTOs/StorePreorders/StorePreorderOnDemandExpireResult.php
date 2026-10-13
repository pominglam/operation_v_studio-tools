<?php

declare(strict_types=1);

namespace App\DTOs\StorePreorders;

final readonly class StorePreorderOnDemandExpireResult
{
    /**
     * @param  list<array{sku: string, message: string}>  $errors
     */
    public function __construct(
        public int $checked,
        public int $present,
        public int $missing,
        public int $closed,
        public int $shopifyPushed,
        public int $shopifyFailed,
        public array $errors,
    ) {}
}
