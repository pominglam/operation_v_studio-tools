<?php

declare(strict_types=1);

namespace App\Services\StorePreorders;

use App\DAL\Products\ProductRepository;
use App\DAL\StorePreorders\StorePreorderRepository;
use App\DTOs\StorePreorders\StorePreorderExistingProductOpenResult;
use App\DTOs\StorePreorders\StorePreorderOpenResult;
use App\Models\Product;
use App\Models\ProductSellingPrice;
use App\Models\StorePreorder;
use App\Services\StorePreorders\Exceptions\StorePreorderOpenException;
use App\Support\Pricing\OpvStandardCatalogPrice;
use App\Support\StorePreorders\StorePreorderCloseMode;
use App\Support\StorePreorders\StorePreorderClosingDate;
use App\Support\StorePreorders\StorePreorderFutureEta;
use App\Support\StorePreorders\StorePreorderStatus;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class StorePreorderExistingProductOpenService
{
    public function __construct(
        private readonly ProductRepository $products,
        private readonly StorePreorderRepository $offers,
        private readonly StorePreorderOpenPublishService $publish,
    ) {}

    /**
     * @param  list<string>  $productUuids
     * @param  array{deposit_percent:string, cap_qty:int|null, window_ends_on:string|null, eta_date:string|null}  $settings
     */
    public function open(array $productUuids, array $settings): StorePreorderExistingProductOpenResult
    {
        $productUuids = $this->normalizeProductUuids($productUuids);
        $settings = $this->normalizeSettings($settings);

        $result = DB::transaction(function () use ($productUuids, $settings): StorePreorderExistingProductOpenResult {
            $products = $this->products->findByUuids($productUuids)->load('sellingPrice');
            $this->assertProductsExist($productUuids, $products);
            [$eligible, $missingPriceSkus, $archivedSkus] = $this->partitionEligible($products);
            $existingBySku = $this->offers->mapByPlamodSkus($eligible->pluck('sku')->all());

            return $this->openProducts(
                $eligible,
                $existingBySku,
                $settings,
                $missingPriceSkus,
                $archivedSkus,
            );
        });

        return $result->withOpenResult($this->publish->afterManualOpen($result->openResult));
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Product>  $products
     * @param  \Illuminate\Support\Collection<string, StorePreorder>  $existingBySku
     * @param  array{deposit_percent:string, cap_qty:int|null, window_ends_on:?Carbon, eta_date:?Carbon}  $settings
     * @param  list<string>  $missingPriceSkus
     * @param  list<string>  $archivedSkus
     */
    private function openProducts(
        $products,
        $existingBySku,
        array $settings,
        array $missingPriceSkus,
        array $archivedSkus,
    ): StorePreorderExistingProductOpenResult {
        $offers = collect();
        $opened = 0;
        $reopened = 0;
        $skippedOpen = 0;

        foreach ($products as $product) {
            $existing = $existingBySku->get(trim($product->sku));
            if ($existing instanceof StorePreorder && $existing->isOpen()) {
                $skippedOpen++;

                continue;
            }

            $payload = $this->offerPayload($product, $settings);
            if ($existing instanceof StorePreorder) {
                $reopened++;
            } else {
                $opened++;
            }
            $offers->push($this->offers->create($payload));

            if (! $product->published_on_shopify) {
                $product->published_on_shopify = true;
                $this->products->save($product);
            }
        }

        return new StorePreorderExistingProductOpenResult(
            new StorePreorderOpenResult($offers, $opened, $reopened, $skippedOpen, 0),
            $missingPriceSkus,
            $archivedSkus,
        );
    }

    /**
     * @param  array{deposit_percent:string, cap_qty:int|null, window_ends_on:?Carbon, eta_date:?Carbon}  $settings
     * @return array<string, mixed>
     */
    private function offerPayload(Product $product, array $settings): array
    {
        /** @var ProductSellingPrice $sellingPrice */
        $sellingPrice = $product->sellingPrice;

        $unitCost = $product->latest_unit_cost;
        $poCost = $unitCost !== null && (float) $unitCost > 0
            ? number_format((float) $unitCost, 2, '.', '')
            : null;

        return [
            'product_id' => $product->id,
            'plamod_sku' => trim($product->sku),
            'status' => StorePreorderStatus::OPEN,
            'close_mode' => StorePreorderCloseMode::WINDOW,
            'deposit_percent' => $settings['deposit_percent'],
            'cap_qty' => $settings['cap_qty'],
            'selling_price_cad' => OpvStandardCatalogPrice::fromEnteredPrice(
                (string) $sellingPrice->selling_price,
            ),
            'po_cost_cad' => $poCost,
            'window_ends_on' => $settings['window_ends_on'],
            'eta_date' => $settings['eta_date'],
            'on_demand_missing_count' => 0,
            'on_demand_checked_on' => null,
            'opened_at' => now(),
            'closed_at' => null,
        ];
    }

    /**
     * @param  list<string>  $requestedUuids
     * @param  \Illuminate\Support\Collection<int, Product>  $products
     */
    private function assertProductsExist(array $requestedUuids, $products): void
    {
        if ($products->count() !== count($requestedUuids)) {
            throw new StorePreorderOpenException('One or more selected products no longer exist.');
        }
    }

    /**
     * @param  Collection<int, Product>  $products
     * @return array{Collection<int, Product>, list<string>, list<string>}
     */
    private function partitionEligible(Collection $products): array
    {
        $archived = $products->filter(
            static fn (Product $product): bool => $product->archived_at !== null,
        );
        $active = $products->reject(
            static fn (Product $product): bool => $product->archived_at !== null,
        );
        $missingPrice = $active->filter(
            static fn (Product $product): bool => ! ($product->sellingPrice instanceof ProductSellingPrice)
                || trim((string) $product->sellingPrice->selling_price) === '',
        );
        $eligible = $active->filter(
            static fn (Product $product): bool => $product->sellingPrice instanceof ProductSellingPrice
                && trim((string) $product->sellingPrice->selling_price) !== '',
        );

        return [
            $eligible,
            $missingPrice->pluck('sku')->values()->all(),
            $archived->pluck('sku')->values()->all(),
        ];
    }

    /**
     * @param  list<string>  $uuids
     * @return list<string>
     */
    private function normalizeProductUuids(array $uuids): array
    {
        $normalized = array_values(array_unique(array_filter(
            array_map(static fn (string $uuid): string => trim($uuid), $uuids),
            static fn (string $uuid): bool => $uuid !== '',
        )));
        if ($normalized === []) {
            throw new StorePreorderOpenException('Select at least one product.');
        }

        return $normalized;
    }

    /**
     * @param  array{deposit_percent:string, cap_qty:int|null, window_ends_on:string|null, eta_date:string|null}  $settings
     * @return array{deposit_percent:string, cap_qty:int|null, window_ends_on:?Carbon, eta_date:?Carbon}
     */
    private function normalizeSettings(array $settings): array
    {
        $deposit = (float) $settings['deposit_percent'];
        if ($deposit < 1 || $deposit > 100) {
            throw new StorePreorderOpenException('Deposit percent must be between 1 and 100.');
        }

        return [
            'deposit_percent' => number_format($deposit, 2, '.', ''),
            'cap_qty' => $settings['cap_qty'],
            'window_ends_on' => $this->normalizeDay($settings['window_ends_on'], 'Closing date'),
            'eta_date' => $this->normalizeEtaDay($settings['eta_date']),
        ];
    }

    private function normalizeDay(?string $value, string $label): ?Carbon
    {
        if ($value === null || trim($value) === '') {
            return null;
        }
        $day = StorePreorderClosingDate::parseDay($value);
        if ($day === null) {
            throw new StorePreorderOpenException($label.' is invalid.');
        }

        return $day;
    }

    private function normalizeEtaDay(?string $value): ?Carbon
    {
        $day = $this->normalizeDay($value, 'ETA');

        return StorePreorderFutureEta::normalizeCarbon($day);
    }
}
