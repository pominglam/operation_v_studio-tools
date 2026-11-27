<?php

declare(strict_types=1);

namespace App\DTOs\Shopify;

final readonly class ShopifyMediaHealthProductIssueDTO
{
    public function __construct(
        public string $productUuid,
        public string $sku,
        public string $handle,
        public string $shopifyProductGid,
        public int $expectedImages,
        public int $readyImages,
        public int $failedImages,
        public int $processingImages,
    ) {}

    public function needsRepair(): bool
    {
        if ($this->failedImages > 0) {
            return true;
        }

        return $this->processingImages === 0 && $this->readyImages < $this->expectedImages;
    }
}
