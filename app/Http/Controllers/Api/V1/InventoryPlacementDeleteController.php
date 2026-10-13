<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\InventoryPlacements\InventoryPlacementDeleteService;
use Illuminate\Http\JsonResponse;

final class InventoryPlacementDeleteController extends Controller
{
    public function __construct(
        private readonly InventoryPlacementDeleteService $delete,
    ) {}

    public function __invoke(string $id): JsonResponse
    {
        $this->delete->delete($id);

        return response()->json(['ok' => true]);
    }
}
