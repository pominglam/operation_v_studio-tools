<?php

declare(strict_types=1);

namespace App\Services\PurchaseOrders;

use App\DAL\Jobs\JobBatchItemRepository;
use App\DAL\Products\ProductRepository;
use App\DTOs\Shopify\ShopifyProductPushOptionsDTO;
use App\Exceptions\Shopify\ShopifyGraphQlException;
use App\Models\Product;
use App\Services\Shopify\Admin\GraphQl\ShopifyAdminGraphQlMutations;
use App\Services\Shopify\Admin\Write\ShopifyBulkMutationRunner;
use App\Services\Shopify\Admin\Write\ShopifyProductMediaService;
use App\Services\Shopify\Admin\Write\ShopifyProductUpsertFromErpService;
use App\Services\Shopify\Admin\Write\ShopifyPushImageSourceVerifier;
use App\Services\Shopify\ShopifyImageTunnelLeaseService;
use App\Services\Storefront\ModelKitStorefrontIndexPokeService;
use Illuminate\Support\Facades\Cache;

final class PurchaseOrderWorkflowPushInventoryBulkService
{
    public function __construct(
        private readonly PurchaseOrderWorkflowPushInventoryQueueService $queue,
        private readonly ProductRepository $products,
        private readonly JobBatchItemRepository $batchItems,
        private readonly ShopifyProductUpsertFromErpService $upsert,
        private readonly ShopifyBulkMutationRunner $bulk,
        private readonly ShopifyProductMediaService $media,
        private readonly ShopifyPushImageSourceVerifier $imageVerifier,
        private readonly PurchaseOrderWorkflowPushInventoryBulkFollowUp $followUp,
        private readonly ShopifyImageTunnelLeaseService $tunnelLease,
        private readonly ModelKitStorefrontIndexPokeService $indexPoke,
    ) {}

