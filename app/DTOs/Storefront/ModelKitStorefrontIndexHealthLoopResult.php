<?php

declare(strict_types=1);

namespace App\DTOs\Storefront;

final class ModelKitStorefrontIndexHealthLoopResult
{
    public function __construct(
        public readonly bool $ok,
        public readonly int $attempts,
        public readonly int $maxAttempts,
        public readonly bool $notified,
        public readonly ModelKitStorefrontIndexRebuildResult $rebuild,
        public readonly ModelKitStorefrontIndexHealthReport $health,
    ) {}
}
