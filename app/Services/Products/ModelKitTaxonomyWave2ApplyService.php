<?php

declare(strict_types=1);

namespace App\Services\Products;

use App\Models\Product;
use App\Support\Products\AgentTestSkuGuard;
use App\Support\Products\ModelKitAccessoryKind;
use Illuminate\Support\Collection;

final class ModelKitTaxonomyWave2ApplyService
{
    /**
     * @return array{
     *   matched:int,
     *   changed:int,
     *   preview:array<int, array{sku:string, summary:string, fields:array<string, string|null>}>,
     *   push_skus:list<string>
     * }
     */
    public function apply(bool $apply, int $previewLimit = 80): array
    {
        $matched = 0;
        $changed = 0;
        $preview = [];
        $pushSkus = [];

        $products = Product::query()
            ->whereNull('archived_at')
            ->where('published_on_shopify', true)
            ->where(function ($q): void {
                $q->whereNull('type')
                    ->orWhere('type', '')
                    ->orWhereRaw('UPPER(TRIM(type)) IN ("OTHERS","OTHER")');
            })
            ->orderBy('sku')
            ->get();

        /** @var Collection<int, Product> $products */
        foreach ($products as $product) {
            $sku = (string) $product->sku;
            if (AgentTestSkuGuard::isAgentTestSku($sku, (string) $product->description)) {
                continue;
            }

            $patch = $this->resolvePatch($product);
            if ($patch === null) {
                continue;
            }

            $matched++;
            $summary = $patch['_summary'];
            unset($patch['_summary']);

            $needs = $this->patchDiffers($product, $patch);

            if (! $needs) {
                continue;
            }

            if (count($preview) < $previewLimit) {
                $preview[] = [
                    'sku' => $sku,
                    'summary' => $summary,
                    'fields' => $patch,
                ];
            }

            if ($apply) {
                $this->applyPatch($product, $patch);
                $product->save();
            }

            $changed++;
            $pushSkus[] = $sku;
        }

        return [
            'matched' => $matched,
            'changed' => $changed,
            'preview' => $preview,
            'push_skus' => $pushSkus,
        ];
    }

