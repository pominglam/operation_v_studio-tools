<?php

declare(strict_types=1);

namespace App\DTOs\Plamod;

final readonly class PlamodStockWatchCheckResult
{
    /**
     * @param  array<int, array{sku: string, message: string}>  $errors
     */
    public function __construct(
        public int $checked,
        public int $notified,
        public int $skipped,
        public array $errors,
    ) {}
}
