<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\DAL\InventoryChecks\InventoryCheckRepository;
use App\Models\InventoryCheck;
use App\Models\InventoryCheckItem;
use App\Models\Product;
use App\Support\Inventory\InventoryReconcileTaxonomyScope;
use App\Support\Inventory\InventoryReconcileTaxonomyScopeResolver;
use App\Support\Products\AgentTestSkuGuard;
use App\Support\Products\StorePreorderCatalogExclusion;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class InventoryCheckReconcileService
{
    public function __construct(
        private readonly InventoryCheckRepository $inventoryChecks,
        private readonly InventoryReconcileTaxonomyScopeResolver $taxonomyScopes,
    ) {}

    /**
     * @return array{
     *   scopes: list<string>,
     *   types: list<string>,
     *   scanned_product_count: int,
     *   candidates: list<array{
     *     id: string,
     *     sku: string,
     *     description: string,
     *     taxonomy_label: string|null,
     *     type: string|null,
     *     available_qty: int
     *   }>,
     *   candidate_count: int,
     *   candidate_units: int
     * }
     */
    public function preview(string $sessionUuid): array
    {
        $session = $this->inventoryChecks->findByUuidOrFail($sessionUuid);
        $this->assertSessionEditable($session);
        $session->load(['items', 'items.product']);

        $scopes = $this->scannedScopes($session);
        $scannedProductIds = $this->scannedProductIds($session);
        $scopeLabels = $this->scopeLabels($scopes);

        if ($scopes === []) {
            return [
                'scopes' => [],
                'types' => [],
                'scanned_product_count' => count($scannedProductIds),
                'candidates' => [],
                'candidate_count' => 0,
                'candidate_units' => 0,
            ];
        }

        $candidates = $this->candidateQuery($scopes, $scannedProductIds)
            ->orderBy('grade')
            ->orderBy('product_line')
            ->orderBy('sku')
            ->get()
            ->map(function (Product $product): array {
                $scope = $this->taxonomyScopes->resolve($product);
                $label = $scope?->label;

                return [
                    'id' => (string) $product->uuid,
                    'sku' => (string) $product->sku,
                    'description' => (string) $product->description,
                    'taxonomy_label' => $label,
                    // Legacy key retained empty for older SPA builds; UI uses taxonomy_label.
                    'type' => $label,
                    'available_qty' => (int) ($product->available_qty ?? 0),
                ];
            })
            ->values()
            ->all();

        $units = 0;
        foreach ($candidates as $row) {
            $units += (int) $row['available_qty'];
        }

        return [
            'scopes' => $scopeLabels,
            'types' => $scopeLabels,
            'scanned_product_count' => count($scannedProductIds),
            'candidates' => $candidates,
            'candidate_count' => count($candidates),
            'candidate_units' => $units,
        ];
    }

    /**
     * Zero selected products that are still eligible for this session's reconcile scope.
     *
     * @param  list<string>  $productUuids
     * @return array{zeroed: int, affected_skus: list<string>}
     */
    public function zeroSelected(string $sessionUuid, array $productUuids): array
    {
        $session = $this->inventoryChecks->findByUuidOrFail($sessionUuid);
        $this->assertSessionEditable($session);
        $session->load(['items', 'items.product']);

        $wanted = [];
        foreach ($productUuids as $uuid) {
            $uuid = trim((string) $uuid);
            if ($uuid !== '') {
                $wanted[$uuid] = $uuid;
            }
        }
        if ($wanted === []) {
            return ['zeroed' => 0, 'affected_skus' => []];
        }

        $scopes = $this->scannedScopes($session);
        $scannedProductIds = $this->scannedProductIds($session);
        if ($scopes === []) {
            return ['zeroed' => 0, 'affected_skus' => []];
        }

        return DB::transaction(function () use ($scopes, $scannedProductIds, $wanted): array {
            $products = $this->candidateQuery($scopes, $scannedProductIds)
                ->whereIn('uuid', array_values($wanted))
                ->lockForUpdate()
                ->get();

            $affected = [];
            $zeroed = 0;
            foreach ($products as $product) {
                $product->available_qty = 0;
                $product->save();
                $zeroed++;
                $sku = trim((string) $product->sku);
                if ($sku !== '') {
                    $affected[$sku] = $sku;
                }
            }

            return [
                'zeroed' => $zeroed,
                'affected_skus' => array_values($affected),
            ];
        });
    }

    /**
     * @return list<string>
     */
    public function skusForProductUuids(array $productUuids): array
    {
        $wanted = array_values(array_filter(array_map(
            static fn ($uuid): string => trim((string) $uuid),
            $productUuids,
        ), static fn (string $uuid): bool => $uuid !== ''));
        if ($wanted === []) {
            return [];
        }

        return Product::query()
            ->whereIn('uuid', $wanted)
            ->pluck('sku')
            ->map(static fn ($sku): string => trim((string) $sku))
            ->filter(static fn (string $sku): bool => $sku !== '')
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @return list<InventoryReconcileTaxonomyScope>
     */
    private function scannedScopes(InventoryCheck $session): array
    {
        $byKey = [];
        foreach ($session->items as $item) {
            if (! $item instanceof InventoryCheckItem) {
                continue;
            }
            if ((string) $item->match_status !== 'matched' || $item->product === null) {
                continue;
            }
            if ((bool) $item->issue_flag === true) {
                continue;
            }
            $scope = $this->taxonomyScopes->resolve($item->product);
            if ($scope === null) {
                continue;
            }
            $byKey[$scope->key] = $scope;
        }

        $list = array_values($byKey);
        usort(
            $list,
            static fn (InventoryReconcileTaxonomyScope $a, InventoryReconcileTaxonomyScope $b): int => strcasecmp($a->label, $b->label),
        );

        return $list;
    }

    /**
     * @param  list<InventoryReconcileTaxonomyScope>  $scopes
     * @return list<string>
     */
    private function scopeLabels(array $scopes): array
    {
        return array_values(array_map(
            static fn (InventoryReconcileTaxonomyScope $scope): string => $scope->label,
            $scopes,
        ));
    }

    /**
     * @return list<int>
     */
    private function scannedProductIds(InventoryCheck $session): array
    {
        $ids = [];
        foreach ($session->items as $item) {
            if (! $item instanceof InventoryCheckItem || $item->product === null) {
                continue;
            }
            if ((string) $item->match_status !== 'matched') {
                continue;
            }
            $ids[(int) $item->product->id] = (int) $item->product->id;
        }

        return array_values($ids);
    }

    /**
     * @param  list<InventoryReconcileTaxonomyScope>  $scopes
     * @param  list<int>  $scannedProductIds
     * @return \Illuminate\Database\Eloquent\Builder<Product>
     */
    private function candidateQuery(array $scopes, array $scannedProductIds)
    {
        $query = Product::query()
            ->notArchived()
            ->where('available_qty', '>', 0);

        $this->taxonomyScopes->constrainQuery($query, $scopes);
        AgentTestSkuGuard::excludeFromProductQuery($query);
        StorePreorderCatalogExclusion::applyToProductQuery($query);

        if ($scannedProductIds !== []) {
            $query->whereNotIn('id', $scannedProductIds);
        }

        return $query;
    }

    private function assertSessionEditable(InventoryCheck $session): void
    {
        $state = strtolower(trim((string) ($session->workflow_state ?? 'draft')));
        if ($state === 'applied') {
            throw new ConflictHttpException('This inventory count session is already applied.');
        }
    }
}
