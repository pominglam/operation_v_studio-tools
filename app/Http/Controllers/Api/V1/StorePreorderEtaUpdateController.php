<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StorePreorderEtaUpdateRequest;
use App\Http\Resources\Api\V1\StorePreorderResource;
use App\Services\StorePreorders\Exceptions\StorePreorderUpdateException;
use App\Services\StorePreorders\StorePreorderEtaUpdateService;
use App\Services\StorePreorders\StorePreorderOrderStatsService;
use Illuminate\Http\JsonResponse;

final class StorePreorderEtaUpdateController extends Controller
{
    public function __construct(
        private readonly StorePreorderEtaUpdateService $update,
        private readonly StorePreorderOrderStatsService $orderStats,
    ) {}

    public function __invoke(StorePreorderEtaUpdateRequest $request, string $id): JsonResponse
    {
        $etaDate = $request->validated('eta_date');
        $etaDate = is_string($etaDate) ? $etaDate : null;

        try {
            $offer = $this->update->update($id, $etaDate);
        } catch (StorePreorderUpdateException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        $this->orderStats->attachToOffers([$offer]);

        return StorePreorderResource::make($offer)->response();
    }
}
