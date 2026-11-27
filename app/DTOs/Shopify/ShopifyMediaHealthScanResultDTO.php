<?php

declare(strict_types=1);

namespace App\DTOs\Shopify;

final readonly class ShopifyMediaHealthScanResultDTO
{
    /**
     * @param  array<int, ShopifyMediaHealthProductIssueDTO>  $issues
     */
    public function __construct(
        public int $scanned,
        public int $skipped,
        public array $issues,
    ) {}

    /**
     * @return list<ShopifyMediaHealthProductIssueDTO>
     */
    public function repairCandidates(): array
    {
        return array_values(array_filter(
            $this->issues,
            static fn (ShopifyMediaHealthProductIssueDTO $issue): bool => $issue->needsRepair(),
        ));
    }
}
