<?php

declare(strict_types=1);

namespace App\Services\PurchaseOrders;

use App\DAL\Jobs\JobBatchItemRepository;
use App\DTOs\Shopify\ShopifyProductPushOptionsDTO;
use App\Exceptions\Shopify\ShopifyGraphQlException;
use App\Models\Product;
use App\Services\Products\ProductExportService;
use App\Services\Shopify\Admin\GraphQl\ShopifyAdminGraphQlMutations;
use App\Services\Shopify\Admin\Write\ShopifyBulkMutationRunner;
use App\Services\Shopify\Admin\Write\ShopifyProductMirrorRefreshService;
use App\Services\Shopify\Admin\Write\ShopifyPublishProductToAllChannelsService;
use Illuminate\Support\Facades\Log;

final class PurchaseOrderWorkflowPushInventoryBulkFollowUp
{
    public function __construct(
        private readonly PurchaseOrderWorkflowPushInventoryQueueService $queue,
        private readonly JobBatchItemRepository $batchItems,
        private readonly ShopifyBulkMutationRunner $bulk,
        private readonly ShopifyPublishProductToAllChannelsService $publish,
        private readonly ShopifyProductMirrorRefreshService $mirrorRefresh,
        private readonly ProductExportService $exports,
    ) {}

    /**
     * @param  list<array{product: Product, gid: string}>  $succeeded
     */
    public function finish(string $batchId, array $succeeded, string $locationGid, ShopifyProductPushOptionsDTO $options): void
    {
        $this->publishSucceeded($batchId, $succeeded, $options);
        $this->refreshMirrors($batchId, $succeeded, $locationGid);
    }

    /**
     * @param  list<array{product: Product, gid: string}>  $succeeded
     */
    private function publishSucceeded(string $batchId, array &$succeeded, ShopifyProductPushOptionsDTO $options): void
    {
        if (! $options->salesChannels && ! $options->publishStatus) {
            return;
        }
        $publicationIds = $this->publish->publicationIds();
        if ($publicationIds === []) {
            return;
        }

        $input = [];
        foreach ($publicationIds as $publicationId) {
            $input[] = ['publicationId' => $publicationId];
        }
        [$publishLines, $jsonl] = $this->publishJsonl($succeeded, $input);
        if ($publishLines === []) {
            return;
        }

        $this->queue->storeBulkProgress($batchId, count($succeeded), count($succeeded), 'Publishing to sales channels…');
        try {
            $result = $this->bulk->run(
                ShopifyAdminGraphQlMutations::PUBLISHABLE_PUBLISH,
                $jsonl,
                count($publishLines),
            );
        } catch (ShopifyGraphQlException $e) {
            foreach ($publishLines as $line) {
                $this->dropSucceeded($batchId, $line, $e->getMessage(), $succeeded);
            }

            return;
        }
        $this->applyPublishResults($batchId, $publishLines, $result, $succeeded);
    }

    /**
     * @param  list<array{product: Product, gid: string}>  $succeeded
     * @param  list<array{publicationId: string}>  $input
     * @return array{0: list<array{product: Product, gid: string}>, 1: string}
     */
    private function publishJsonl(array $succeeded, array $input): array
    {
        $publishLines = [];
        $jsonRows = [];
        foreach ($succeeded as $row) {
            if ($this->exports->shopifyStatusEnumForProduct($row['product']) !== 'ACTIVE') {
                continue;
            }
            $publishLines[] = $row;
            $encoded = json_encode(['id' => $row['gid'], 'input' => $input], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $jsonRows[] = is_string($encoded) ? $encoded : '{}';
        }

        return [$publishLines, implode("\n", $jsonRows)."\n"];
    }

    /**
     * @param  list<array{product: Product, gid: string}>  $publishLines
     * @param  array{lines: list<array<string, mixed>>, error: string|null}  $result
     * @param  list<array{product: Product, gid: string}>  $succeeded
     */
    private function applyPublishResults(string $batchId, array $publishLines, array $result, array &$succeeded): void
    {
        $reported = [];
        $fallback = 0;
        foreach ($result['lines'] as $row) {
            $index = $row['__lineNumber'] ?? $fallback;
            $fallback++;
            if (! is_int($index) && ! (is_string($index) && ctype_digit($index))) {
                continue;
            }
            $reported[] = (int) $index;
            $line = $publishLines[(int) $index] ?? null;
            $error = is_array($line) ? $this->rowError($row) : null;
            if ($line === null || $error === null) {
                continue;
            }
            $this->dropSucceeded($batchId, $line, $error, $succeeded);
        }
        if ($result['error'] === null) {
            return;
        }
        foreach ($publishLines as $index => $line) {
            if (in_array($index, $reported, true)) {
                continue;
            }
            $this->dropSucceeded($batchId, $line, $result['error'], $succeeded);
        }
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function rowError(array $row): ?string
    {
        $messages = [];
        foreach (is_array($row['errors'] ?? null) ? $row['errors'] : [] as $error) {
            $message = is_array($error) && is_string($error['message'] ?? null) ? trim($error['message']) : '';
            if ($message !== '') {
                $messages[] = $message;
            }
        }
        $userErrors = is_array($row['data']['publishablePublish']['userErrors'] ?? null)
            ? $row['data']['publishablePublish']['userErrors']
            : [];
        foreach ($userErrors as $error) {
            $message = is_array($error) && is_string($error['message'] ?? null) ? trim($error['message']) : '';
            if ($message !== '') {
                $messages[] = $message;
            }
        }

        return $messages !== [] ? implode('; ', $messages) : null;
    }

    /**
     * @param  array{product: Product, gid: string}  $line
     * @param  list<array{product: Product, gid: string}>  $succeeded
     */
    private function dropSucceeded(string $batchId, array $line, string $error, array &$succeeded): void
    {
        $uuid = (string) $line['product']->uuid;
        $this->batchItems->markFailed($batchId, $uuid, $error);
        $succeeded = array_values(array_filter(
            $succeeded,
            static fn (array $item): bool => (string) $item['product']->uuid !== $uuid,
        ));
    }

    /**
     * @param  list<array{product: Product, gid: string}>  $succeeded
     */
    private function refreshMirrors(string $batchId, array $succeeded, string $locationGid): void
    {
        $this->queue->storeBulkProgress($batchId, count($succeeded), max(1, count($succeeded)), 'Refreshing local catalog…');
        foreach ($succeeded as $row) {
            try {
                $this->mirrorRefresh->refreshByProductGid($row['gid'], $locationGid !== '' ? $locationGid : null);
                $this->batchItems->markSucceeded($batchId, (string) $row['product']->uuid);
            } catch (\Throwable $e) {
                Log::channel('shopify')->warning('shopify.write.bulk_push.mirror_failed', [
                    'sku' => (string) $row['product']->sku,
                    'message' => $e->getMessage(),
                ]);
                $this->batchItems->markFailed($batchId, (string) $row['product']->uuid, $e->getMessage());
            }
        }
    }
}
