<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\InventoryPlacements\InventoryPlacementSyncShopifyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class InventoryCheckSyncProgressController extends Controller
{
    public function __construct(
        private readonly InventoryPlacementSyncShopifyService $sync,
    ) {}

    public function __invoke(Request $request, string $id, string $token): JsonResponse
    {
        unset($id, $request);
        $progress = $this->sync->readProgress($token);

        return response()->json([
            'data' => $progress ?? [
                'message' => 'Waiting…',
                'done' => 0,
                'total' => 1,
            ],
        ]);
    }
}
