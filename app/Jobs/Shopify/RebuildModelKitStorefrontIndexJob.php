<?php

declare(strict_types=1);

namespace App\Jobs\Shopify;

use App\Services\Storefront\ModelKitStorefrontIndexHealthLoopService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

final class RebuildModelKitStorefrontIndexJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public const string QUEUE = 'shopify';

    public const string UNIQUE_ID = 'storefront-mk-index-rebuild';

    public int $timeout = 900;

    public int $tries = 2;

    public int $uniqueFor = 900;

    public function __construct()
    {
        $this->onQueue(self::QUEUE);
    }

    public function uniqueId(): string
    {
        return self::UNIQUE_ID;
    }

    public function handle(ModelKitStorefrontIndexHealthLoopService $healthLoop): void
    {
        $result = $healthLoop->rebuildUntilHealthy();

        Log::info('storefront.mk_index.rebuilt', [
            'product_count' => $result->rebuild->productCount,
            'bytes' => $result->rebuild->bytes,
            'theme_ids' => $result->rebuild->themeIds,
            'write_passes' => $result->rebuild->writePasses,
            'generated_at' => $result->rebuild->generatedAt,
            'health_ok' => $result->ok,
            'health_attempts' => $result->attempts,
            'with_image' => $result->health->withImageCount,
            'missing_image' => $result->health->missingImageCount,
            'fixable_missing' => $result->health->fixableMissingCount,
            'notified' => $result->notified,
        ]);

        if (! $result->ok) {
            throw new \RuntimeException(
                'MK index image health failed after '.$result->maxAttempts.' attempts (fixable missing: '.$result->health->fixableMissingCount.').',
            );
        }
    }
}
