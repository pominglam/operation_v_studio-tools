<?php

declare(strict_types=1);

namespace App\Services\Products;

use App\DTOs\Products\ModelKitSeriesPatchDTO;
use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;

/**
 * Operator-approved ERP series normalization (2026-10). See docs/requirements/model-kit-series-audit.md.
 */
final class ModelKitSeriesNormalizationService
{
    /**
     * @return list<ModelKitSeriesPatchDTO>
     */
    public function collectPatches(?string $skuFilter = null): array
    {
        /** @var array<string, ModelKitSeriesPatchDTO> $bySku */
        $bySku = [];

        foreach ($this->bulkSeriesReplacements() as $from => $to) {
            $query = $this->modelKitQuery($skuFilter)->where('series', $from);
            foreach ($query->get(['sku', 'series', 'product_line']) as $product) {
                $this->putPatch($bySku, new ModelKitSeriesPatchDTO(
                    sku: (string) $product->sku,
                    series: $to,
                    reason: "bulk: {$from} → {$to}",
                ));
            }
        }

        foreach ($this->sdGundamParentSeriesCandidates() as $from) {
            if (in_array($from, $this->sdGundamParentExcludedSeries(), true)) {
                continue;
            }
            $query = $this->modelKitQuery($skuFilter)->where('series', $from);
            foreach ($query->get(['sku', 'series']) as $product) {
                $this->putPatch($bySku, new ModelKitSeriesPatchDTO(
                    sku: (string) $product->sku,
                    series: 'SD Gundam',
                    reason: "bulk SD parent: {$from} → SD Gundam",
                ));
            }
        }

        foreach ($this->skuSeriesOverrides() as $sku => $series) {
            $sku = (string) $sku;
            if ($skuFilter !== null && $skuFilter !== $sku) {
                continue;
            }
            $product = Product::query()->where('sku', $sku)->first();
            if ($product === null) {
                continue;
            }
            $this->putPatch($bySku, new ModelKitSeriesPatchDTO(
                sku: $sku,
                series: $series,
                reason: 'sku override',
            ));
        }

        foreach ($this->skuProductLineOverrides() as $sku => $productLine) {
            $sku = (string) $sku;
            if ($skuFilter !== null && $skuFilter !== $sku) {
                continue;
            }
            $product = Product::query()->where('sku', $sku)->first();
            if ($product === null) {
                continue;
            }
            $currentLine = trim((string) ($product->product_line ?? ''));
            if ($currentLine === $productLine) {
                continue;
            }
            $existing = $bySku[$sku] ?? new ModelKitSeriesPatchDTO(
                sku: $sku,
                series: $this->normalizedSeriesValue($product),
                reason: 'product_line only',
            );
            $bySku[$sku] = new ModelKitSeriesPatchDTO(
                sku: $sku,
                series: $existing->series,
                reason: $existing->reason.($existing->reason !== 'product_line only' ? ' + product_line' : ''),
                productLine: $productLine,
            );
        }

        return array_values(array_filter($bySku, fn (ModelKitSeriesPatchDTO $patch): bool => $this->patchChangesProduct($patch)));
    }

    /**
     * @return array<string, string>
     */
    private function bulkSeriesReplacements(): array
    {
        return [
            'Gundam Seed' => 'Gundam SEED',
            'Mobile Suit Gundam SEED' => 'Gundam SEED',
            'Mobile Suit Gundam SEED FREEDOM' => 'Gundam SEED',
            'Gundam Seed Destiny' => 'Gundam SEED',
            'Gundam Seed Freedom' => 'Gundam SEED',
            'Gundam Seed Astray' => 'Gundam SEED',
            'Gundam Seed Stargazer' => 'Gundam SEED',
            'Gundam Wing: Endless Waltz' => 'Gundam Wing',
            'Gundam Narrative' => 'Gundam Unicorn',
            'Mobile Suit Gundam Narrative' => 'Gundam Unicorn',
            'Mobile Suit Gundam Unicorn / Narrative' => 'Gundam Unicorn',
            'New Mobile Report Gundam Wing Endless Waltz' => 'Gundam Wing',
            'Gundam X' => 'After War Gundam X',
            'Buildmetaverse' => 'Gundam Build Metaverse',
            'Gundam Hathaway' => "Gundam Hathaway's Flash",
            'Mobile Suit Gundam 00' => 'Gundam 00',
            '30 Minutes Fantasy (30MF)' => '30MF',
            '30 Minutes Missions (30MM)' => '30MM',
            '30 Minutes Sisters (30MS)' => '30MS',
            'Iron-Blooded Orphans' => 'Mobile Suit Gundam: Iron-Blooded Orphans',
            'Gundam Build Divers Re:Rise' => 'Gundam Build Divers',
        ];
    }

    /**
     * @return list<string>
     */
    private function sdGundamParentSeriesCandidates(): array
    {
        return [
            'SD Gundam',
            'SD Gundam Musha',
        ];
    }

