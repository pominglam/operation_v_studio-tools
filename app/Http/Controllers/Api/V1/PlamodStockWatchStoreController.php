<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\PlamodStockWatchStoreRequest;
use App\Http\Resources\Api\V1\PlamodStockWatchResource;
use App\Services\Plamod\Exceptions\PlamodStockWatchException;
use App\Services\Plamod\PlamodStockWatchCreateService;
use Illuminate\Http\JsonResponse;

final class PlamodStockWatchStoreController extends Controller
{
    public function __construct(
        private readonly PlamodStockWatchCreateService $create,
    ) {}

    public function __invoke(PlamodStockWatchStoreRequest $request): JsonResponse
    {
        try {
            $result = $this->create->createFromText((string) $request->validated('pdp_urls_text'));
        } catch (PlamodStockWatchException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json([
            'data' => PlamodStockWatchResource::collection(collect($result['created'])),
            'skipped_duplicates' => $result['skipped_duplicates'],
            'skipped_watch_off' => $result['skipped_watch_off'],
            'invalid_lines' => $result['invalid_lines'],
        ], 201);
    }
}
