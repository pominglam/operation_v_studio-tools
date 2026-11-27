<?php

declare(strict_types=1);

namespace App\DTOs\Storefront;

final class ModelKitStorefrontIndexHealthReport
{
    /**
     * @param  list<string>  $missingHandlesSample
     * @param  list<string>  $fixableHandlesSample  Admin still has a featured image; index did not
     */
    public function __construct(
        public readonly bool $ok,
        public readonly int $productCount,
        public readonly int $withImageCount,
        public readonly int $missingImageCount,
        public readonly int $fixableMissingCount,
        public readonly array $missingHandlesSample,
        public readonly array $fixableHandlesSample,
    ) {}
}
