<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StorePreorderExistingProductsOpenRequest;
use App\Http\Resources\Api\V1\StorePreorderResource;
use App\Services\StorePreorders\Exceptions\StorePreorderOpenException;
use App\Services\StorePreorders\StorePreorderExistingProductOpenService;
use Illuminate\Http\JsonResponse;

final class StorePreorderExistingProductsStoreController extends Controller
{
    public function __construct(
        private readonly StorePreorderExistingProductOpenService $open,
    ) {}

    public function __invoke(StorePreorderExistingProductsOpenRequest $request): JsonResponse
    {
        $validated = $request->validated();

        try {
            $result = $this->open->open(
                array_values($validated['product_uuids']),
                $this->settings($validated),
            );
        } catch (StorePreorderOpenException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        $openResult = $result->openResult;

        return StorePreorderResource::collection($openResult->offers)->additional([
            'opened' => $openResult->opened,
            'reopened' => $openResult->reopened,
            'skipped_open' => $openResult->skippedOpen,
            'skipped_missing_price' => count($result->missingPriceSkus),
            'skipped_missing_price_skus' => $result->missingPriceSkus,
            'skipped_archived' => count($result->archivedSkus),
            'skipped_archived_skus' => $result->archivedSkus,
            'products_created' => $openResult->productsCreated,
            'shopify_queued' => $openResult->shopifyQueued,
            'photos_queued' => $openResult->photosQueued,
        ])->response()->setStatusCode(201);
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array{deposit_percent:string, cap_qty:int|null, window_ends_on:string|null, eta_date:string|null}
     */
    private function settings(array $validated): array
    {
        return [
            'deposit_percent' => (string) $validated['deposit_percent'],
            'cap_qty' => isset($validated['cap_qty']) ? (int) $validated['cap_qty'] : null,
            'window_ends_on' => isset($validated['window_ends_on'])
                ? (string) $validated['window_ends_on']
                : null,
            'eta_date' => isset($validated['eta_date']) ? (string) $validated['eta_date'] : null,
        ];
    }
}
