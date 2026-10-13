<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\UpdateInventorySiteRequest;
use App\Http\Resources\Api\V1\InventorySiteResource;
use App\Services\InventorySites\InventorySiteUpdateService;

final class InventorySiteUpdateController extends Controller
{
    public function __construct(
        private readonly InventorySiteUpdateService $update,
    ) {}

    public function __invoke(UpdateInventorySiteRequest $request, string $id): InventorySiteResource
    {
        $validated = $request->validated();
        $patch = [];
        if (array_key_exists('name', $validated)) {
            $patch['name'] = (string) $validated['name'];
        }
        if (array_key_exists('notes', $validated)) {
            $notes = $validated['notes'];
            $patch['notes'] = is_string($notes) ? $notes : null;
        }

        return InventorySiteResource::make(
            $this->update->update($id, $patch),
        );
    }
}
