<?php

declare(strict_types=1);

namespace App\Support\Jobs;

use App\DTOs\Shopify\ShopifyProductPushOptionsDTO;

final class JobBatchPushOptionsResolver
{
    /**
     * Infer push options from a batch item debug log and/or batch name.
     */
    public function resolve(?string $debugLog, string $batchName): ShopifyProductPushOptionsDTO
    {
        return match ($batchName) {
            'po_workflow_export_shopify_content' => ShopifyProductPushOptionsDTO::contentExport(),
            default => $this->fromDebugLog($debugLog) ?? $this->defaultForBatchName($batchName),
        };
    }

    private function defaultForBatchName(string $batchName): ShopifyProductPushOptionsDTO
    {
        return match ($batchName) {
            'store_preorder_shopify_push' => new ShopifyProductPushOptionsDTO(
                info: true,
                images: false,
                quantities: true,
                price: true,
                publishStatus: true,
                salesChannels: true,
            ),
            default => ShopifyProductPushOptionsDTO::allEnabled(),
        };
    }

    private function fromDebugLog(?string $debugLog): ?ShopifyProductPushOptionsDTO
    {
        $debugLog = is_string($debugLog) ? trim($debugLog) : '';
        if ($debugLog === '') {
            return null;
        }

        if (preg_match('/\[job\]\s+store_preorder_push=([^\s\n]+)/', $debugLog, $m)) {
            return $this->dtoFromCsvKeys((string) ($m[1] ?? ''));
        }

        if (preg_match('/\[job\]\s+push_options=([^\s\n]+)/', $debugLog, $m)) {
            return $this->dtoFromCsvKeys((string) ($m[1] ?? ''));
        }

        return null;
    }

    private function dtoFromCsvKeys(string $csv): ?ShopifyProductPushOptionsDTO
    {
        $csv = trim($csv);
        if ($csv === '' || $csv === 'none') {
            return null;
        }

        $tokens = array_values(array_unique(array_filter(
            array_map('trim', explode(',', $csv)),
            static fn (string $v): bool => $v !== '',
        )));

        $payload = [
            'info' => false,
            'images' => false,
            'quantities' => false,
            'price' => false,
            'publish_status' => false,
            'sales_channels' => false,
        ];

        foreach ($tokens as $token) {
            if ($token === 'publish_status' || $token === 'sales_channels' || $token === 'quantities' || $token === 'images' || $token === 'price' || $token === 'info') {
                $payload[$token] = true;
            }
        }

        $dto = ShopifyProductPushOptionsDTO::fromArray($payload);

        return $dto->hasAny() ? $dto : null;
    }
}
