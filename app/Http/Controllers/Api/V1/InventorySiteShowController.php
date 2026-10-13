<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\InventorySiteResource;
use App\Services\InventorySites\InventorySiteQueryService;

final class InventorySiteShowController extends Controller
{
    public function __construct(
        private readonly InventorySiteQueryService $sites,
    ) {}

    public function __invoke(string $id): InventorySiteResource
    {
        return InventorySiteResource::make(
            $this->sites->findByUuidOrFail($id),
        );
    }
}
