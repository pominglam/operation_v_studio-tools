<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\InventoryPlacementSyncShopifyRequest;
use App\Http\Resources\Api\V1\InventorySiteResource;
use App\Services\InventorySites\InventorySiteStockService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class InventorySiteSyncShopifyController extends Controller
{
    public function __construct(
        private readonly InventorySiteStockService $stock,
    ) {}

    public function __invoke(InventoryPlacementSyncShopifyRequest $request, string $id): JsonResponse
    {
        $token = $request->validated('progress_token');
        $result = $this->stock->syncShopify($id, is_string($token) ? $token : null);
        $skus = is_array($result['sync']['skus'] ?? null) ? $result['sync']['skus'] : [];
        if ($skus === []) {
            throw new ConflictHttpException('No products at this site to sync.');
        }

        return response()->json([
            'data' => InventorySiteResource::make($result['site'])->resolve(),
            'sync' => $result['sync'],
        ]);
    }
}
