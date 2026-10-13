<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\UpdateInventoryPlacementRequest;
use App\Http\Resources\Api\V1\InventoryPlacementResource;
use App\Services\InventoryPlacements\Exceptions\InventoryPlacementException;
use App\Services\InventoryPlacements\InventoryPlacementUpdateService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class InventoryPlacementUpdateController extends Controller
{
    public function __construct(
        private readonly InventoryPlacementUpdateService $update,
    ) {}

    public function __invoke(UpdateInventoryPlacementRequest $request, string $id): InventoryPlacementResource|JsonResponse
    {
        $validated = $request->validated();
        $patch = [];
        if (array_key_exists('place', $validated)) {
            $patch['place'] = (string) $validated['place'];
        }
        if (array_key_exists('placed_at', $validated)) {
            $patch['placed_at'] = CarbonImmutable::parse((string) $validated['placed_at'])->startOfDay();
        }
        if (array_key_exists('notes', $validated)) {
            $patch['notes'] = $validated['notes'];
        }

        try {
            return InventoryPlacementResource::make(
                $this->update->update($id, $patch),
            );
        } catch (InventoryPlacementException $e) {
            throw new ConflictHttpException($e->getMessage());
        }
    }
}
