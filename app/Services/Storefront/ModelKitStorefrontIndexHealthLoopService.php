<?php

declare(strict_types=1);

namespace App\Services\Storefront;

use App\DTOs\Storefront\ModelKitStorefrontIndexHealthLoopResult;
use App\DTOs\Storefront\ModelKitStorefrontIndexHealthReport;
use App\DTOs\Storefront\ModelKitStorefrontIndexRebuildResult;
use Illuminate\Support\Facades\Log;

/**
 * Rebuild → check images → rebuild again until healthy or max attempts, then email.
 */
final class ModelKitStorefrontIndexHealthLoopService
{
    public function __construct(
        private readonly ModelKitStorefrontIndexRebuildService $rebuild,
        private readonly ModelKitStorefrontIndexImageHealthChecker $checker,
        private readonly ModelKitStorefrontIndexHealthExhaustedNotifier $notifier,
    ) {}

    public function rebuildUntilHealthy(): ModelKitStorefrontIndexHealthLoopResult
    {
        $maxAttempts = max(1, (int) config('shopify.mk_storefront_index.health_max_attempts', 5));
        $attempt = 0;
        $rebuild = null;
        $health = null;

        do {
            $attempt++;
            $pack = $this->rebuild->rebuildWithDocument();
            $rebuild = $pack['result'];
            $health = $this->checker->assess($pack['document']);
            $this->logAttempt($attempt, $maxAttempts, $health);

            if ($health->ok) {
                return $this->result($rebuild, $health, $attempt, $maxAttempts, false);
            }
        } while ($attempt < $maxAttempts);

        /** @var ModelKitStorefrontIndexRebuildResult $rebuild */
        /** @var ModelKitStorefrontIndexHealthReport $health */
        $failed = $this->result($rebuild, $health, $attempt, $maxAttempts, false);

        return $this->result($rebuild, $health, $attempt, $maxAttempts, $this->notifier->notify($failed));
    }

    private function logAttempt(int $attempt, int $maxAttempts, ModelKitStorefrontIndexHealthReport $health): void
    {
        Log::info('storefront.mk_index.health_attempt', [
            'attempt' => $attempt,
            'max_attempts' => $maxAttempts,
            'ok' => $health->ok,
            'product_count' => $health->productCount,
            'with_image' => $health->withImageCount,
            'missing_image' => $health->missingImageCount,
            'fixable_missing' => $health->fixableMissingCount,
        ]);
    }

    private function result(
        ModelKitStorefrontIndexRebuildResult $rebuild,
        ModelKitStorefrontIndexHealthReport $health,
        int $attempt,
        int $maxAttempts,
        bool $notified,
    ): ModelKitStorefrontIndexHealthLoopResult {
        return new ModelKitStorefrontIndexHealthLoopResult(
            ok: $health->ok,
            attempts: $attempt,
            maxAttempts: $maxAttempts,
            notified: $notified,
            rebuild: $rebuild,
            health: $health,
        );
    }
}
