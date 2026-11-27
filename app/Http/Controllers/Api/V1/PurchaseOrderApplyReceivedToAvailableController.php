<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\PurchaseOrderApplyReceivedToAvailableRequest;
use App\Http\Resources\Api\V1\PurchaseOrderResource;
use App\Services\PurchaseOrders\Exceptions\PurchaseOrderOpenStorePreordersRequireConfirmException;
use App\Services\PurchaseOrders\Exceptions\PurchaseOrderWorkflowPrepareInventoryException;
use App\Services\PurchaseOrders\PurchaseOrderApplyReceivedToAvailableService;
use App\Services\PurchaseOrders\PurchaseOrderWorkflowChecklistService;
use App\Services\PurchaseOrders\PurchaseOrderWorkflowVerifyService;
use Illuminate\Http\JsonResponse;

final class PurchaseOrderApplyReceivedToAvailableController extends Controller
{
    public function __invoke(
        string $id,
        PurchaseOrderApplyReceivedToAvailableRequest $request,
        PurchaseOrderApplyReceivedToAvailableService $service,
        PurchaseOrderWorkflowChecklistService $checklist,
        PurchaseOrderWorkflowVerifyService $verify,
    ): JsonResponse {
        $validated = $request->validated();
        $pullShopify = (bool) ($validated['pull_shopify'] ?? false);
        $pushShopify = (bool) ($validated['push_shopify'] ?? false);
        $closeOpenStorePreorders = (bool) ($validated['close_open_store_preorders'] ?? false);
        $progressToken = isset($validated['progress_token']) && is_string($validated['progress_token'])
            ? $validated['progress_token']
            : null;

        try {
            $summary = $service->apply(
                $id,
                $pullShopify,
                $pushShopify,
                $progressToken,
                $closeOpenStorePreorders,
            );
        } catch (PurchaseOrderOpenStorePreordersRequireConfirmException $e) {
            return response()->json([
                'ok' => false,
                'code' => 'open_store_preorders_require_confirm',
                'message' => $e->getMessage(),
                'open_store_preorders' => $e->offers(),
            ], 422);
        } catch (PurchaseOrderWorkflowPrepareInventoryException $e) {
            return response()->json([
                'ok' => false,
                'message' => $e->getMessage(),
                'issues' => $e->issues(),
            ], 422);
        }

        $shopify = is_array($summary['shopify'] ?? null) ? $summary['shopify'] : ['pull' => null, 'push' => null];
        unset($summary['shopify']);

        $checklist->update($id, [
            'update_product_available_with_shopify_current_inventory_quantity' => true,
        ]);
        $verification = $verify->verifyAndAutoCheck($id);

        return response()->json([
            'ok' => true,
            'data' => [
                'apply' => $summary,
                'shopify' => $shopify,
                'steps' => $verification['steps'],
                'purchase_order' => PurchaseOrderResource::make($verification['purchase_order']),
            ],
        ]);
    }
}
