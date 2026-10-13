<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\InventoryPlacementSyncShopifyRequest;
use App\Http\Resources\Api\V1\InventoryPlacementResource;
use App\Models\InventoryPlacementLine;
use App\Services\InventoryPlacements\InventoryPlacementQueryService;
use App\Services\InventoryPlacements\InventoryPlacementSyncShopifyService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class InventoryPlacementSyncShopifyController extends Controller
{
    public function __construct(
        private readonly InventoryPlacementQueryService $placements,
        private readonly InventoryPlacementSyncShopifyService $sync,
    ) {}

    public function __invoke(InventoryPlacementSyncShopifyRequest $request, string $id): JsonResponse
    {
        $placement = $this->placements->findByUuidOrFail($id);
        if (! $placement->isOpen()) {
            throw new ConflictHttpException('Closed hold events have nothing left to sync.');
        }

        $skus = InventoryPlacementLine::query()
            ->where('inventory_placement_id', '=', (int) $placement->id)
            ->where('quantity', '>', 0)
            ->pluck('sku')
            ->map(static fn ($sku): string => (string) $sku)
            ->values()
            ->all();

        if ($skus === []) {
            throw new ConflictHttpException('No open hold-event lines to sync.');
        }

        $token = $request->validated('progress_token');
        $syncResult = $this->sync->syncSkus($skus, is_string($token) ? $token : null);

        return response()->json([
            'data' => InventoryPlacementResource::make(
                $this->placements->findByUuidOrFail($id),
            )->resolve(),
            'sync' => $syncResult,
        ]);
    }
}
