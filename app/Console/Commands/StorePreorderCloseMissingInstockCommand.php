<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\PlamodInstockSyncLog;
use App\Services\StorePreorders\StorePreorderOnDemandExpireService;
use Illuminate\Console\Command;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'store-preorders:close-missing-instock')]
final class StorePreorderCloseMissingInstockCommand extends Command
{
    protected $signature = 'store-preorders:close-missing-instock';

    protected $description = 'Close on-demand store preorders missing from Plamod in-stock for two successful daily checks.';

    public function handle(StorePreorderOnDemandExpireService $expire): int
    {
        $busy = PlamodInstockSyncLog::query()
            ->whereIn('status', ['queued', 'running'])
            ->whereNull('finished_at')
            ->exists();
        if ($busy) {
            $this->warn('Skipped: Plamod in-stock sync is still running.');

            return self::SUCCESS;
        }

        $result = $expire->reconcileAfterFullInstockSync();
        $this->table(['metric', 'value'], [
            ['checked', (string) $result->checked],
            ['present', (string) $result->present],
            ['missing', (string) $result->missing],
            ['closed', (string) $result->closed],
            ['shopify_pushed', (string) $result->shopifyPushed],
            ['shopify_failed', (string) $result->shopifyFailed],
        ]);

        foreach ($result->errors as $error) {
            $sku = $error['sku'] !== '' ? $error['sku'] : '(unknown)';
            $this->warn($sku.': '.$error['message']);
        }

        if ($result->checked === 0) {
            $this->info('No open on-demand store preorders.');

            return self::SUCCESS;
        }

        $this->info('Reconciled on-demand store preorders against Plamod in-stock.');

        return $result->shopifyFailed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
