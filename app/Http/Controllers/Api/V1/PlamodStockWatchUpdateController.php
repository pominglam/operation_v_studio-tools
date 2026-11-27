<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\DAL\PlamodStockWatches\PlamodStockWatchRepository;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\PlamodStockWatchUpdateRequest;
use App\Http\Resources\Api\V1\PlamodStockWatchResource;
use App\Services\Plamod\PlamodStockWatchCatalogNameService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;

final class PlamodStockWatchUpdateController extends Controller
{
    public function __construct(
        private readonly PlamodStockWatchRepository $watches,
        private readonly PlamodStockWatchCatalogNameService $catalogNames,
    ) {}

    public function __invoke(PlamodStockWatchUpdateRequest $request, string $id): JsonResponse
    {
        $watch = $this->watches->findByUuidOrFail($id);
        $updated = $this->watches->update($watch, [
            'enabled' => (bool) $request->validated('enabled'),
        ]);

        /** @var Collection<int, \App\Models\PlamodStockWatch> $rows */
        $rows = collect([$updated]);
        $this->catalogNames->enrichCollectionForApi($rows);

        return PlamodStockWatchResource::make($rows->first())->response();
    }
}
