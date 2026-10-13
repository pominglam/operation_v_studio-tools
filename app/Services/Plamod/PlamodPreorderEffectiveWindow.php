<?php

declare(strict_types=1);

namespace App\Services\Plamod;

use App\Models\PlamodPreorder;
use App\Models\PlamodPreorderOffer;
use Illuminate\Support\Collection;

final class PlamodPreorderEffectiveWindow
{
    /**
     * @param  array<int, string>  $skus
     * @return array<string, array{po_due_date: string|null, eta_date: string|null, price_preorder: string|null}>
     */
    public function bySkus(array $skus): array
    {
        $skus = array_values(array_unique(array_filter(array_map(
            static fn (mixed $sku): string => trim((string) $sku),
            $skus,
        ), static fn (string $sku): bool => $sku !== '')));

        if ($skus === []) {
            return [];
        }

        $preorders = PlamodPreorder::query()
            ->active()
            ->whereIn('sku', $skus)
            ->get()
            ->keyBy(static fn (PlamodPreorder $row): string => trim((string) $row->sku));

        $offersBySku = PlamodPreorderOffer::query()
            ->whereIn('sku', $skus)
            ->orderBy('po_due_date')
            ->orderBy('eta_date')
            ->get()
            ->groupBy(static fn (PlamodPreorderOffer $row): string => trim((string) $row->sku));

        $resolved = [];
        foreach ($skus as $sku) {
            $preorder = $preorders->get($sku);
            $offers = $offersBySku->get($sku);
            $resolved[$sku] = $this->resolveOne(
                $preorder instanceof PlamodPreorder ? $preorder : null,
                $offers instanceof Collection ? $offers : collect(),
            );
        }

        return $resolved;
    }

    /**
     * @param  Collection<int, PlamodPreorderOffer>  $offers
     * @return array{po_due_date: string|null, eta_date: string|null, price_preorder: string|null}
     */
    private function resolveOne(?PlamodPreorder $preorder, Collection $offers): array
    {
        $offer = $this->preferredOffer($offers);
        $parentDue = $preorder?->po_due_date?->toDateString();
        $parentEta = $preorder?->eta_date?->toDateString();
        $parentPrice = $this->nullableTrim($preorder?->price_preorder);

        return [
            'po_due_date' => $parentDue ?? $offer?->po_due_date?->toDateString(),
            'eta_date' => $parentEta ?? $offer?->eta_date?->toDateString(),
            'price_preorder' => $parentPrice ?? $this->nullableTrim($offer?->price_preorder),
        ];
    }

    /**
     * @param  Collection<int, PlamodPreorderOffer>  $offers
     */
    private function preferredOffer(Collection $offers): ?PlamodPreorderOffer
    {
        $withDue = $offers->first(
            static fn (PlamodPreorderOffer $offer): bool => $offer->po_due_date !== null,
        );

        return $withDue instanceof PlamodPreorderOffer
            ? $withDue
            : $offers->first();
    }

    private function nullableTrim(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }
}
