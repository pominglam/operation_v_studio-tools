<?php

declare(strict_types=1);

namespace App\Services\Plamod;

use App\Models\PlamodPreorderOffer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

final class PlamodPreorderOfferSidecarImportService
{
    public function __construct(
        private readonly PlamodPreorderOfferUpsertService $upserts,
    ) {}

    /**
     * @return array{skus: int}
     */
    public function importFromStoragePath(?string $sidecarPath): array
    {
        $path = is_string($sidecarPath) ? trim($sidecarPath) : '';
        if ($path === '') {
            return ['skus' => 0];
        }

        $disk = Storage::disk('local');
        if (! $disk->exists($path)) {
            return ['skus' => 0];
        }

        $decoded = json_decode((string) $disk->get($path), true);
        if (! is_array($decoded)) {
            return ['skus' => 0];
        }

        $snapshot = [];
        foreach ($decoded as $sku => $offers) {
            $normalizedSku = trim((string) $sku);
            if ($normalizedSku === '' || ! is_array($offers)) {
                continue;
            }

            $snapshot[] = [$normalizedSku, $offers];
        }

        if ($snapshot === []) {
            return ['skus' => 0];
        }

        $imported = DB::transaction(function () use ($snapshot): int {
            $count = 0;
            $skus = [];
            foreach ($snapshot as [$sku, $offers]) {
                $skus[] = $sku;
                $this->upserts->replaceForSku($sku, $offers);
                if (PlamodPreorderOffer::query()->where('sku', '=', $sku)->exists()) {
                    $count++;
                }
            }

            PlamodPreorderOffer::query()->whereNotIn('sku', $skus)->delete();

            return $count;
        });

        return ['skus' => $imported];
    }
}
