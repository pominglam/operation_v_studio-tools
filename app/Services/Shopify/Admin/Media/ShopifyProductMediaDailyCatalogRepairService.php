<?php

declare(strict_types=1);

namespace App\Services\Shopify\Admin\Media;

use App\DTOs\Shopify\ShopifyMediaHealthProductIssueDTO;
use Illuminate\Support\Facades\Log;

final class ShopifyProductMediaDailyCatalogRepairService
{
    public function __construct(
        private readonly ShopifyProductMediaHealthScanService $scan,
        private readonly ShopifyProductMediaRepairQueueService $repairQueue,
    ) {}

    /**
     * @param  (callable(int, int): void)|null  $onProgress
     * @return array{
     *     scanned: int,
     *     skipped: int,
     *     candidates: int,
     *     capped: int,
     *     queued: int,
     *     batch_id: string,
     *     skipped_cooldown: int,
     *     issues: list<ShopifyMediaHealthProductIssueDTO>
     * }
     */
    public function run(bool $dryRun = false, ?callable $onProgress = null): array
    {
        $scanResult = $this->scan->scanFullCatalog($onProgress);
        $issues = $scanResult->repairCandidates();
        $allUuids = array_map(
            static fn (ShopifyMediaHealthProductIssueDTO $row): string => $row->productUuid,
            $issues,
        );
        $cappedUuids = $this->repairQueue->applyDailyCap($allUuids);

        $this->logScan($dryRun, $scanResult->scanned, $scanResult->skipped, $issues, $cappedUuids);

        if ($dryRun || $cappedUuids === []) {
            return $this->emptyQueueResult(
                $scanResult->scanned,
                $scanResult->skipped,
                count($allUuids),
                count($cappedUuids),
                $issues,
            );
        }

        $queued = $this->repairQueue->queueImagesOnlyRepair($cappedUuids, false);

        Log::channel('shopify')->info('shopify.media_health.daily_catalog_repair', [
            'scanned' => $scanResult->scanned,
            'candidates' => count($allUuids),
            'capped' => count($cappedUuids),
            'queued' => $queued['queued'],
            'batch_id' => $queued['batch_id'],
            'skipped_cooldown' => $queued['skipped_cooldown'],
            'rows' => $this->issueRows($issues, $cappedUuids),
        ]);

        return [
            'scanned' => $scanResult->scanned,
            'skipped' => $scanResult->skipped,
            'candidates' => count($allUuids),
            'capped' => count($cappedUuids),
            'queued' => $queued['queued'],
            'batch_id' => $queued['batch_id'],
            'skipped_cooldown' => $queued['skipped_cooldown'],
            'issues' => $issues,
        ];
    }

    /**
     * Maintenance / CLI catch-up: full catalog scan, queue all repair candidates (no daily cap, ignore cooldown).
     *
     * @param  (callable(int, int): void)|null  $onProgress
     * @return array{
     *     scanned: int,
     *     skipped: int,
     *     candidates: int,
     *     capped: int,
     *     queued: int,
     *     batch_id: string,
     *     skipped_cooldown: int,
     *     issues: list<ShopifyMediaHealthProductIssueDTO>
     * }
     */
    public function runManual(?callable $onProgress = null): array
    {
        $scanResult = $this->scan->scanFullCatalog($onProgress);
        $issues = $scanResult->repairCandidates();
        $allUuids = array_map(
            static fn (ShopifyMediaHealthProductIssueDTO $row): string => $row->productUuid,
            $issues,
        );

        $this->logScan(false, $scanResult->scanned, $scanResult->skipped, $issues, $allUuids);

        if ($allUuids === []) {
            return $this->emptyQueueResult(
                $scanResult->scanned,
                $scanResult->skipped,
                0,
                0,
                $issues,
            );
        }

        $queued = $this->repairQueue->queueImagesOnlyRepair($allUuids, true);

        Log::channel('shopify')->info('shopify.media_health.manual_catalog_repair', [
            'scanned' => $scanResult->scanned,
            'candidates' => count($allUuids),
            'queued' => $queued['queued'],
            'batch_id' => $queued['batch_id'],
            'skipped_cooldown' => $queued['skipped_cooldown'],
            'rows' => $this->issueRows($issues, $allUuids),
        ]);

        return [
            'scanned' => $scanResult->scanned,
            'skipped' => $scanResult->skipped,
            'candidates' => count($allUuids),
            'capped' => count($allUuids),
            'queued' => $queued['queued'],
            'batch_id' => $queued['batch_id'],
            'skipped_cooldown' => $queued['skipped_cooldown'],
            'issues' => $issues,
        ];
    }

    /**
     * @param  list<ShopifyMediaHealthProductIssueDTO>  $issues
     * @param  list<string>  $cappedUuids
     */
    private function logScan(
        bool $dryRun,
        int $scanned,
        int $skipped,
        array $issues,
        array $cappedUuids,
    ): void {
        Log::channel('shopify')->info('shopify.media_health.daily_catalog_scan', [
            'dry_run' => $dryRun,
            'scanned' => $scanned,
            'skipped' => $skipped,
            'candidates' => count($issues),
            'capped' => count($cappedUuids),
            'rows' => $this->issueRows($issues, $cappedUuids),
        ]);
    }

    /**
     * @param  list<ShopifyMediaHealthProductIssueDTO>  $issues
     * @param  list<string>  $cappedUuids
     * @return list<array{sku: string, expected: int, ready: int, failed: int, processing: int, queued: bool}>
     */
    private function issueRows(array $issues, array $cappedUuids): array
    {
        $queuedSet = array_fill_keys($cappedUuids, true);

        return array_map(
            static fn (ShopifyMediaHealthProductIssueDTO $issue): array => [
                'sku' => $issue->sku,
                'expected' => $issue->expectedImages,
                'ready' => $issue->readyImages,
                'failed' => $issue->failedImages,
                'processing' => $issue->processingImages,
                'queued' => isset($queuedSet[$issue->productUuid]),
            ],
            $issues,
        );
    }

    /**
     * @param  list<ShopifyMediaHealthProductIssueDTO>  $issues
     * @return array{
     *     scanned: int,
     *     skipped: int,
     *     candidates: int,
     *     capped: int,
     *     queued: int,
     *     batch_id: string,
     *     skipped_cooldown: int,
     *     issues: list<ShopifyMediaHealthProductIssueDTO>
     * }
     */
    private function emptyQueueResult(
        int $scanned,
        int $skipped,
        int $candidates,
        int $capped,
        array $issues,
    ): array {
        return [
            'scanned' => $scanned,
            'skipped' => $skipped,
            'candidates' => $candidates,
            'capped' => $capped,
            'queued' => 0,
            'batch_id' => '',
            'skipped_cooldown' => 0,
            'issues' => $issues,
        ];
    }
}
