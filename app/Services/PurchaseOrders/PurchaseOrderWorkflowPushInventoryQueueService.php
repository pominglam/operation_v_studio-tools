<?php

declare(strict_types=1);

namespace App\Services\PurchaseOrders;

use App\DAL\Jobs\JobBatchItemRepository;
use App\DAL\Products\ProductRepository;
use App\Exceptions\Shopify\ShopifyAdminConfigurationException;
use App\Jobs\PurchaseOrderWorkflowPushInventoryBulkJob;
use App\Jobs\PurchaseOrderWorkflowPushInventoryFinalizeJob;
use App\Jobs\PushSelectedProductToShopifyJob;
use App\Services\PurchaseOrders\Exceptions\PurchaseOrderWorkflowPushInventoryException;
use App\Services\Shopify\Admin\Write\ShopifyWriteScopeGuard;
use Illuminate\Bus\Batch;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

final class PurchaseOrderWorkflowPushInventoryQueueService
{
    public const string BATCH_NAME = 'po_workflow_push_inventory';

    private const string CACHE_PREFIX = 'po_workflow_push_inventory:';

    private const string CONTEXT_PREFIX = 'po_workflow_push_inventory:context:';

    public function __construct(
        private readonly PurchaseOrderWorkflowPushInventoryService $pushInventory,
        private readonly PurchaseOrderProductScopeService $poScope,
        private readonly ProductRepository $products,
        private readonly JobBatchItemRepository $batchItems,
        private readonly ShopifyWriteScopeGuard $scopeGuard,
    ) {}

    /**
     * @return array{batch_id: string, queued: int}
     */
    public function queuePush(string $purchaseOrderUuid): array
    {
        $po = $this->poScope->findPoOrFail($purchaseOrderUuid);
        if ($po->received_date === null) {
            throw new PurchaseOrderWorkflowPushInventoryException(
                'Set a received date on this purchase order before pushing to Shopify. Unreceived POs are ignored for Latest Arrivals storefront ordering.',
            );
        }
        if ($po->fully_on_shelves_date === null) {
            throw new PurchaseOrderWorkflowPushInventoryException(
                'Set an On shelves date on this purchase order before pushing to Shopify. Latest Arrivals should run after kits are on the shelf.',
            );
        }

        $preview = $this->pushInventory->preview($purchaseOrderUuid);
        $uuids = $preview['product_uuids'];
        if ($uuids === []) {
            throw new PurchaseOrderWorkflowPushInventoryException('No eligible products to push.');
        }

        return $this->dispatchPushBatch($purchaseOrderUuid, $uuids, [
            'location_gid' => $preview['location_gid'],
            'location_name' => $preview['location_name'],
            'images_enabled' => (bool) ($preview['images_enabled'] ?? false),
            'skipped' => count($preview['products']) - count($uuids),
        ]);
    }

    /**
     * Queue a new batch containing only the failed products from a finished push batch.
     *
     * @return array{resumed: bool, new_batch_id: string|null, queued: int, reason: string|null}
     */
    /**
     * @param  list<string>  $onlyProductUuids  When non-empty, retry only these UUIDs among failed items.
     */
    public function retryFailed(string $batchId, array $onlyProductUuids = []): array
    {
        $batch = Bus::findBatch($batchId);
        if ($batch === null) {
            throw new PurchaseOrderWorkflowPushInventoryException('Push batch not found.');
        }
        if ($batch->cancelled()) {
            return $this->retryResult(false, null, 0, 'batch_cancelled');
        }
        $this->batchItems->backfillFromQueueTables($batchId);
        if ($this->batchItems->listProductUuidsByStatus($batchId, ['running', 'queued']) !== []) {
            throw new PurchaseOrderWorkflowPushInventoryException('batch_still_running');
        }

        $failed = $this->batchItems->listProductUuidsByStatus($batchId, ['failed']);
        if ($onlyProductUuids !== []) {
            $allowed = array_fill_keys(array_values(array_unique(array_map('strval', $onlyProductUuids))), true);
            $failed = array_values(array_filter($failed, static fn (string $uuid): bool => isset($allowed[$uuid])));
        }
        if ($failed === []) {
            return $this->retryResult(false, null, 0, 'nothing_to_resume');
        }

        $cached = Cache::get($this->cacheKey($batchId));
        $purchaseOrderUuid = is_array($cached) && is_string($cached['purchase_order_uuid'] ?? null)
            ? $cached['purchase_order_uuid']
            : '';
        if ($purchaseOrderUuid === '') {
            throw new PurchaseOrderWorkflowPushInventoryException('push_batch_metadata_missing');
        }

        /** @var array<string, mixed> $previewMeta */
        $previewMeta = is_array($cached['preview_meta'] ?? null) ? $cached['preview_meta'] : [];
        $queued = $this->dispatchPushBatch($purchaseOrderUuid, $failed, $previewMeta);

        return $this->retryResult(true, $queued['batch_id'], $queued['queued'], null);
    }