    /**
     * @param  array<string, string|null>  $patch
     */
    private function patchDiffers(Product $product, array $patch): bool
    {
        foreach ($this->effectivePatch($product, $patch) as $field => $value) {
            $current = $product->{$field};
            $currentNorm = $current === null ? null : trim((string) $current);
            $nextNorm = $value === null ? null : trim((string) $value);
            if ($currentNorm !== $nextNorm) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, string|null>  $patch
     */
    private function applyPatch(Product $product, array $patch): void
    {
        foreach ($this->effectivePatch($product, $patch) as $field => $value) {
            $product->{$field} = $value;
        }
    }

    /**
     * Null optional kit fields keep existing ERP values; accessories/misc may clear them.
     *
     * @param  array<string, string|null>  $patch
     * @return array<string, string|null>
     */
    private function effectivePatch(Product $product, array $patch): array
    {
        $department = strtolower(trim((string) ($patch['department'] ?? $product->department ?? '')));
        $clearsOptional = in_array($department, ['accessories', 'misc', 'figures'], true);
        $out = [];

        foreach ($patch as $field => $value) {
            if ($value !== null) {
                $out[$field] = $value;

                continue;
            }

            if ($field === 'accessory_kind' || $clearsOptional) {
                $out[$field] = null;
            }
        }

        return $out;
    }

    /**
     * @return array<string, string|null>|null
     */
    private function resolvePatch(Product $product): ?array
    {
        $sku = strtoupper(trim((string) $product->sku));
        $title = trim((string) $product->description);
        $upper = mb_strtoupper($title);

        if ($explicit = $this->explicitSkuPatch($sku, $title)) {
            return $explicit;
        }

        if (preg_match('/\bPETIT[- ]?BEARGGUY\b|\bPANDA.?GGUY\b|\bPETIT.?\'?GGUY\b/i', $title) === 1
            || preg_match('/^GBFT\b/', $upper) === 1
        ) {
            return $this->kitPatch(
                summary: 'HGPG → HGBF / HG / Build Fighters',
                type: 'HGBF',
                grade: 'HG',
                productLine: 'Gunpla',
                series: 'Gundam Build Fighters',
                franchise: 'Gundam',
                manufacturer: 'Bandai Spirits',
            );
        }

        if (str_contains($upper, 'CUSTOMIZE WEAPONS')
            || str_contains($upper, 'CUSTOMIZE EFFECT')
            || str_contains($upper, 'CUSTOMIZE SCENE')
        ) {
            $kind = str_contains($upper, 'SCENE')
                ? ModelKitAccessoryKind::SCENE_BASE
                : ModelKitAccessoryKind::OPTION_PARTS;

            return $this->accessoryPatch(
                summary: '30MM customize → accessories',
                type: '30MM',
                productLine: '30 Minutes Missions',
                accessoryKind: $kind,
                manufacturer: 'Bandai Spirits',
            );
        }

        if (str_contains($upper, 'WEAPON DISPLAY BASE')) {
            return $this->actionBasePatch(
                summary: 'Weapon Display Base → action-base',
                manufacturer: 'Bandai Spirits',
            );
        }

        if (str_contains($upper, 'GUNDAM ASSEMBLE')) {
            return $this->miscCatchAllPatch('Gundam Assemble → misc other-products');
        }

        if (preg_match('/\bFIGMA\b/i', $title) === 1) {
            return $this->figurePatch('figma → figures/misc', manufacturer: 'Good Smile Company');
        }

        if (str_contains($upper, 'S-FIRE') || str_contains($upper, 'HATSUNE MIKU') && str_contains($upper, 'FIGURE')) {
            return $this->figurePatch('Painted figure → figures/misc', manufacturer: 'S-FIRE');
        }

        if (str_contains($upper, 'PLUSH') || str_contains($upper, 'BLIND BOX') || str_contains($upper, 'LIFE DIARY') || str_contains($upper, 'PANDA ROLL')) {
            return $this->miscCatchAllPatch('Plush/blind-box → misc other-products');
        }

        if (str_contains($upper, 'THREEZERO') || str_contains($upper, 'DLX ') || str_starts_with($sku, '3Z')) {
            return $this->figurePatch('Preassembled figure → figures/misc', manufacturer: 'threezero');
        }

        if (str_contains($upper, 'V-THOR') || str_contains($upper, 'HEXA GEAR')) {
            return $this->kitPatch(
                summary: 'Hexa Gear (MOSHOWTOYS) → other-series',
                type: 'HEXA GEAR',
                grade: null,
                productLine: 'Hexa Gear',
                series: 'Hexa Gear',
                franchise: 'Hexa Gear',
                manufacturer: 'MOSHOWTOYS',
            );
        }

        if (str_contains($upper, 'TANKHEAD') || str_contains($upper, 'HEIKEGANI')) {
            return $this->kitPatch(
                summary: 'TANKHEAD → other-series',
                type: 'TANKHEAD',
                grade: null,
                productLine: 'TANKHEAD',
                series: 'TANKHEAD',
                franchise: 'TANKHEAD',
                manufacturer: 'Bellfine',
            );
        }

        if (str_contains($upper, 'ONE PIECE') || str_contains($upper, 'GRAND SHIP')) {
            return $this->kitPatch(
                summary: 'One Piece Grand Ship',
                type: 'ONE PIECE',
                grade: null,
                productLine: 'One Piece',
                series: 'One Piece',
                franchise: 'One Piece',
                manufacturer: 'Bandai Spirits',
            );
        }

        if (str_contains($upper, 'EUREKA SEVEN') || str_contains($upper, 'NIRVASH')) {
            return $this->kitPatch(
                summary: 'Eureka Seven kit',
                type: 'EUREKA',
                grade: null,
                productLine: 'Eureka Seven',
                series: 'Eureka Seven',
                franchise: 'Eureka Seven',
                manufacturer: 'Bandai Spirits',
            );
        }

        if (str_contains($upper, 'MODEROID')) {
            return $this->kitPatch(
                summary: 'MODEROID',
                type: 'MODEROID',
                grade: null,
                productLine: 'MODEROID',
                series: null,
                franchise: null,
                manufacturer: 'Good Smile Company',
            );
        }

        if (str_contains($upper, 'PLAMAX')) {
            return $this->kitPatch(
                summary: 'PLAMAX',
                type: 'PLAMAX',
                grade: null,
                productLine: 'PLAMAX',
                series: null,
                franchise: null,
                manufacturer: 'Max Factory',
            );
        }

        if (str_contains($upper, 'SNAA') || str_starts_with($sku, 'OVS-SNAA') || str_starts_with($sku, 'SNAA')) {
            return $this->kitPatch(
                summary: 'SNAA',
                type: 'SNAA',
                grade: null,
                productLine: 'SNAA',
                series: null,
                franchise: null,
                manufacturer: 'SNAA',
            );
        }

        if (str_contains($upper, 'BEST MECHA COLLECTION') || str_contains($upper, 'BMC ')) {
            return $this->kitPatch(
                summary: 'Best Mecha Collection → HG Gunpla',
                type: 'BMC',
                grade: 'HG',
                productLine: 'Gunpla',
                series: 'Mobile Suit Gundam',
                franchise: 'Gundam',
                manufacturer: 'Bandai Spirits',
            );
        }

        if (str_contains($upper, 'UCHG') || strtoupper((string) ($product->grade ?? '')) === 'UCHG') {
            return $this->kitPatch(
                summary: 'UCHG',
                type: 'UCHG',
                grade: 'UCHG',
                productLine: 'Gunpla',
                series: (string) ($product->series ?: 'Mobile Suit Gundam'),
                franchise: 'Gundam',
                manufacturer: 'Bandai Spirits',
            );
        }

        if (str_contains($upper, 'POKÉMON') || str_contains($upper, 'POKEMON') || str_contains($upper, 'PLAMO COLLECTION')) {
            return $this->kitPatch(
                summary: 'Pokémon Plamo',
                type: 'POKEMON',
                grade: 'Pokemon',
                productLine: 'Pokémon Plamo Collection',
                series: null,
                franchise: 'Pokémon',
                manufacturer: 'Bandai Spirits',
            );
        }

        if (preg_match('/\b30MF\b/', $upper) === 1) {
            $isOption = str_contains($upper, 'OPTION') || str_contains($upper, 'CLASS UP ARMOR');
            if ($isOption && ! str_contains($upper, 'CLASS UP')) {
                // keep kits with 30MF in title as kits; class up is still 30MF kit line
            }

            return $this->kitPatch(
                summary: '30MF',
                type: '30MF',
                grade: '30MF',
                productLine: '30 Minutes Fantasy',
                series: null,
                franchise: null,
                manufacturer: 'Bandai Spirits',
            );
        }

        if (preg_match('/\b30MS\b/', $upper) === 1) {
            $isOption = str_contains($upper, 'OPTION');
            if ($isOption) {
                return $this->accessoryPatch(
                    summary: '30MS option → accessories',
                    type: '30MS',
                    productLine: '30 Minutes Sisters',
                    accessoryKind: ModelKitAccessoryKind::OPTION_PARTS,
                    manufacturer: 'Bandai Spirits',
                );
            }

            return $this->kitPatch(
                summary: '30MS',
                type: '30MS',
                grade: '30MS',
                productLine: '30 Minutes Sisters',
                series: null,
                franchise: null,
                manufacturer: 'Bandai Spirits',
            );
        }

        if (preg_match('/\b30MM\b/', $upper) === 1) {
            $isOption = str_contains($upper, 'OPTION');
            if ($isOption) {
                return $this->accessoryPatch(
                    summary: '30MM option → accessories',
                    type: '30MM',
                    productLine: '30 Minutes Missions',
                    accessoryKind: ModelKitAccessoryKind::OPTION_PARTS,
                    manufacturer: 'Bandai Spirits',
                );
            }

            return $this->kitPatch(
                summary: '30MM',
                type: '30MM',
                grade: '30MM',
                productLine: '30 Minutes Missions',
                series: null,
                franchise: null,
                manufacturer: 'Bandai Spirits',
            );
        }

        if (preg_match('/\bFULL MECHANICS\b/', $upper) === 1 || preg_match('/\bFM\b/', $upper) === 1 && str_contains($upper, '1/100')) {
            return $this->kitPatch(
                summary: 'Full Mechanics',
                type: 'FM',
                grade: 'Full Mechanics',
                productLine: 'Gunpla',
                series: null,
                franchise: 'Gundam',
                manufacturer: 'Bandai Spirits',
            );
        }

        if (preg_match('/\bRG\b/', $upper) === 1 && str_contains($upper, '1/144')) {
            return $this->kitPatch(
                summary: 'RG',
                type: 'RG',
                grade: 'RG',
                productLine: 'Gunpla',
                series: null,
                franchise: 'Gundam',
                manufacturer: 'Bandai Spirits',
            );
        }

        if (preg_match('/\bHG(?:UC|AC|CE|IBO|BF|BD)?\b/', $upper) === 1 || preg_match('/^HG\s/', $upper) === 1) {
            $type = 'HG';
            if (str_contains($upper, 'HGUC')) {
                $type = 'HGUC';
            } elseif (str_contains($upper, 'HGBF')) {
                $type = 'HGBF';
            } elseif (str_contains($upper, 'HGIBO') || str_contains($upper, 'IBO')) {
                $type = 'HGIBO';
            } elseif (str_contains($upper, 'HGCE') || str_contains($upper, 'SEED')) {
                $type = 'HGCE';
            }

            return $this->kitPatch(
                summary: 'HG from title',
                type: $type,
                grade: 'HG',
                productLine: 'Gunpla',
                series: null,
                franchise: 'Gundam',
                manufacturer: 'Bandai Spirits',
            );
        }

        if (str_starts_with($sku, 'KOTO-') || strtoupper((string) ($product->manufacturer ?? '')) === 'KOTOBUKIYA') {
            $isEva = str_contains($upper, 'EVANGELION') || str_contains($upper, 'EVA ');

            return $this->kitPatch(
                summary: $isEva ? 'Kotobukiya Evangelion' : 'Kotobukiya',
                type: 'KOTOBUKIYA',
                grade: 'Kotobukiya',
                productLine: $isEva ? 'Evangelion' : 'Kotobukiya',
                series: $isEva ? 'Evangelion' : null,
                franchise: $isEva ? 'Evangelion' : null,
                manufacturer: 'Kotobukiya',
            );
        }

        // Generic empty/Others model kit: at least clear bogus Others type so grade:others stops.
        if (strtolower(trim((string) ($product->main_type ?? ''))) === 'model kit') {
            return [
                '_summary' => 'Clear Others type (keep model kit)',
                'type' => null,
                'main_type' => 'model kit',
                'department' => $product->department ?: 'model kits',
            ];
        }

        return null;
    }

    /**
     * @return array<string, string|null>|null
     */
    private function explicitSkuPatch(string $sku, string $title): ?array
    {
        return match ($sku) {
            '5074319' => $this->miscCatchAllPatch('Gundam Assemble ST01 → misc'),
            '4582733469805' => $this->figurePatch('S-FIRE Miku figure → figures', manufacturer: 'S-FIRE'),
            'M07058' => $this->figurePatch('figma 2B → figures', manufacturer: 'Good Smile Company'),
            '52T09258' => $this->miscCatchAllPatch('Puppy Goji blind box → misc'),
            '52T01536' => $this->miscCatchAllPatch('Panda Roll plush → misc'),
            '3Z01640W0' => $this->figurePatch('threezero DLX → figures', manufacturer: 'threezero'),
            'LULU1170', 'TZA12114' => $this->miscCatchAllPatch('LuLu plush/blind box → misc'),
            default => null,
        };
    }

    /**
     * @return array<string, string|null>
     */
    private function kitPatch(
        string $summary,
        ?string $type,
        ?string $grade,
        ?string $productLine,
        ?string $series,
        ?string $franchise,
        ?string $manufacturer,
    ): array {
        return [
            '_summary' => $summary,
            'type' => $type,
            'main_type' => 'model kit',
            'department' => 'model kits',
            'grade' => $grade,
            'product_line' => $productLine,
            'series' => $series,
            'franchise' => $franchise,
            'manufacturer' => $manufacturer,
            'accessory_kind' => null,
        ];
    }

    /**
     * @return array<string, string|null>
     */
    private function accessoryPatch(
        string $summary,
        string $type,
        string $productLine,
        string $accessoryKind,
        ?string $manufacturer,
    ): array {
        return [
            '_summary' => $summary,
            'type' => $type,
            'main_type' => 'model kit',
            'department' => 'accessories',
            'grade' => null,
            'product_line' => $productLine,
            'series' => null,
            'franchise' => null,
            'manufacturer' => $manufacturer,
            'accessory_kind' => $accessoryKind,
        ];
    }

    /**
     * @return array<string, string|null>
     */
    private function actionBasePatch(string $summary, ?string $manufacturer): array
    {
        return [
            '_summary' => $summary,
            'type' => 'ACTION BASE',
            'main_type' => 'misc',
            'department' => 'accessories',
            'grade' => null,
            'product_line' => 'Action Base',
            'series' => null,
            'franchise' => null,
            'manufacturer' => $manufacturer,
            'accessory_kind' => ModelKitAccessoryKind::DISPLAY_STAND,
        ];
    }

    /**
     * @return array<string, string|null>
     */
    private function miscCatchAllPatch(string $summary): array
    {
        return [
            '_summary' => $summary,
            'type' => 'OTHER',
            'main_type' => 'misc',
            'department' => 'misc',
            'grade' => null,
            'product_line' => null,
            'series' => null,
            'franchise' => null,
            'accessory_kind' => null,
        ];
    }

    /**
     * @return array<string, string|null>
     */
    private function figurePatch(string $summary, ?string $manufacturer): array
    {
        return [
            '_summary' => $summary,
            'type' => 'FIGURE',
            'main_type' => 'misc',
            'department' => 'figures',
            'grade' => null,
            'product_line' => null,
            'series' => null,
            'franchise' => null,
            'manufacturer' => $manufacturer,
            'accessory_kind' => null,
        ];
    }
}
