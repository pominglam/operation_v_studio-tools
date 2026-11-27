<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\BulkPlamodStockWatchFromProductsRequest;
use App\Services\Products\ProductBulkPlamodStockWatchService;
use Illuminate\Http\JsonResponse;

final class ProductBulkPlamodStockWatchController extends Controller
{
    public function __construct(
        private readonly ProductBulkPlamodStockWatchService $bulkAdd,
    ) {}

    public function __invoke(BulkPlamodStockWatchFromProductsRequest $request): JsonResponse
    {
        /** @var array<int, string> $ids */
        $ids = $request->validated('ids');

        return response()->json($this->bulkAdd->addFromProductUuids($ids));
    }
}
