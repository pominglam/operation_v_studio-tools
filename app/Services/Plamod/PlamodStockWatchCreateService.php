<?php

declare(strict_types=1);

namespace App\Services\Plamod;

use App\DAL\PlamodStockWatches\PlamodStockWatchRepository;
use App\Models\PlamodStockWatch;
use App\Services\Plamod\Exceptions\PlamodStockWatchException;
use App\Support\Plamod\PlamodRetailerProductUrl;

final class PlamodStockWatchCreateService
{
    public function __construct(
        private readonly PlamodStockWatchRepository $watches,
        private readonly PlamodStockWatchCatalogNameService $catalogNames,
    ) {}

    /**
     * @return array{
     *     created: array<int, PlamodStockWatch>,
     *     skipped_duplicates: array<int, string>,
     *     skipped_watch_off: array<int, string>,
     *     invalid_lines: array<int, string>
     * }
     */
    public function createFromText(string $blob): array
    {
        $lines = preg_split('/\R/u', $blob) ?: [];
        $parsed = PlamodRetailerProductUrl::parseMany($blob);

        $invalid = [];
        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '') {
                continue;
            }
            if (PlamodRetailerProductUrl::parse($trimmed) === null) {
                $invalid[] = $trimmed;
            }
        }

        if ($parsed === [] && $invalid !== []) {
            throw new PlamodStockWatchException('No valid Plamod retailer product URLs were found.');
        }

        $result = $this->createFromParsedRows($parsed);

        return [
            ...$result,
            'invalid_lines' => $invalid,
        ];
    }

    /**
     * @param  list<array{sku: string, pdp_url: string, product_name?: string|null}>  $parsed
     * @return array{
     *     created: array<int, PlamodStockWatch>,
     *     skipped_duplicates: array<int, string>,
     *     skipped_watch_off: array<int, string>
     * }
     */
    public function createFromParsedRows(array $parsed): array
    {
        $created = [];
        $duplicates = [];
        $skippedWatchOff = [];

        $erpNamesBySku = $this->catalogNames->descriptionsByPlamodSkus(
            array_values(array_unique(array_map(
                static fn (array $row): string => (string) ($row['sku'] ?? ''),
                $parsed,
            ))),
        );

        foreach ($parsed as $row) {
            $existing = $this->watches->findBySku($row['sku']);
            if ($existing !== null) {
                if ($existing->enabled) {
                    $duplicates[] = $row['sku'];
                } else {
                    $skippedWatchOff[] = $row['sku'];
                }

                continue;
            }

            $attributes = [
                'plamod_sku' => $row['sku'],
                'pdp_url' => $row['pdp_url'],
                'enabled' => true,
            ];
            $erpName = trim((string) ($erpNamesBySku[$row['sku']] ?? ''));
            $productName = $erpName !== ''
                ? $erpName
                : trim((string) ($row['product_name'] ?? ''));
            if ($productName !== '') {
                $attributes['product_name'] = $productName;
            }

            $created[] = $this->watches->create($attributes);
        }

        return [
            'created' => $created,
            'skipped_duplicates' => $duplicates,
            'skipped_watch_off' => $skippedWatchOff,
        ];
    }
}
