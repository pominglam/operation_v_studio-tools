<?php

declare(strict_types=1);

namespace App\Services\Plamod;

use App\DAL\PlamodStockWatches\PlamodStockWatchRepository;
use App\Models\PlamodStockWatch;
use App\Models\Product;
use Illuminate\Support\Collection;

final class PlamodStockWatchCatalogNameService
{
    public function __construct(
        private readonly PlamodStockWatchRepository $watches,
    ) {}

    /**
     * @param  Collection<int, PlamodStockWatch>  $watches
     */
    public function enrichCollectionForApi(Collection $watches): void
    {
        $this->reconcileStoredNamesFromErp($watches);

        if ($watches->isEmpty()) {
            return;
        }

        $bySku = $this->descriptionsByPlamodSkus(
            $watches->pluck('plamod_sku')->unique()->values()->all(),
        );

        foreach ($watches as $watch) {
            $watch->catalogProductName = $this->displayName(
                $watch,
                $bySku[$watch->plamod_sku] ?? null,
            );
        }
    }

    /**
     * @param  Collection<int, PlamodStockWatch>  $watches
     */
    public function reconcileStoredNamesFromErp(Collection $watches): void
    {
        if ($watches->isEmpty()) {
            return;
        }

        $bySku = $this->descriptionsByPlamodSkus(
            $watches->pluck('plamod_sku')->unique()->values()->all(),
        );

        foreach ($watches as $watch) {
            $erpName = trim((string) ($bySku[$watch->plamod_sku] ?? ''));
            if ($erpName === '') {
                continue;
            }

            $stored = trim((string) ($watch->product_name ?? ''));
            if ($stored === $erpName) {
                continue;
            }

            $watch->product_name = $erpName;
            $this->watches->update($watch, ['product_name' => $erpName]);
        }
    }

    /**
     * @param  list<string>  $plamodSkus
     * @return array<string, string>
     */
    public function descriptionsByPlamodSkus(array $plamodSkus): array
    {
        $skus = array_values(array_unique(array_filter(array_map(
            static fn (mixed $sku): string => trim((string) $sku),
            $plamodSkus,
        ))));

        if ($skus === []) {
            return [];
        }

        /** @var array<string, string> $rows */
        $rows = Product::query()
            ->whereIn('sku', $skus)
            ->pluck('description', 'sku')
            ->all();

        $out = [];
        foreach ($rows as $sku => $description) {
            $name = trim((string) $description);
            if ($name !== '') {
                $out[(string) $sku] = $name;
            }
        }

        return $out;
    }

    public function displayName(PlamodStockWatch $watch, ?string $erpDescription = null): string
    {
        if ($erpDescription === null) {
            $map = $this->descriptionsByPlamodSkus([$watch->plamod_sku]);

            $erpDescription = $map[$watch->plamod_sku] ?? '';
        }

        $erpName = trim((string) $erpDescription);
        if ($erpName !== '') {
            return $erpName;
        }

        return trim((string) ($watch->product_name ?? ''));
    }
}
