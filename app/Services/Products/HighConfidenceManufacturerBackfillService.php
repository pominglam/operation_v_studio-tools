<?php

declare(strict_types=1);

namespace App\Services\Products;

use App\Models\Product;
use App\Support\Shopify\ShopifyPublicManufacturerResolver;
use Illuminate\Support\Facades\DB;

final class HighConfidenceManufacturerBackfillService
{
    /**
     * @return list<array{sku: string, proposed_manufacturer: string, evidence: string}>
     */
    public function approvedRowsFromAuditFile(string $auditPath): array
    {
        if (! is_readable($auditPath)) {
            throw new \InvalidArgumentException("Audit file not readable: {$auditPath}");
        }

        /** @var array{unresolved?: list<array<string, mixed>>} $data */
        $data = json_decode(file_get_contents($auditPath), true, 512, JSON_THROW_ON_ERROR);
        $rows = [];
        foreach ($data['unresolved'] ?? [] as $row) {
            if (($row['confidence'] ?? '') !== 'high') {
                continue;
            }
            $sku = trim((string) ($row['sku'] ?? ''));
            $proposed = trim((string) ($row['proposed_manufacturer'] ?? ''));
            if ($sku === '' || $proposed === '') {
                continue;
            }
            $rows[] = [
                'sku' => $sku,
                'proposed_manufacturer' => $proposed,
                'evidence' => trim((string) ($row['evidence'] ?? '')),
            ];
        }

        usort($rows, static fn (array $a, array $b): int => strcmp($a['sku'], $b['sku']));

        return $rows;
    }

    /**
     * @param  list<array{sku: string, proposed_manufacturer: string, evidence: string}>  $approved
     * @return list<array{sku: string, before: string|null, after: string, proposed: string, evidence: string}>
     */
    public function apply(array $approved): array
    {
        if ($approved === []) {
            throw new \InvalidArgumentException('No approved manufacturer rows to apply.');
        }

        $results = [];

        DB::transaction(function () use ($approved, &$results): void {
            foreach ($approved as $row) {
                $product = Product::query()->where('sku', '=', $row['sku'])->lockForUpdate()->first();
                if (! $product instanceof Product) {
                    throw new \RuntimeException("ERP product not found for SKU {$row['sku']}");
                }

                $before = is_string($product->manufacturer) ? trim($product->manufacturer) : null;
                if ($before === '') {
                    $before = null;
                }

                $product->manufacturer = $row['proposed_manufacturer'];
                $product->save();

                $resolved = ShopifyPublicManufacturerResolver::forProduct($product);
                if ($resolved !== $row['proposed_manufacturer']) {
                    throw new \RuntimeException("Resolver mismatch after save for SKU {$row['sku']}");
                }

                $results[] = [
                    'sku' => $row['sku'],
                    'before' => $before,
                    'after' => $row['proposed_manufacturer'],
                    'proposed' => $row['proposed_manufacturer'],
                    'evidence' => $row['evidence'],
                ];
            }
        });

        return $results;
    }
}
