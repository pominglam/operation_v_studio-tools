<?php

declare(strict_types=1);

namespace App\Services\Jobs;

use App\DAL\Jobs\JobBatchItemRepository;
use App\Services\Products\ProductsBulkPushShopifyService;
use App\Services\Products\ProductsRecrawlSelectedService;
use App\Services\PurchaseOrders\Exceptions\PurchaseOrderWorkflowPushInventoryException;
use App\Services\PurchaseOrders\PurchaseOrderWorkflowPushInventoryQueueService;
use App\Support\Jobs\JobBatchPushOptionsResolver;
use Illuminate\Support\Facades\Bus;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class JobBatchRetryService
{
    /** @var list<string> */
    public const array SHOPIFY_PRODUCT_PUSH_BATCH_NAMES = [
        'push_selected_products_shopify',
        'po_workflow_export_shopify_content',
        'store_preorder_shopify_push',
    ];

    public function __construct(
        private readonly JobBatchItemRepository $items,
        private readonly ProductsBulkPushShopifyService $bulkPush,
        private readonly ProductsRecrawlSelectedService $recrawl,
        private readonly PurchaseOrderWorkflowPushInventoryQueueService $inventoryPush,
        private readonly JobBatchPushOptionsResolver $pushOptions,
    ) {}

    /**
     * @return array{resumed: bool, new_batch_id: string|null, queued: int, reason: string|null}
     */
    public function retryAllFailed(string $batchId): array
    {
        $this->prepareBatch($batchId);
        $failed = $this->items->listProductUuidsByStatus($batchId, ['failed']);
        if ($failed === []) {
            return $this->result(false, null, 0, 'nothing_to_retry');
        }

        return $this->retryFailedProducts($batchId, $failed);
    }

    /**
     * @return array{resumed: bool, new_batch_id: string|null, queued: int, reason: string|null}
     */
    public function retryFailedProduct(string $batchId, string $productUuid): array
    {
        $productUuid = trim($productUuid);
        if ($productUuid === '') {
            throw new BadRequestHttpException('missing_product_uuid');
        }

        $this->prepareBatch($batchId);

        $row = $this->items->findItem($batchId, $productUuid);
        if ($row === null) {
            throw new NotFoundHttpException('batch_item_not_found');
        }
        if (($row['status'] ?? '') !== 'failed') {
            return $this->result(false, null, 0, 'item_not_failed');
        }

        return $this->retryFailedProducts($batchId, [$productUuid]);
    }

    /**
     * @param  list<string>  $productUuids
     * @return array{resumed: bool, new_batch_id: string|null, queued: int, reason: string|null}
     */
    private function retryFailedProducts(string $batchId, array $productUuids): array
    {
        $batch = Bus::findBatch($batchId);
        if ($batch === null) {
            throw new NotFoundHttpException('batch_not_found');
        }

        $name = is_string($batch->name ?? null) ? (string) $batch->name : '';
        $failed = $this->items->listProductUuidsByStatus($batchId, ['failed']);
        $failedSet = array_fill_keys($failed, true);
        $toRetry = array_values(array_filter(
            $productUuids,
            static fn (string $uuid): bool => isset($failedSet[trim($uuid)]),
        ));
        if ($toRetry === []) {
            return $this->result(false, null, 0, 'item_not_failed');
        }

        if ($name === PurchaseOrderWorkflowPushInventoryQueueService::BATCH_NAME) {
            return $this->retryInventoryPush($batchId, $toRetry);
        }

        if ($name === 'recrawl_selected_products') {
            return $this->retryRecrawl($batchId, $toRetry);
        }

        if (in_array($name, self::SHOPIFY_PRODUCT_PUSH_BATCH_NAMES, true)) {
            return $this->retryShopifyProductPush($batchId, $name, $toRetry);
        }

        throw new BadRequestHttpException('unsupported_batch_type');
    }

    private function prepareBatch(string $batchId): void
    {
        $batchId = trim($batchId);
        if ($batchId === '') {
            throw new BadRequestHttpException('missing_batch_id');
        }

        $batch = Bus::findBatch($batchId);
        if ($batch === null) {
            throw new NotFoundHttpException('batch_not_found');
        }

        if ((bool) $batch->cancelledAt) {
            throw new BadRequestHttpException('batch_cancelled');
        }

        $this->items->backfillFromQueueTables($batchId);

        if ($this->items->listProductUuidsByStatus($batchId, ['running', 'queued']) !== []) {
            throw new ConflictHttpException('batch_still_running');
        }
    }

    /**
     * @param  list<string>  $productUuids
     * @return array{resumed: bool, new_batch_id: string|null, queued: int, reason: string|null}
     */
    private function retryShopifyProductPush(string $batchId, string $batchName, array $productUuids): array
    {
        $sampleUuid = $productUuids[0];
        $row = $this->items->findItem($batchId, $sampleUuid);
        $debug = is_array($row) && is_string($row['debug_log'] ?? null) ? (string) $row['debug_log'] : null;
        $options = $this->pushOptions->resolve($debug, $batchName);

        $res = $this->bulkPush->pushSelected($productUuids, $options);
        if ($res->queued === 0 || $res->batchId === '') {
            return $this->result(false, null, 0, 'nothing_queued');
        }

        return $this->result(true, $res->batchId, $res->queued, null);
    }

    /**
     * @param  list<string>  $productUuids
     * @return array{resumed: bool, new_batch_id: string|null, queued: int, reason: string|null}
     */
    private function retryRecrawl(string $batchId, array $productUuids): array
    {
        $sources = $this->inferRecrawlSources($batchId);
        if ($sources === []) {
            throw new BadRequestHttpException('cannot_infer_sources');
        }

        $res = $this->recrawl->recrawlSelected($productUuids, $sources);

        return $this->result(true, $res->batchId, $res->queued, null);
    }

    /**
     * @param  list<string>  $productUuids
     * @return array{resumed: bool, new_batch_id: string|null, queued: int, reason: string|null}
     */
    private function retryInventoryPush(string $batchId, array $productUuids): array
    {
        try {
            return $this->inventoryPush->retryFailed($batchId, $productUuids);
        } catch (PurchaseOrderWorkflowPushInventoryException $e) {
            if ($e->getMessage() === 'batch_still_running') {
                throw new ConflictHttpException('batch_still_running');
            }

            throw new BadRequestHttpException($e->getMessage());
        }
    }

    /**
     * @return list<string>
     */
    private function inferRecrawlSources(string $batchId): array
    {
        $debug = $this->items->getAnyDebugLog($batchId);
        if (! is_string($debug) || trim($debug) === '') {
            return [];
        }

        $firstLine = trim(explode("\n", $debug, 2)[0] ?? '');
        if (! preg_match('/^\[job\]\s+sources=([^\s]+)\s*$/', $firstLine, $m)) {
            if (preg_match('/^\[job\]\s+sources=([^\s]+)\s*$/m', $debug, $m2)) {
                $m = $m2;
            } else {
                return [];
            }
        }

        $raw = (string) ($m[1] ?? '');
        $parts = array_values(array_unique(array_filter(
            array_map('trim', explode(',', $raw)),
            static fn (string $v): bool => $v !== '',
        )));

        return $parts;
    }

    /**
     * @return array{resumed: bool, new_batch_id: string|null, queued: int, reason: string|null}
     */
    private function result(bool $resumed, ?string $batchId, int $queued, ?string $reason): array
    {
        return [
            'resumed' => $resumed,
            'new_batch_id' => $batchId,
            'queued' => $queued,
            'reason' => $reason,
        ];
    }
}
