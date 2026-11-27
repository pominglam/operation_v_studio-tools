<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\PurchaseOrders\PurchaseOrderOpenStorePreorderOffersService;
use Illuminate\Http\JsonResponse;

final class PurchaseOrderOpenStorePreordersController extends Controller
{
    public function __invoke(
        string $id,
        PurchaseOrderOpenStorePreorderOffersService $offers,
    ): JsonResponse {
        $rows = $offers->listOpenForPurchaseOrder($id);

        return response()->json([
            'ok' => true,
            'data' => [
                'offers' => $rows,
                'count' => count($rows),
            ],
        ]);
    }
}
