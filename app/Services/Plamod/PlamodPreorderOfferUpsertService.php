<?php

declare(strict_types=1);

namespace App\Services\Plamod;

use App\Models\PlamodPreorderOffer;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class PlamodPreorderOfferUpsertService
{
    /**
     * JSON object keys that look numeric become int array keys in PHP.
     *
     * @param  array<int, array<string, mixed>>  $offers
     */
    public function replaceForSku(string|int $sku, array $offers): void
    {
        $sku = trim((string) $sku);
        if ($sku === '') {
            return;
        }

        $now = now();
        $normalized = [];
        foreach ($offers as $offer) {
            if (! is_array($offer)) {
                continue;
            }

            $offerId = $this->nullableString($offer['offer_id'] ?? null);
            $quantity = $this->parseQuantity($offer['quantity'] ?? null);
            $price = $this->parseMoney($this->stringValue($offer['price_preorder'] ?? null));
            if ($quantity <= 0 && $offerId === null && $price === null) {
                continue;
            }
            $etaDate = $this->parseDate($this->stringValue($offer['eta_date'] ?? null));
            $offerKey = $offerId !== null
                ? $offerId
                : sha1($sku.'|'.($etaDate ?? '').'|'.($price ?? '').'|'.$quantity);

            $normalized[$offerKey] = [
                'sku' => $sku,
                'offer_key' => $offerKey,
                'offer_id' => $offerId,
                'quantity' => $quantity,
                'eta_date' => $etaDate,
                'po_due_date' => $this->parseDate($this->stringValue($offer['po_due_date'] ?? null)),
                'price_preorder' => $price,
                'last_seen_at' => $now,
            ];
        }

        DB::transaction(function () use ($sku, $normalized): void {
            if ($normalized === []) {
                PlamodPreorderOffer::query()->where('sku', '=', $sku)->delete();

                return;
            }

            $keepKeys = [];
            foreach (array_keys($normalized) as $key) {
                $keepKeys[(string) $key] = true;
            }
            foreach ($normalized as $row) {
                PlamodPreorderOffer::query()->updateOrCreate(
                    ['sku' => $sku, 'offer_key' => $row['offer_key']],
                    $row,
                );
            }

            $staleIds = PlamodPreorderOffer::query()
                ->where('sku', '=', $sku)
                ->get(['id', 'offer_key'])
                ->filter(static fn (PlamodPreorderOffer $row): bool => ! isset($keepKeys[(string) $row->offer_key]))
                ->pluck('id')
                ->all();
            if ($staleIds !== []) {
                PlamodPreorderOffer::query()->whereIn('id', $staleIds)->delete();
            }
        });
    }

    private function nullableString(mixed $value): ?string
    {
        if (! is_string($value) && ! is_numeric($value)) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }

    private function stringValue(mixed $value): string
    {
        return is_string($value) || is_numeric($value) ? trim((string) $value) : '';
    }

    private function parseQuantity(mixed $value): int
    {
        $text = $this->stringValue($value);
        if ($text === '' || ! ctype_digit($text)) {
            return 0;
        }

        return max(0, (int) $text);
    }

    private function parseMoney(string $value): ?string
    {
        $value = trim(str_replace(['$', ','], '', $value));
        if ($value === '' || ! is_numeric($value)) {
            return null;
        }

        return number_format((float) $value, 2, '.', '');
    }

    private function parseDate(string $value): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }

        if (preg_match('/^([A-Za-z]{3,9})\s+(\d{1,2})$/', $value, $matches) === 1) {
            return $this->parseMonthDayDate($matches[1], (int) $matches[2]);
        }

        try {
            return Carbon::parse($value)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    private function parseMonthDayDate(string $month, int $day): ?string
    {
        $year = (int) now()->format('Y');

        try {
            $parsed = Carbon::parse("{$month} {$day} {$year}");
            if ($parsed->isPast()) {
                $parsed = $parsed->addYear();
            }

            return $parsed->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }
}
