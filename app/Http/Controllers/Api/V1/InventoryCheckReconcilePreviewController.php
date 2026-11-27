<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Inventory\InventoryCheckReconcileService;
use Illuminate\Http\JsonResponse;

final class InventoryCheckReconcilePreviewController extends Controller
{
    public function __invoke(string $id, InventoryCheckReconcileService $service): JsonResponse
    {
        return response()->json([
            'data' => $service->preview($id),
        ]);
    }
}