    public function push(string $contextId, string $batchId): void
    {
        $context = $this->context($contextId);
        if ($context === null) {
            return;
        }

        $options = ShopifyProductPushOptionsDTO::poWorkflowLatestArrivalsPush();
        $locationGid = is_string($context['location_gid'] ?? null) ? $context['location_gid'] : '';
        /** @var list<string> $uuids */
        $uuids = is_array($context['product_uuids'] ?? null) ? array_values($context['product_uuids']) : [];
        $loaded = $this->products->listForShopifyContentExportByUuids($uuids)->keyBy(fn (Product $product): string => (string) $product->uuid);
        $lease = $options->images ? $this->tunnelLease->acquire() : null;

        try {
            $prepared = $this->prepareLines($batchId, $uuids, $loaded, $lease?->tunnelUrl, $locationGid, $options);
            if ($prepared === []) {
                return;
            }
            $this->clearMedia($batchId, $prepared);
            $included = array_values(array_filter($prepared, static fn (array $line): bool => $line['include']));
            if ($included === []) {
                return;
            }
            $this->runProductSet($batchId, $included, $locationGid, $options);
        } finally {
            $lease?->release();
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private function context(string $contextId): ?array
    {
        $context = Cache::get(PurchaseOrderWorkflowPushInventoryQueueService::contextKey($contextId));

        return is_array($context) ? $context : null;
    }

    /**
     * @param  list<string>  $uuids
     * @param  \Illuminate\Support\Collection<string, Product>  $loaded
     * @return list<array{product: Product, action: string, product_set: array<string, mixed>, clear_media_gid: string|null, include: bool}>
     */
    private function prepareLines(
        string $batchId,
        array $uuids,
        $loaded,
        ?string $tunnelUrl,
        string $locationGid,
        ShopifyProductPushOptionsDTO $options,
    ): array {
        $this->queue->storeBulkProgress($batchId, 0, count($uuids), 'Preparing Shopify bulk push…');
        $usedHandles = [];
        $lines = [];
        $total = count($uuids);
        $done = 0;
        foreach ($uuids as $uuid) {
            $product = $loaded->get($uuid);
            $done++;
            if (! $product instanceof Product) {
                $this->batchItems->markFailed($batchId, $uuid, 'Product not found.');
                $this->queue->storeBulkProgress($batchId, $done, $total, 'Preparing Shopify bulk push… '.$done.' of '.$total);

                continue;
            }
            $lines[] = $this->prepareOne($batchId, $product, $tunnelUrl, $locationGid, $options, $usedHandles);
            $this->queue->storeBulkProgress($batchId, $done, $total, 'Preparing Shopify bulk push… '.$done.' of '.$total);
        }

        return $lines;
    }

    /**
     * @param  array<string, bool>  $usedHandles
     * @return array{product: Product, action: string, product_set: array<string, mixed>, clear_media_gid: string|null, include: bool}
     */
    private function prepareOne(
        string $batchId,
        Product $product,
        ?string $tunnelUrl,
        string $locationGid,
        ShopifyProductPushOptionsDTO $options,
        array &$usedHandles,
    ): array {
        $uuid = (string) $product->uuid;
        $this->batchItems->markRunning($batchId, $uuid);
        try {
            $input = $this->upsert->productSetInputForBulk($product, $tunnelUrl, $locationGid, $usedHandles, $options);
            $files = is_array($input['product_set']['files'] ?? null) ? $input['product_set']['files'] : [];
            if ($options->images && $files !== []) {
                $this->imageVerifier->assertReachable($files);
            }

            return [
                'product' => $product,
                'action' => $input['action'],
                'product_set' => $input['product_set'],
                'clear_media_gid' => $input['clear_media_gid'],
                'include' => true,
            ];
        } catch (\Throwable $e) {
            $this->batchItems->markFailed($batchId, $uuid, $e->getMessage());

            return [
                'product' => $product,
                'action' => 'updated',
                'product_set' => [],
                'clear_media_gid' => null,
                'include' => false,
            ];
        }
    }

    /**
     * @param  list<array{product: Product, action: string, product_set: array<string, mixed>, clear_media_gid: string|null, include: bool}>  $lines
     */
    private function clearMedia(string $batchId, array &$lines): void
    {
        foreach ($lines as $index => $line) {
            if (! $line['include'] || ! is_string($line['clear_media_gid']) || $line['clear_media_gid'] === '') {
                continue;
            }
            try {
                $this->media->clearExistingMedia($line['clear_media_gid']);
            } catch (\Throwable $e) {
                $this->batchItems->markFailed($batchId, (string) $line['product']->uuid, $e->getMessage());
                $lines[$index]['include'] = false;
            }
        }
    }

    /**
     * @param  list<array{product: Product, action: string, product_set: array<string, mixed>, clear_media_gid: string|null, include: bool}>  $lines
     */
    private function runProductSet(
        string $batchId,
        array $lines,
        string $locationGid,
        ShopifyProductPushOptionsDTO $options,
    ): void {
        $jsonl = $this->productSetJsonl($lines);
        $total = count($lines);
        try {
            $result = $this->bulk->run(
                ShopifyAdminGraphQlMutations::PRODUCT_SET,
                $jsonl,
                $total,
                function (int $processed) use ($batchId, $total): void {
                    $this->queue->storeBulkProgress($batchId, $processed, $total, 'Pushing to Shopify… '.$processed.' of '.$total);
                },
            );
        } catch (ShopifyGraphQlException $e) {
            $this->failIncluded($batchId, $lines, $e->getMessage());

            return;
        }

        $succeeded = $this->applyProductSetResults($batchId, $lines, $result);
        if ($result['error'] !== null) {
            $done = array_map(static fn (array $row): string => (string) $row['product']->uuid, $succeeded);
            $this->failStillRunning($batchId, $lines, $result['error'], $done);
        }
        $this->followUp->finish($batchId, $succeeded, $locationGid, $options);
        if ($succeeded !== []) {
            $this->indexPoke->poke();
        }
    }

    /**
     * @param  list<array{product: Product, action: string, product_set: array<string, mixed>}>  $lines
     */
    private function productSetJsonl(array $lines): string
    {
        $rows = [];
        foreach ($lines as $line) {
            $encoded = json_encode([
                'productSet' => $line['product_set'],
                'synchronous' => true,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $rows[] = is_string($encoded) ? $encoded : '{}';
        }

        return implode("\n", $rows)."\n";
    }

    /**
     * @param  list<array{product: Product, action: string, product_set: array<string, mixed>}>  $lines
     * @param  array{lines: list<array<string, mixed>>, error: string|null}  $result
     * @return list<array{product: Product, gid: string}>
     */
    private function applyProductSetResults(string $batchId, array $lines, array $result): array
    {
        $succeeded = [];
        $fallback = 0;
        foreach ($result['lines'] as $row) {
            $index = $row['__lineNumber'] ?? $fallback;
            $fallback++;
            if (! is_int($index) && ! (is_string($index) && ctype_digit($index))) {
                continue;
            }
            $line = $lines[(int) $index] ?? null;
            if ($line === null) {
                continue;
            }
            $applied = $this->applyProductSetRow($batchId, $line, $row);
            if ($applied !== null) {
                $succeeded[] = $applied;
            }
        }

        return $succeeded;
    }

    /**
     * @param  array{product: Product, action: string}  $line
     * @param  array<string, mixed>  $row
     * @return array{product: Product, gid: string}|null
     */
    private function applyProductSetRow(string $batchId, array $line, array $row): ?array
    {
        $product = $line['product'];
        $uuid = (string) $product->uuid;
        $error = $this->rowError($row, 'productSet');
        if ($error !== null) {
            $this->batchItems->markFailed($batchId, $uuid, $error);

            return null;
        }

        $payload = is_array($row['data']['productSet']['product'] ?? null) ? $row['data']['productSet']['product'] : [];
        $gid = is_string($payload['id'] ?? null) ? $payload['id'] : '';
        $handle = is_string($payload['handle'] ?? null) ? $payload['handle'] : '';
        if ($gid === '') {
            $this->batchItems->markFailed($batchId, $uuid, 'Shopify productSet succeeded without a product id.');

            return null;
        }
        if ($line['action'] === 'created' && $handle !== '') {
            $product->handle = $handle;
            $this->products->save($product);
        }
        $this->batchItems->appendDebugLog($batchId, $uuid, '[bulk] productSet '.$line['action'].' gid='.$gid);

        return ['product' => $product, 'gid' => $gid];
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function rowError(array $row, string $mutation): ?string
    {
        $messages = [];
        $errors = is_array($row['errors'] ?? null) ? $row['errors'] : [];
        foreach ($errors as $error) {
            $message = is_array($error) && is_string($error['message'] ?? null) ? trim($error['message']) : '';
            if ($message !== '') {
                $messages[] = $message;
            }
        }
        $userErrors = is_array($row['data'][$mutation]['userErrors'] ?? null) ? $row['data'][$mutation]['userErrors'] : [];
        foreach ($userErrors as $error) {
            $message = is_array($error) && is_string($error['message'] ?? null) ? trim($error['message']) : '';
            if ($message !== '') {
                $messages[] = $message;
            }
        }

        return $messages !== [] ? implode('; ', $messages) : null;
    }

    /**
     * @param  list<array{product: Product}>  $lines
     */
    private function failIncluded(string $batchId, array $lines, string $message): void
    {
        foreach ($lines as $line) {
            $this->batchItems->markFailed($batchId, (string) $line['product']->uuid, $message);
        }
    }

    /**
     * @param  list<array{product: Product}>  $lines
     * @param  list<string>  $exceptUuids
     */
    private function failStillRunning(string $batchId, array $lines, string $message, array $exceptUuids): void
    {
        $pending = $this->batchItems->listProductUuidsByStatus($batchId, ['running', 'queued']);
        foreach ($lines as $line) {
            $uuid = (string) $line['product']->uuid;
            if (in_array($uuid, $exceptUuids, true) || ! in_array($uuid, $pending, true)) {
                continue;
            }
            $this->batchItems->markFailed($batchId, $uuid, $message);
        }
    }
}
