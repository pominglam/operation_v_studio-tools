<?php

declare(strict_types=1);

namespace App\DAL\Jobs;

interface JobBatchItemRepository
{
    /**
     * @param  array<int, array{
     *   product_uuid:string,
     *   sku:string|null,
     *   vendor:string|null
     * }>  $products
     */
    public function insertQueued(string $batchId, array $products): void;

    public function markRunning(string $batchId, string $productUuid, ?string $syncUuid = null): void;

    public function markSucceeded(string $batchId, string $productUuid): void;

    public function markFailed(string $batchId, string $productUuid, string $error): void;

    public function markSkipped(string $batchId, string $productUuid, string $reason): void;

    /**
     * Append a single debug line to the item’s `debug_log` (best-effort; may be truncated).
     */
    public function appendDebugLog(string $batchId, string $productUuid, string $line): void;

    /**
     * @return array{
     *   counts: array{queued:int,running:int,succeeded:int,failed:int,skipped:int},
     *   running: array<int, array<string, mixed>>,
     *   queued: array<int, array<string, mixed>>,
     *   done: array<int, array<string, mixed>>
     * }
     */
    public function getSummary(string $batchId, int $limitPerSection = 25): array;

    /**
     * Best-effort backfill of queued/running/failed items for an existing batch by scanning the database queue tables.
     * Safe to call repeatedly.
     */
    public function backfillFromQueueTables(string $batchId): void;

    /**
     * @param  array<int, string>  $statuses
     * @return array<int, string> product UUIDs
     */
    public function listProductUuidsByStatus(string $batchId, array $statuses): array;

    /**
     * Best-effort: get any debug log text for this batch (to infer sources).
     */
    public function getAnyDebugLog(string $batchId): ?string;

    /**
     * @return array<string, mixed>|null
     */
    public function findItem(string $batchId, string $productUuid): ?array;
}
