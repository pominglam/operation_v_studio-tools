<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreInventorySiteRequest;
use App\Http\Resources\Api\V1\InventorySiteResource;
use App\Services\InventorySites\InventorySiteCreateService;
use Illuminate\Http\JsonResponse;

final class InventorySiteStoreController extends Controller
{
    public function __construct(
        private readonly InventorySiteCreateService $create,
    ) {}

    public function __invoke(StoreInventorySiteRequest $request): JsonResponse
    {
        $site = $this->create->create(
            name: (string) $request->validated('name'),
            notes: is_string($request->validated('notes')) ? (string) $request->validated('notes') : null,
        );

        return InventorySiteResource::make($site)->response()->setStatusCode(201);
    }
}
