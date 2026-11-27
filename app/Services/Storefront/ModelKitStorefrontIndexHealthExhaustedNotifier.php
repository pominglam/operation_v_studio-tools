<?php

declare(strict_types=1);

namespace App\Services\Storefront;

use App\DTOs\Storefront\ModelKitStorefrontIndexHealthLoopResult;
use App\Services\System\SystemAdminNotifyService;
use Illuminate\Support\Facades\Log;

final class ModelKitStorefrontIndexHealthExhaustedNotifier
{
    public function __construct(
        private readonly SystemAdminNotifyService $adminNotify,
    ) {}

    public function notify(ModelKitStorefrontIndexHealthLoopResult $result): bool
    {
        $health = $result->health;
        $body = implode("\n", [
            'Model kit storefront index image health failed after '.$result->attempts.' of '.$result->maxAttempts.' attempts.',
            'The cron stopped so it does not loop forever. Please investigate.',
            '',
            'products: '.$health->productCount,
            'with_image: '.$health->withImageCount,
            'missing_image: '.$health->missingImageCount,
            'fixable_missing (Admin has image, index does not): '.$health->fixableMissingCount,
            'bytes: '.$result->rebuild->bytes,
            'themes: '.implode(', ', $result->rebuild->themeIds),
            '',
            'Fixable handle sample:',
            ...($health->fixableHandlesSample === [] ? ['(none)'] : $health->fixableHandlesSample),
            '',
            'Missing handle sample:',
            ...($health->missingHandlesSample === [] ? ['(none)'] : $health->missingHandlesSample),
            '',
            'Retry: php artisan storefront:model-kit-index-rebuild',
            'System emails: /maintenance',
        ]);

        $sent = $this->adminNotify->notify(
            '[Operation V] MK index image health failed after '.$result->maxAttempts.' attempts',
            $body,
        );

        Log::error('storefront.mk_index.health_exhausted', [
            'sent' => $sent,
            'attempts' => $result->attempts,
            'fixable_missing' => $health->fixableMissingCount,
            'missing_image' => $health->missingImageCount,
            'sample' => $health->fixableHandlesSample,
        ]);

        return $sent;
    }
}