    /**
     * @return array<string, mixed>
     */
    public function pushStatus(string $purchaseOrderUuid, string $batchId): array
    {
        $cached = Cache::get($this->cacheKey($batchId));
        if (! is_array($cached) || ($cached['purchase_order_uuid'] ?? '') !== $purchaseOrderUuid) {
            throw new PurchaseOrderWorkflowPushInventoryException('Push batch not found for this purchase order.');
        }

        $batch = Bus::findBatch($batchId);
        if ($batch === null) {
            throw new PurchaseOrderWorkflowPushInventoryException('Push batch not found.');
        }

        $usesBulkProgress = array_key_exists('bulk_progress_percent', $cached);
        $total = $usesBulkProgress ? (int) ($cached['bulk_total'] ?? 0) : (int) $batch->totalJobs;
        $processed = $usesBulkProgress
            ? (int) ($cached['bulk_processed'] ?? 0)
            : max(0, (int) $batch->totalJobs - (int) $batch->pendingJobs);
        $pending = max(0, $total - $processed);
        $failed = (int) $batch->failedJobs;
        $percent = $usesBulkProgress
            ? (int) $cached['bulk_progress_percent']
            : ($total > 0 ? (int) round(($processed / $total) * 100) : 100);

        $batchPayload = [
            'id' => $batch->id,
            'name' => $batch->name,
            'total_jobs' => $total,
            'pending_jobs' => $pending,
            'processed_jobs' => $processed,
            'failed_jobs' => $failed,
            'progress_percent' => $percent,
            'cancelled' => (bool) $batch->cancelled(),
            'finished_at' => $batch->finishedAt?->toISOString(),
        ];

        $finalizeStatus = is_string($cached['finalize_status'] ?? null) ? $cached['finalize_status'] : 'pending';
        if ($finalizeStatus === 'complete' && is_array($cached['result'] ?? null)) {
            /** @var array<string, mixed> $result */
            $result = $cached['result'];

            return [
                'phase' => 'complete',
                'batch' => $batchPayload,
                ...$result,
            ];
        }

        if ($finalizeStatus === 'failed') {
            return [
                'phase' => 'failed',
                'batch' => $batchPayload,
                'message' => is_string($cached['error'] ?? null) ? $cached['error'] : 'Push finalize failed.',
            ];
        }

        if ($batch->finished()) {
            return [
                'phase' => 'finalizing',
                'batch' => $batchPayload,
            ];
        }

        return [
            'phase' => 'pushing',
            'batch' => $batchPayload,
            'message' => is_string($cached['bulk_message'] ?? null) ? $cached['bulk_message'] : null,
        ];
    }

