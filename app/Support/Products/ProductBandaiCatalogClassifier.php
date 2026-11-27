<?php

declare(strict_types=1);

namespace App\Support\Products;

use App\Models\Product;

/**
 * Bandai catalog hints for ERP taxonomy (manufacturer / department).
 * Vendor (supplier) is never inferred here.
 *
 * @phpstan-type BandaiHint array{
 *     kind: 'model_kit'|'action_base'|'tcg'|'skip_assemble',
 *     department: string|null,
 *     manufacturer: string,
 *     accessory_kind: string|null,
 *     product_line: string|null
 * }
 */
final class ProductBandaiCatalogClassifier
{
    public const string MANUFACTURER = 'Bandai Spirits';

    public const string DEPARTMENT_TCG = 'tcg';

    /**
     * @return BandaiHint|null
     */
    public function classify(Product $product): ?array
    {
        $title = trim((string) ($product->description ?? ''));
        $sku = trim((string) ($product->sku ?? ''));
        $text = mb_strtoupper($title.' '.$sku);

        if ($this->isExcludedNonBandai($text, $sku)) {
            return null;
        }

        if ($this->isGundamAssemble($text)) {
            return [
                'kind' => 'skip_assemble',
                'department' => null,
                'manufacturer' => self::MANUFACTURER,
                'accessory_kind' => null,
                'product_line' => null,
            ];
        }

        if ($this->isGundamCardGame($text, $sku)) {
            return [
                'kind' => 'tcg',
                'department' => self::DEPARTMENT_TCG,
                'manufacturer' => self::MANUFACTURER,
                'accessory_kind' => null,
                'product_line' => 'Gundam Card Game',
            ];
        }

        if ($this->isActionBase($text)) {
            return [
                'kind' => 'action_base',
                'department' => 'accessories',
                'manufacturer' => self::MANUFACTURER,
                'accessory_kind' => ModelKitAccessoryKind::DISPLAY_STAND,
                'product_line' => 'Action Base',
            ];
        }

        if ($this->isThirtyMinutesLabel($text)) {
            $line = match (true) {
                (bool) preg_match('/\b30MS\b|30 MINUTES SISTERS/', $text) => '30 Minutes Sisters',
                (bool) preg_match('/\b30MF\b|30 MINUTES FANTASY/', $text) => '30 Minutes Fantasy',
                default => '30 Minutes Missions',
            };

            return [
                'kind' => 'model_kit',
                'department' => 'model kits',
                'manufacturer' => self::MANUFACTURER,
                'accessory_kind' => null,
                'product_line' => $line,
            ];
        }

        if ($this->isPokemonModelKit($text)) {
            return [
                'kind' => 'model_kit',
                'department' => 'model kits',
                'manufacturer' => self::MANUFACTURER,
                'accessory_kind' => null,
                'product_line' => 'Pokémon Plamo Collection',
            ];
        }

        if ($this->isGunplaOrBandaiGradeKit($text, $sku)) {
            return [
                'kind' => 'model_kit',
                'department' => 'model kits',
                'manufacturer' => self::MANUFACTURER,
                'accessory_kind' => null,
                'product_line' => 'Gunpla',
            ];
        }

        return null;
    }

    public function isGundamAssemble(string $text): bool
    {
        return preg_match('/\bGUNDAM ASSEMBLE\b/', $text) === 1;
    }

    public function isGundamCardGame(string $text, string $sku): bool
    {
        if (str_starts_with(mb_strtoupper($sku), 'GN-BJP')) {
            return true;
        }

        return preg_match('/\bGUNDAM CG\b|\bGUNDAM CARD GAME\b/', $text) === 1;
    }

    private function isExcludedNonBandai(string $text, string $sku): bool
    {
        $skuUpper = mb_strtoupper($sku);

        if (str_starts_with($skuUpper, 'WD-') || preg_match('/\bWATER DECAL\b/', $text) === 1) {
            return true;
        }
        if (str_starts_with($skuUpper, 'CCS') || preg_match('/\bMORTAL MIND\b|\bCCS TOYS\b/', $text) === 1) {
            return true;
        }
        if (str_starts_with($skuUpper, 'OVS-DLK-') || preg_match('/\bDLK HOBBY\b/', $text) === 1) {
            return true;
        }
        if (str_starts_with($skuUpper, 'GAS') || preg_match('/\bHYPER BODY\b/', $text) === 1) {
            return true;
        }
        if (preg_match('/\bLULU THE PIGGY\b/', $text) === 1 || str_starts_with($skuUpper, 'LULU') || str_starts_with($skuUpper, 'TZA')) {
            return true;
        }
        if (preg_match('/\bSTICKER\b/', $text) === 1 && ! preg_match('/\bGUNPLA\b|\bHG\b|\bMG\b/', $text)) {
            return true;
        }
        if (preg_match('/\bMTG\b|MAGIC:? THE GATHERING/', $text) === 1 && ! $this->isGundamCardGame($text, $sku)) {
            return true;
        }

        return false;
    }

    private function isActionBase(string $text): bool
    {
        return preg_match('/\bACTION BASE\b/', $text) === 1;
    }

    private function isThirtyMinutesLabel(string $text): bool
    {
        return preg_match('/\b30M[MSF]\b|30 MINUTES (?:MISSIONS|SISTERS|FANTASY)/', $text) === 1;
    }

    private function isPokemonModelKit(string $text): bool
    {
        return preg_match('/POK[EÉ]MON MODEL KIT|POKEMON MODEL KIT|POKÉMON MODEL KIT/u', $text) === 1
            || preg_match('/\bPOKEMON PLAMO\b|\bPOKÉMON PLAMO\b/u', $text) === 1;
    }

    private function isGunplaOrBandaiGradeKit(string $text, string $sku): bool
    {
        if ($this->isGundamAssemble($text) || $this->isGundamCardGame($text, $sku)) {
            return false;
        }

        if (preg_match('/\b(?:ROGUE ORBIT|XARX-ZERO|GRUNGUST|OPTION PARTS SET GUNPLA|OPTION PARTS SET QUICK)\b/', $text) === 1) {
            return true;
        }

        // Classic Bandai 1/100 F91-era / Neo Gundam SKUs without grade prefix in title
        if (preg_match('/^51841(05|06|07|08|09|10|11|25)$/', $sku) === 1) {
            return true;
        }

        return str_contains($text, 'GUNDAM')
            || preg_match('/\bFULL\s+MECHANICS\b/', $text) === 1
            || preg_match('/\b(?:HGUC|HGTB|HGCE|HGAC|HGAW|HGFC|HGBF|HGBD|HGIBO|MGEX|MGSD|SDW|SDBF|UCHG)\b/', $text) === 1
            || preg_match('/\b(?:HG|MG|RG|PG|EG|FM|RE|SD)\s+(?:1\s*\/\s*\d+|[#0-9])/', $text) === 1
            || preg_match('/\b(?:HG|MG|RG|PG|EG|FM|RE|SD)\b/', $text) === 1
            || preg_match('/\bPG UNLEASHED\b/', $text) === 1
            || preg_match('/\bFIGURE-?RISE\b/', $text) === 1
            || preg_match('/\bENTRY GRADE\b/', $text) === 1;
    }
}
