<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\DAL\PlamodStockWatches\PlamodStockWatchRepository;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\PlamodStockWatchResource;
use App\Services\Plamod\PlamodStockWatchCatalogNameService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Collection;

final class PlamodStockWatchIndexController extends Controller
{
    public function __construct(
        private readonly PlamodStockWatchRepository $watches,
        private readonly PlamodStockWatchCatalogNameService $catalogNames,
    ) {}

    public function __invoke(): AnonymousResourceCollection
    {
        /** @var Collection<int, \App\Models\PlamodStockWatch> $rows */
        $rows = $this->watches->listAll();
        $this->catalogNames->enrichCollectionForApi($rows);

        return PlamodStockWatchResource::collection($rows);
    }
}
