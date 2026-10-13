<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StorePreorderAlreadyOrderedUpdateRequest;
use App\Http\Resources\Api\V1\StorePreorderResource;
use App\Services\StorePreorders\StorePreorderAlreadyOrderedUpdateService;
use Illuminate\Http\JsonResponse;

final class StorePreorderAlreadyOrderedUpdateController extends Controller
{
    public function __construct(
        private readonly StorePreorderAlreadyOrderedUpdateService $update,
    ) {}

    public function __invoke(StorePreorderAlreadyOrderedUpdateRequest $request, string $id): JsonResponse
    {
        $offer = $this->update->update($id, (int) $request->validated('already_ordered_qty'));

        return StorePreorderResource::make($offer)->response();
    }
}
