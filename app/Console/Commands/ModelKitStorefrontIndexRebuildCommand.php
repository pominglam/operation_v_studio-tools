<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Exceptions\Storefront\ModelKitStorefrontIndexWriteException;
use App\Services\Storefront\ModelKitStorefrontIndexHealthLoopService;
use Illuminate\Console\Command;

final class ModelKitStorefrontIndexRebuildCommand extends Command
{
    protected $signature = 'storefront:model-kit-index-rebuild';

    protected $description = 'Recreate the Shopify theme JSON cache used by model-kit collection filters (with image health loop)';

    public function __construct(
        private readonly ModelKitStorefrontIndexHealthLoopService $healthLoop,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        try {
            $result = $this->healthLoop->rebuildUntilHealthy();
        } catch (ModelKitStorefrontIndexWriteException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $rebuild = $result->rebuild;
        $health = $result->health;

        $this->info("Wrote {$rebuild->productCount} model kits ({$rebuild->bytes} bytes) in {$rebuild->writePasses} write pass(es)");
        $this->line('Health attempts: '.$result->attempts.'/'.$result->maxAttempts.($result->ok ? ' OK' : ' FAILED'));
        $this->line('Images: '.$health->withImageCount.' with / '.$health->missingImageCount.' missing / '.$health->fixableMissingCount.' fixable');
        $this->line('Generated at: '.$rebuild->generatedAt);
        foreach ($rebuild->themeIds as $themeId) {
            $this->line('  theme '.$themeId);
        }

        if (! $result->ok) {
            $this->error('Image health still failing after '.$result->maxAttempts.' attempts.'.($result->notified ? ' Admin email sent.' : ' Admin email not sent.'));

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
