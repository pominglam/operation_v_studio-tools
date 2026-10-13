<?php

declare(strict_types=1);

namespace App\DTOs\StorePreorders;

final readonly class StorePreorderExistingProductOpenResult
{
    /**
     * @param  list<string>  $missingPriceSkus
     * @param  list<string>  $archivedSkus
     */
    public function __construct(
        public StorePreorderOpenResult $openResult,
        public array $missingPriceSkus,
        public array $archivedSkus,
    ) {}

    public function withOpenResult(StorePreorderOpenResult $openResult): self
    {
        return new self($openResult, $this->missingPriceSkus, $this->archivedSkus);
    }
}
