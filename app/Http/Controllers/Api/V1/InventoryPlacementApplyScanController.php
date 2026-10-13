<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\InventoryPlacementApplyScanRequest;
use App\Http\Resources\Api\V1\InventoryPlacementResource;
use App\Services\InventoryPlacements\Exceptions\InventoryPlacementException;
use App\Services\InventoryPlacements\InventoryPlacementApplyScanService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class InventoryPlacementApplyScanController extends Controller
{
    public function __construct(
        private readonly InventoryPlacementApplyScanService $applyScan,
    ) {}

    public function __invoke(InventoryPlacementApplyScanRequest $request, string $id): JsonResponse
    {
        try {
            $result = $this->applyScan->apply(
                placementUuid: $id,
                inventoryCheckUuid: (string) $request->validated('inventory_check_id'),
                mode: (string) $request->validated('mode'),
                syncShopify: (bool) $request->boolean('sync_shopify', true),
                progressToken: is_string($request->validated('progress_token'))
                    ? (string) $request->validated('progress_token')
                    : null,
            );
        } catch (InventoryPlacementException $e) {
            throw new ConflictHttpException($e->getMessage());
        }

        return response()->json([
            'data' => InventoryPlacementResource::make($result['placement'])->resolve(),
            'apply' => [
                'mode' => $result['mode'],
                'lines_touched' => $result['lines_touched'],
                'units_changed' => $result['units_changed'],
                'skipped' => $result['skipped'],
                'sync' => $result['sync'],
            ],
        ]);
    }
}
