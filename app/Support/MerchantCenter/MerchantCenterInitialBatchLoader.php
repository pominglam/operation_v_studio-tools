<?php

declare(strict_types=1);

namespace App\Support\MerchantCenter;

use InvalidArgumentException;
use RuntimeException;

final class MerchantCenterInitialBatchLoader
{
    /**
     * @return list<array{
     *   sku: string,
     *   handle: string,
     *   title: string,
     *   resolved_public_brand: string,
     *   current_shopify_vendor: string,
     *   proposed_shopify_vendor: string,
     *   gtin: string,
     *   price: string,
     *   in_stock: string,
     *   description_safe: string,
     *   preorder: string,
     * }>
     */
    public function loadValidated(string $csvPath): array
    {
        if (! is_readable($csvPath)) {
            throw new RuntimeException("Initial batch CSV not readable: {$csvPath}");
        }

        $fh = fopen($csvPath, 'rb');
        if ($fh === false) {
            throw new RuntimeException("Initial batch CSV not openable: {$csvPath}");
        }

        /** @var list<string>|false $headers */
        $headers = fgetcsv($fh);
        if ($headers === false) {
            fclose($fh);
            throw new RuntimeException('Initial batch CSV is empty.');
        }

        $rows = [];
        while (($data = fgetcsv($fh)) !== false) {
            if ($data === [null] || $data === []) {
                continue;
            }
            /** @var array<string, string> $assoc */
            $assoc = array_combine($headers, $data);
            $rows[] = $this->mapRow($assoc);
        }
        fclose($fh);

        $this->assertBatchIntegrity($rows);

        return $rows;
    }

    /**
     * @param  array<string, string>  $row
     * @return array{
     *   sku: string,
     *   handle: string,
     *   title: string,
     *   resolved_public_brand: string,
     *   current_shopify_vendor: string,
     *   proposed_shopify_vendor: string,
     *   gtin: string,
     *   price: string,
     *   in_stock: string,
     *   description_safe: string,
     *   preorder: string,
     * }
     */
    private function mapRow(array $row): array
    {
        return [
            'sku' => trim((string) ($row['SKU'] ?? '')),
            'handle' => trim((string) ($row['Handle'] ?? '')),
            'title' => trim((string) ($row['Title'] ?? '')),
            'resolved_public_brand' => trim((string) ($row['Resolved Public Brand'] ?? '')),
            'current_shopify_vendor' => trim((string) ($row['Current Shopify Vendor'] ?? '')),
            'proposed_shopify_vendor' => trim((string) ($row['Proposed Shopify Vendor'] ?? '')),
            'gtin' => trim((string) ($row['GTIN'] ?? '')),
            'price' => trim((string) ($row['Price'] ?? '')),
            'in_stock' => trim(strtolower((string) ($row['In Stock'] ?? ''))),
            'description_safe' => trim(strtolower((string) ($row['Description Safe'] ?? ''))),
            'preorder' => trim(strtolower((string) ($row['Preorder'] ?? ''))),
        ];
    }

    /**
     * @param  list<array<string, string>>  $rows
     */
    private function assertBatchIntegrity(array $rows): void
    {
        if (count($rows) !== 100) {
            throw new InvalidArgumentException('Initial batch row count must be exactly 100; got '.count($rows));
        }

        /** @var MerchantCenterLaunchEligibility $eligibility */
        $eligibility = app(MerchantCenterLaunchEligibility::class);

        foreach ($rows as $index => $row) {
            $path = "row {$index} SKU {$row['sku']}";
            if ($row['sku'] === '' || $row['handle'] === '') {
                throw new InvalidArgumentException("Missing SKU/handle at {$path}");
            }
            if ($row['preorder'] !== 'no') {
                throw new InvalidArgumentException("Deposit preorder must be no at {$path}");
            }
            if ($row['description_safe'] !== 'yes') {
                throw new InvalidArgumentException("Description must be safe at {$path}");
            }
            if ($row['in_stock'] !== 'yes') {
                throw new InvalidArgumentException("In stock must be yes at {$path}");
            }
            if ($row['resolved_public_brand'] === ''
                || ! in_array($row['resolved_public_brand'], MerchantCenterLaunchEligibility::HIGH_CONFIDENCE_PUBLIC_BRANDS, true)
            ) {
                throw new InvalidArgumentException("Brand not high-confidence at {$path}");
            }
            if ($row['proposed_shopify_vendor'] !== $row['resolved_public_brand']) {
                throw new InvalidArgumentException("Proposed vendor must match resolved brand at {$path}");
            }
            if (! $eligibility->isValidGtin($row['gtin'])) {
                throw new InvalidArgumentException("Invalid GTIN at {$path}");
            }
        }
    }
}
