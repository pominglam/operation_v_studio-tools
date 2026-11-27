<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\PurchaseOrderResource;
use App\Services\PurchaseOrders\Exceptions\PurchaseOrderItemDeleteException;
use App\Services\PurchaseOrders\PurchaseOrderItemDeleteService;
use Illuminate\Http\JsonResponse;

final class PurchaseOrderItemDeleteController extends Controller
{
    public function __construct(
        private readonly PurchaseOrderItemDeleteService $deleter,
    ) {}

    public function __invoke(int $id): JsonResponse|PurchaseOrderResource
    {
        try {
            $po = $this->deleter->delete($id);

            return PurchaseOrderResource::make($po);
        } catch (PurchaseOrderItemDeleteException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }
}
