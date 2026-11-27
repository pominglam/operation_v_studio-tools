<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Plamod\PlamodPurchaseOrderReconcileService;
use App\Services\Plamod\PlamodScraperHealthService;
use Illuminate\Console\Command;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'plamod:purchase-orders:reconcile')]
final class PlamodPurchaseOrdersReconcileCommand extends Command
{
    protected $signature = 'plamod:purchase-orders:reconcile
                            {--apply : Execute planned actions (default is dry-run only)}';

    protected $description = 'Compare Plamod retailer orders (in progress + completed) to ERP Plamod POs; dry-run by default.';

    public function handle(
        PlamodPurchaseOrderReconcileService $reconcile,
        PlamodScraperHealthService $health,
    ): int {
        $dryRun = ! (bool) $this->option('apply');
        if ($dryRun) {
            $this->info('Dry-run mode (pass --apply to execute).');
        }

        $healthPayload = $health->assertPurchaseOrderReconcileReady();
        if (($healthPayload['ok'] ?? false) !== true) {
            $this->error((string) ($healthPayload['error_message'] ?? 'Plamod scraper health check failed.'));

            return self::FAILURE;
        }

        $result = $reconcile->run($dryRun);
        if (($result['ok'] ?? false) !== true) {
            $this->error((string) ($result['error_message'] ?? 'Reconcile failed.'));

            return self::FAILURE;
        }

        $this->line('Plamod in progress: '.implode(', ', $result['plamod_in_progress'] ?? []));
        $this->line('Plamod completed (listed): '.implode(', ', $result['plamod_completed'] ?? []));

        $rows = $result['actions'] ?? [];
        if ($rows === []) {
            $this->info('No actions planned — ERP matches live Plamod for scanned orders.');

            return self::SUCCESS;
        }

        $this->table(
            ['Type', 'Supplier ID', 'PO UUID', 'Detail'],
            array_map(static function (array $row): array {
                $detail = $row['detail'] ?? [];
                $detailText = $detail === [] ? '' : json_encode($detail, JSON_UNESCAPED_SLASHES);
                if (isset($row['applied'])) {
                    $detailText = trim($detailText.' applied='.($row['applied'] ? 'yes' : 'no'));
                }
                if (isset($row['error'])) {
                    $detailText = trim($detailText.' error='.$row['error']);
                }

                return [
                    (string) ($row['type'] ?? ''),
                    (string) ($row['supplier_order_id'] ?? ''),
                    (string) ($row['purchase_order_uuid'] ?? ''),
                    $detailText,
                ];
            }, $rows),
        );

        $this->line('Duration ms: '.(string) ($result['duration_ms'] ?? ''));

        return self::SUCCESS;
    }
}
