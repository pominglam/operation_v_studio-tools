<?php

declare(strict_types=1);

namespace App\DTOs\Plamod;

final readonly class PlamodFutureArrivalCheckResult
{
    /**
     * @param  list<array{batch_key: string, name: string}>  $newBatches
     * @param  list<string>  $errors
     */
    public function __construct(
        public int $listed,
        public int $newCount,
        public int $notified,
        public bool $refreshQueued,
        public array $newBatches,
        public array $errors,
    ) {}
}