    /**
     * @return list<string>
     */
    private function sdGundamParentExcludedSeries(): array
    {
        return [];
    }

    /**
     * @return array<string, ?string>
     */
    private function skuSeriesOverrides(): array
    {
        return [
            '5057927' => 'Gundam 00',
            '5058202' => 'Gundam Build Divers',
            '5063053' => 'Gundam Wing',
            '5065618' => 'Gundam Wing',
            '5057404' => 'Gundam SEED',
            '5058788' => 'Gundam Build Fighters',
            '5064229' => 'Mobile Suit Gundam',
            '5060955' => 'Gundam 0080: War in the Pocket',
            '5059543' => 'Gundam Build Divers',
            '5064129' => 'Gundam Wing',
            '5066695' => 'Gundam 00',
            '5066699' => 'Mobile Suit Gundam: Iron-Blooded Orphans',
            '5057730' => 'Gundam Reconguista in G',
            '5063530' => 'Gundam SEED',
            '5057977' => 'Mobile Suit Gundam: Iron-Blooded Orphans',
            '5063508' => 'Gundam ZZ',
            '5061786' => 'Gundam Wing',
            '5067396' => 'Gundam SEED',
            '5058826' => 'Gundam Build Divers',
            '5059158' => 'Gundam 0080: War in the Pocket',
            '5060401' => 'Turn A Gundam',
            '5063507' => 'Gundam 0080: War in the Pocket',
            '5058930' => 'Gundam SEED',
            '5066303' => 'Gundam Build Fighters',
            '5060971' => 'Gundam ZZ',
            '5072030' => "Gundam Hathaway's Flash",
            '5073584' => 'Mobile Suit Gundam Narrative (UC)',
            '5062841' => 'Gundam Wing',
            '5061575' => 'The 08th MS Team',
            '5061545' => 'Mobile Suit Gundam',
            '5073585' => 'Gundam: Requiem for Vengeance',
            '5073583' => 'Mobile Suit Gundam Narrative (UC)',
            '5059233' => 'Gundam 00',
            '5058786' => 'Gundam Build Fighters',
            '5068838' => 'Gundam Build Divers',
            '5065725' => 'Gundam Build Divers',
            '5059250' => 'Gundam Unicorn',
            '5065021' => 'The Witch From Mercury',
            '5058929' => 'Gundam: The Origin',
            '5060453' => 'Mobile Suit Gundam',
            '5060430' => 'Getter Robo',
            '5059163' => 'Gundam 0083: Stardust Memory',
            '5072052' => 'After War Gundam X',
            '5066136' => 'Gundam Build Fighters',
            'MGH83803' => null,
            '5063523' => 'After War Gundam X',
            '5064115' => 'SD Gundam',
            '5058008' => 'Zeta Gundam',
            '5068682' => 'Mobile Suit Gundam GQuuuuuuX',
            '5057751' => 'Mobile Suit Victory Gundam',
            '5063083' => 'Gundam 00',
            '5065118' => 'SD Gundam',
            '5065096' => 'The Witch From Mercury',
            '5063355' => 'The Witch From Mercury',
            '5065016' => 'The Witch From Mercury',
            '5066701' => 'Gundam 0080: War in the Pocket',
            '5065020' => 'The Witch From Mercury',
            '5063347' => 'The Witch From Mercury',
            '5063341' => 'The Witch From Mercury',
            '5064114' => 'SD Gundam',
            '5066373' => 'Mobile Suit Crossbone Gundam',
        ];
    }

    /**
     * @return array<string, string>
     */
    private function skuProductLineOverrides(): array
    {
        return [
            '5072561' => '',
        ];
    }

    /**
     * @param  array<string, ModelKitSeriesPatchDTO>  $bySku
     */
    private function putPatch(array &$bySku, ModelKitSeriesPatchDTO $patch): void
    {
        $bySku[$patch->sku] = $patch;
    }

    private function modelKitQuery(?string $skuFilter): Builder
    {
        $query = Product::query()->where('department', 'model kits');
        if ($skuFilter !== null) {
            $query->where('sku', $skuFilter);
        }

        return $query;
    }

    private function normalizedSeriesValue(Product $product): ?string
    {
        $series = $product->series;
        if ($series === null) {
            return null;
        }
        $trimmed = trim((string) $series);

        return $trimmed === '' ? null : $trimmed;
    }

    private function patchChangesProduct(ModelKitSeriesPatchDTO $patch): bool
    {
        $product = Product::query()->where('sku', $patch->sku)->first();
        if ($product === null) {
            return false;
        }

        $beforeSeries = $this->normalizedSeriesValue($product);
        $seriesChanged = $beforeSeries !== $patch->series;

        $lineChanged = false;
        if ($patch->productLine !== null) {
            $beforeLine = trim((string) ($product->product_line ?? ''));
            $lineChanged = $beforeLine !== $patch->productLine;
        }

        return $seriesChanged || $lineChanged;
    }
}
