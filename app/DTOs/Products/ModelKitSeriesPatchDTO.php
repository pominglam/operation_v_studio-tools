<?php

declare(strict_types=1);

namespace App\DTOs\Products;

final readonly class ModelKitSeriesPatchDTO
{
    public function __construct(
        public string $sku,
        public ?string $series,
        public string $reason,
        public ?string $productLine = null,
    ) {}
}
