<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\DAL\PlamodStockWatches\PlamodStockWatchRepository;
use App\Http\Controllers\Controller;
use Illuminate\Http\Response;

final class PlamodStockWatchDeleteController extends Controller
{
    public function __construct(
        private readonly PlamodStockWatchRepository $watches,
    ) {}

    public function __invoke(string $id): Response
    {
        $watch = $this->watches->findByUuidOrFail($id);
        $this->watches->delete($watch);

        return response()->noContent();
    }
}
