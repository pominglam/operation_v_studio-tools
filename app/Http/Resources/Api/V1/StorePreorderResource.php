<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Models\StorePreorder;
use App\Services\StorePreorders\StorePreorderEtaLookup;
use App\Support\StorePreorders\StorePreorderFutureEta;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin StorePreorder */
final class StorePreorderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $product = $this->product;
        $sku = $product?->sku ?? $this->plamod_sku;

        return [
            'id' => $this->uuid,
            'status' => $this->status,
            'close_mode' => $this->close_mode ?? 'window',
            'plamod_sku' => $this->plamod_sku,
            'product_id' => $product?->uuid,
            'sku' => $sku,
            'vendor' => $product?->vendor,
            'product_name' => $product?->description,
            'deposit_percent' => $this->deposit_percent,
            'cap_qty' => $this->cap_qty,
            'already_ordered_qty' => (int) ($this->already_ordered_qty ?? 0),
            'remaining_qty' => $this->remainingCapQty(),
            'selling_price_cad' => $this->selling_price_cad,
            'po_cost_cad' => $this->resolvedPoCostCad(),
            'deposit_amount_cad' => $this->depositAmountCad(),
            'window_ends_on' => $this->window_ends_on?->toDateString(),
            'eta_date' => $this->etaDate(),
            'opened_at' => $this->opened_at?->toIso8601String(),
            'closed_at' => $this->closed_at?->toIso8601String(),
            'image_url' => $this->imageUrl(),
            ...$this->orderStatsWhenAttached(),
        ];
    }

    /**
     * @return array{order_count?: int, unit_qty?: int}
     */
    private function orderStatsWhenAttached(): array
    {
        $attributes = $this->resource->getAttributes();
        $payload = [];
        if (array_key_exists('order_count', $attributes)) {
            $payload['order_count'] = (int) $this->resource->getAttribute('order_count');
        }
        if (array_key_exists('unit_qty', $attributes)) {
            $payload['unit_qty'] = (int) $this->resource->getAttribute('unit_qty');
        }

        return $payload;
    }

    private function imageUrl(): string
    {
        $product = $this->product;
        $assetId = $product?->shopifyImageAssets?->first()?->id;
        if (is_int($assetId) && $assetId > 0) {
            return '/api/v1/product-assets/'.$assetId.'/thumb';
        }

        return '/api/v1/preorders/'.rawurlencode((string) $this->plamod_sku).'/image';
    }

    private function etaDate(): ?string
    {
        $stored = $this->eta_date;
        if ($stored instanceof \DateTimeInterface) {
            return StorePreorderFutureEta::normalize($stored->format('Y-m-d'));
        }
        if (is_string($stored) && $stored !== '') {
            return StorePreorderFutureEta::normalize(substr($stored, 0, 10));
        }

        return app(StorePreorderEtaLookup::class)->forSku((string) $this->plamod_sku);
    }

    private function depositAmountCad(): ?string
    {
        if ($this->selling_price_cad === null || trim((string) $this->selling_price_cad) === '') {
            return null;
        }

        $selling = (float) $this->selling_price_cad;
        $percent = (float) $this->deposit_percent;
        if ($selling <= 0 || $percent <= 0) {
            return null;
        }

        return number_format(round($selling * ($percent / 100), 2), 2, '.', '');
    }

    /**
     * Offer PO cost when stored; otherwise product latest unit cost (existing-product opens).
     */
    private function resolvedPoCostCad(): ?string
    {
        $stored = $this->po_cost_cad;
        if ($stored !== null && trim((string) $stored) !== '' && (float) $stored > 0) {
            return number_format((float) $stored, 2, '.', '');
        }

        $unit = $this->product?->latest_unit_cost;
        if ($unit === null || (float) $unit <= 0) {
            return null;
        }

        return number_format((float) $unit, 2, '.', '');
    }
}
