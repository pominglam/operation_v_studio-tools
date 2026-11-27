<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Shopify\Admin\ShopifyMaintenanceDispatchService;
use Illuminate\Http\JsonResponse;

final class ShopifyMediaHealthCatalogScanController extends Controller
{
    public function __invoke(ShopifyMaintenanceDispatchService $dispatch): JsonResponse
    {
        $log = $dispatch->queueMediaHealthCatalogScan();

        return response()->json([
            'ok' => true,
            'message' => 'Shopify media health full catalog scan queued.',
            'sync_log_id' => $log->id,
        ]);
    }
}
