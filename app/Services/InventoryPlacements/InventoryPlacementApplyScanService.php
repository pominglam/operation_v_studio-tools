<?php

declare(strict_types=1);

namespace App\Services\InventoryPlacements;

use App\DAL\InventoryPlacements\InventoryPlacementRepository;
use App\Models\InventoryCheckItem;
use App\Models\InventoryPlacement;
use App\Models\InventoryPlacementApplication;
use App\Models\InventoryPlacementLine;
use App\Models\Product;
use App\Services\InventoryPlacements\Exceptions\InventoryPlacementException;
use App\Services\Products\InventoryCheckQueryService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class InventoryPlacementApplyScanService
{
    public function __construct(
        private readonly InventoryPlacementRepository $placements,
        private readonly InventoryCheckQueryService $inventoryChecks,
        private readonly InventoryPlacementHoldService $holds,
        private readonly InventoryPlacementSyncShopifyService $shopifySync,
    ) {}

    /**
     * @return array{
     *   placement: InventoryPlacement,
     *   mode: string,
     *   lines_touched: int,
     *   units_changed: int,
     *   skipped: list<array{sku: string, reason: string}>,
     *   sync: array<string, mixed>|null
     * }
     */
    public function apply(
        string $placementUuid,
        string $inventoryCheckUuid,
        string $mode,
        bool $syncShopify,
        ?string $progressToken = null,
    ): array {
        if (! in_array($mode, [InventoryPlacementApplication::MODE_DROP_OFF, InventoryPlacementApplication::MODE_RETURN], true)) {
            throw new InventoryPlacementException('Mode must be drop_off or return.');
        }

        $placement = $this->placements->findByUuidOrFail($placementUuid);
        if (! $placement->isOpen()) {
            throw new InventoryPlacementException('Cannot apply a scan to a closed site drop-off.');
        }

        $check = $this->inventoryChecks->findByUuidOrFail($inventoryCheckUuid);
        $check->loadMissing('items');
        if ($this->placements->findApplicationByInventoryCheckId((int) $check->id) !== null) {
            throw new InventoryPlacementException('This inventory check was already applied to a site.');
        }

        $agg = $this->aggregateMatchedQuantities($check->items);
        $candidateSkus = [];
        foreach ($agg['by_product'] as $row) {
            $candidateSkus[] = (string) $row['sku'];
        }

        $pull = null;
        if ($syncShopify && $candidateSkus !== []) {
            // Pull with current hold BEFORE hold-event deltas so available = shopify + old hold.
            $pull = $this->shopifySync->pullSkus($candidateSkus, $progressToken);
        }

        $applyResult = DB::transaction(function () use ($placementUuid, $check, $mode, $agg): array {
            $placement = $this->placements->findByUuidOrFail($placementUuid);
            if (! $placement->isOpen()) {
                throw new InventoryPlacementException('Cannot apply a scan to a closed site drop-off.');
            }
            if ($this->placements->findApplicationByInventoryCheckId((int) $check->id) !== null) {
                throw new InventoryPlacementException('This inventory check was already applied to a site.');
            }

            $result = $mode === InventoryPlacementApplication::MODE_DROP_OFF
                ? $this->applyDropOff($placement, $agg)
                : $this->applyReturn($placement, $agg);

            if ($result['units_changed'] <= 0) {
                throw new InventoryPlacementException(
                    $mode === InventoryPlacementApplication::MODE_DROP_OFF
                        ? 'No matched positive quantities to place from this inventory check.'
                        : 'No open site lines matched this return scan.',
                );
            }

            $this->maybeClose($placement);

            $application = new InventoryPlacementApplication([
                'inventory_placement_id' => (int) $placement->id,
                'inventory_check_id' => (int) $check->id,
                'mode' => $mode,
                'synced_to_shopify' => false,
                'result_json' => [
                    'lines_touched' => $result['lines_touched'],
                    'units_changed' => $result['units_changed'],
                    'skipped' => $result['skipped'],
                    'affected_skus' => $result['affected_skus'],
                ],
            ]);
            $this->placements->createApplication($application);

            return [
                'placement_uuid' => (string) $placement->uuid,
                'mode' => $mode,
                'lines_touched' => $result['lines_touched'],
                'units_changed' => $result['units_changed'],
                'skipped' => $result['skipped'],
                'affected_skus' => $result['affected_skus'],
                'application_id' => (int) $application->id,
            ];
        });

        $sync = null;
        if ($syncShopify && $applyResult['affected_skus'] !== []) {
            $push = $this->shopifySync->pushSkus($applyResult['affected_skus'], $progressToken);
            $sync = [
                'skus' => $applyResult['affected_skus'],
                'refreshed' => is_array($pull) ? (int) ($pull['refreshed'] ?? 0) : 0,
                'pull' => is_array($pull) ? ($pull['pull'] ?? null) : null,
                'push' => $push,
            ];
            /** @var InventoryPlacementApplication|null $application */
            $application = InventoryPlacementApplication::query()
                ->whereKey($applyResult['application_id'])
                ->first();
            if ($application !== null) {
                $payload = is_array($application->result_json) ? $application->result_json : [];
                $payload['sync'] = $sync;
                $application->synced_to_shopify = true;
                $application->result_json = $payload;
                $application->save();
            }
        }

        return [
            'placement' => $this->placements->findByUuidOrFail($applyResult['placement_uuid']),
            'mode' => $applyResult['mode'],
            'lines_touched' => $applyResult['lines_touched'],
            'units_changed' => $applyResult['units_changed'],
            'skipped' => $applyResult['skipped'],
            'sync' => $sync,
        ];
    }

    /**
     * @param  Collection<int, InventoryCheckItem>  $items
     * @return array{by_product: array<int, array{product: Product, qty: int, sku: string, name: string|null}>, skipped: list<array{sku: string, reason: string}>}
     */
    private function aggregateMatchedQuantities(Collection $items): array
    {
        $byProduct = [];
        $skipped = [];

        foreach ($items as $item) {
            $sku = trim((string) $item->sku);
            $qty = (int) ($item->quantity_in_store ?? 0);
            if ($qty <= 0) {
                $skipped[] = ['sku' => $sku, 'reason' => 'Quantity in store is not positive.'];

                continue;
            }
            if ($item->match_status !== 'matched' || $item->product_id === null) {
                $skipped[] = ['sku' => $sku, 'reason' => 'Row is not matched to a product.'];

                continue;
            }

            $productId = (int) $item->product_id;
            if (! isset($byProduct[$productId])) {
                /** @var Product $product */
                $product = Product::query()->whereKey($productId)->firstOrFail();
                $byProduct[$productId] = [
                    'product' => $product,
                    'qty' => 0,
                    'sku' => (string) $product->sku,
                    'name' => $item->product_name ?? $product->description,
                ];
            }
            $byProduct[$productId]['qty'] += $qty;
        }

        return ['by_product' => $byProduct, 'skipped' => $skipped];
    }

    /**
     * @param  array{by_product: array<int, array{product: Product, qty: int, sku: string, name: string|null}>, skipped: list<array{sku: string, reason: string}>}  $agg
     * @return array{lines_touched: int, units_changed: int, skipped: list<array{sku: string, reason: string}>, affected_skus: list<string>}
     */
    private function applyDropOff(InventoryPlacement $placement, array $agg): array
    {
        $linesTouched = 0;
        $unitsChanged = 0;
        $affected = [];

        foreach ($agg['by_product'] as $productId => $row) {
            $qty = (int) $row['qty'];
            $this->holds->increase($productId, $qty);

            $line = $this->placements->findLineForProduct((int) $placement->id, $productId);
            if ($line === null) {
                $line = new InventoryPlacementLine([
                    'inventory_placement_id' => (int) $placement->id,
                    'product_id' => $productId,
                    'sku' => $row['sku'],
                    'product_name' => $row['name'],
                    'quantity' => $qty,
                ]);
            } else {
                $line->quantity = (int) $line->quantity + $qty;
                if ($row['name'] !== null && trim((string) $row['name']) !== '') {
                    $line->product_name = $row['name'];
                }
            }
            $this->placements->saveLine($line);
            $linesTouched++;
            $unitsChanged += $qty;
            $affected[] = $row['sku'];
        }

        return [
            'lines_touched' => $linesTouched,
            'units_changed' => $unitsChanged,
            'skipped' => $agg['skipped'],
            'affected_skus' => $affected,
        ];
    }

    /**
     * @param  array{by_product: array<int, array{product: Product, qty: int, sku: string, name: string|null}>, skipped: list<array{sku: string, reason: string}>}  $agg
     * @return array{lines_touched: int, units_changed: int, skipped: list<array{sku: string, reason: string}>, affected_skus: list<string>}
     */
    private function applyReturn(InventoryPlacement $placement, array $agg): array
    {
        $linesTouched = 0;
        $unitsChanged = 0;
        $skipped = $agg['skipped'];
        $affected = [];

        foreach ($agg['by_product'] as $productId => $row) {
            $line = $this->placements->findLineForProduct((int) $placement->id, $productId);
            if ($line === null || (int) $line->quantity <= 0) {
                $skipped[] = [
                    'sku' => $row['sku'],
                    'reason' => 'No open site line for this SKU.',
                ];

                continue;
            }

            $openQty = (int) $line->quantity;
            $reduce = min($openQty, (int) $row['qty']);
            $this->holds->decrease($productId, $reduce);
            $line->quantity = $openQty - $reduce;
            $this->placements->saveLine($line);
            $linesTouched++;
            $unitsChanged += $reduce;
            $affected[] = $row['sku'];

            if ($reduce < (int) $row['qty']) {
                $skipped[] = [
                    'sku' => $row['sku'],
                    'reason' => sprintf(
                        'Return scan had %d but only %d were still out at this site.',
                        (int) $row['qty'],
                        $openQty,
                    ),
                ];
            }
        }

        return [
            'lines_touched' => $linesTouched,
            'units_changed' => $unitsChanged,
            'skipped' => $skipped,
            'affected_skus' => $affected,
        ];
    }

    private function maybeClose(InventoryPlacement $placement): void
    {
        $openUnits = (int) InventoryPlacementLine::query()
            ->where('inventory_placement_id', '=', (int) $placement->id)
            ->sum('quantity');

        if ($openUnits > 0) {
            return;
        }

        $placement->status = InventoryPlacement::STATUS_CLOSED;
        $placement->closed_at = Carbon::now();
        $this->placements->save($placement);
    }
}
