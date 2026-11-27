<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\InventoryCheckApplyRequest;
use App\Services\Inventory\InventoryCheckApplyService;
use Illuminate\Http\JsonResponse;

final class InventoryCheckApplyController extends Controller
{
    public function __invoke(InventoryCheckApplyRequest $request, string $id, InventoryCheckApplyService $service): JsonResponse
    {
        $validated = $request->validated();

        /** @var array<int, int>|null $lineIds */
        $lineIds = array_key_exists('line_item_ids', $validated)
            ? array_map(static fn ($v): int => (int) $v, (array) $validated['line_item_ids'])
            : null;

        /** @var list<string> $zeroProductIds */
        $zeroProductIds = array_values(array_map(
            static fn ($v): string => (string) $v,
            (array) ($validated['zero_product_ids'] ?? []),
        ));

        return response()->json([
            'data' => $service->apply(
                $id,
                $lineIds,
                (bool) ($validated['apply_quantity'] ?? true),
                (bool) ($validated['apply_name'] ?? false),
                (string) ($validated['apply_quantity_mode'] ?? 'overwrite'),
                $request->boolean('pull_shopify', true),
                $request->boolean('push_shopify', true),
                is_string($validated['progress_token'] ?? null)
                    ? (string) $validated['progress_token']
                    : null,
                $zeroProductIds,
            ),
        ]);
    }
}