    /**
     * @param  array<int, string>  $uuids
     * @param  array<string, mixed>  $previewMeta
     * @return array{batch_id: string, queued: int}
     */
    private function dispatchPushBatch(string $purchaseOrderUuid, array $uuids, array $previewMeta): array
    {
        try {
            $this->scopeGuard->assertWriteProductsScope();
        } catch (ShopifyAdminConfigurationException $e) {
            throw new PurchaseOrderWorkflowPushInventoryException($e->getMessage());
        }

        [$productUuids, $itemProducts] = $this->queuedItems($uuids);
        if ($productUuids === []) {
            throw new PurchaseOrderWorkflowPushInventoryException('No eligible products to push.');
        }

        $contextId = (string) Str::uuid();
        Cache::put(self::contextKey($contextId), [
            'purchase_order_uuid' => $purchaseOrderUuid,
            'product_uuids' => $productUuids,
            'location_gid' => $previewMeta['location_gid'] ?? '',
            'preview_meta' => $previewMeta,
        ], now()->addHours(24));

        $batch = Bus::batch([new PurchaseOrderWorkflowPushInventoryBulkJob($contextId)])
            ->name(self::BATCH_NAME)
            // Database queue driver uses the batch queue for jobs.queue; job onQueue() alone is ignored.
            ->onQueue(PushSelectedProductToShopifyJob::QUEUE)
            ->allowFailures()
            ->finally(function (Batch $batch) use ($purchaseOrderUuid): void {
                PurchaseOrderWorkflowPushInventoryFinalizeJob::dispatch($purchaseOrderUuid, $batch->id)
                    ->onQueue(PushSelectedProductToShopifyJob::QUEUE);
            })
            ->dispatch();

        $this->batchItems->insertQueued($batch->id, $itemProducts);
        Cache::put($this->cacheKey($batch->id), [
            'purchase_order_uuid' => $purchaseOrderUuid,
            'finalize_status' => 'pending',
            'preview_meta' => $previewMeta,
            'bulk_total' => count($productUuids),
            'bulk_processed' => 0,
            'bulk_progress_percent' => 0,
            'bulk_message' => 'Preparing Shopify bulk push…',
        ], now()->addHours(24));

        return [
            'batch_id' => $batch->id,
            'queued' => count($itemProducts),
        ];
    }

    /**
     * @param  array<int, string>  $uuids
     * @return array{0: list<string>, 1: list<array{product_uuid: string, sku: string|null, vendor: string|null, debug_log: string}>}
     */
    private function queuedItems(array $uuids): array
    {
        $optionsLine = '[job] push_options=info,images,price,publish_status,sales_channels bulk=productSet';
        $itemProducts = [];
        $productUuids = [];
        $existing = $this->products->findByUuids($uuids)->keyBy('uuid');
        foreach ($uuids as $uuid) {
            $product = $existing->get($uuid);
            if ($product === null) {
                continue;
            }
            $productUuids[] = (string) $uuid;
            $itemProducts[] = [
                'product_uuid' => (string) $uuid,
                'sku' => is_string($product->sku ?? null) ? (string) $product->sku : null,
                'vendor' => is_string($product->vendor ?? null) ? (string) $product->vendor : null,
                'debug_log' => $optionsLine,
            ];
        }

        return [$productUuids, $itemProducts];
    }

    /**
     * @return array{resumed: bool, new_batch_id: string|null, queued: int, reason: string|null}
     */
    private function retryResult(bool $resumed, ?string $batchId, int $queued, ?string $reason): array
    {
        return [
            'resumed' => $resumed,
            'new_batch_id' => $batchId,
            'queued' => $queued,
            'reason' => $reason,
        ];
    }

    public function cacheKey(string $batchId): string
    {
        return self::CACHE_PREFIX.$batchId;
    }

    public static function contextKey(string $contextId): string
    {
        return self::CONTEXT_PREFIX.$contextId;
    }

    public function storeBulkProgress(string $batchId, int $processed, int $total, string $message): void
    {
        $cached = Cache::get($this->cacheKey($batchId));
        if (! is_array($cached)) {
            return;
        }

        $percent = $total > 0 ? (int) floor(($processed / $total) * 100) : 0;
        $cached['bulk_total'] = $total;
        $cached['bulk_processed'] = $processed;
        $cached['bulk_progress_percent'] = min(99, $percent);
        $cached['bulk_message'] = $message;
        Cache::put($this->cacheKey($batchId), $cached, now()->addHours(24));
    }

    /**
     * @param  array<string, mixed>  $result
     */
    public function storeFinalizeResult(string $batchId, array $result, string $finalizeStatus = 'complete'): void
    {
        $cached = Cache::get($this->cacheKey($batchId));
        if (! is_array($cached)) {
            return;
        }

        $cached['finalize_status'] = $finalizeStatus;
        if ($finalizeStatus === 'complete') {
            $cached['result'] = $result;
        } else {
            $cached['error'] = is_string($result['message'] ?? null) ? $result['message'] : 'Push finalize failed.';
        }

        Cache::put($this->cacheKey($batchId), $cached, now()->addHours(24));
    }
}
