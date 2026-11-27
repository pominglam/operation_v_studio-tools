<?php

declare(strict_types=1);

namespace App\Services\Plamod;

use App\Models\PlamodPreorder;
use Illuminate\Support\Facades\Storage;

final class PlamodRetailerOrderedTabSidecarImportService
{
    /**
     * @return array{skus: int}
     */
    public function importFromStoragePath(?string $sidecarPath): array
    {
        if ($sidecarPath === null || trim($sidecarPath) === '') {
            return ['skus' => 0];
        }

        $disk = Storage::disk('local');
        if (! $disk->exists($sidecarPath)) {
            return ['skus' => 0];
        }

        $raw = $disk->get($sidecarPath);
        if (! is_string($raw) || trim($raw) === '') {
            return ['skus' => 0];
        }

        /** @var mixed $decoded */
        $decoded = json_decode($raw, true);
        if (! is_array($decoded)) {
            return ['skus' => 0];
        }

        /** @var mixed $skusRaw */
        $skusRaw = $decoded['skus'] ?? [];
        if (! is_array($skusRaw)) {
            return ['skus' => 0];
        }

        $skus = [];
        foreach ($skusRaw as $sku) {
            $trimmed = trim((string) $sku);
            if ($trimmed === '' || ! PlamodPreorderSkuValidator::isValid($trimmed)) {
                continue;
            }
            $skus[$trimmed] = $trimmed;
        }

        if ($skus === []) {
            return ['skus' => 0];
        }

        $now = now();
        PlamodPreorder::query()
            ->whereIn('sku', array_values($skus))
            ->whereNull('retailer_ordered_at')
            ->update(['retailer_ordered_at' => $now]);

        return ['skus' => count($skus)];
    }
}
