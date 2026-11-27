<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\PurchaseOrders\PurchaseOrderPreorderPickListService;
use App\Services\PurchaseOrders\PurchaseOrderQueryService;
use Illuminate\Http\JsonResponse;

final class PurchaseOrderPreorderPickListController extends Controller
{
    public function __construct(
        private readonly PurchaseOrderQueryService $purchaseOrders,
        private readonly PurchaseOrderPreorderPickListService $pickList,
    ) {}

    public function __invoke(string $id): JsonResponse
    {
        $po = $this->purchaseOrders->findByUuidOrFail($id);

        return response()->json([
            'ok' => true,
            'data' => $this->pickList->build($po),
        ]);
    }
}
