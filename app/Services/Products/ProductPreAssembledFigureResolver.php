<?php

declare(strict_types=1);

namespace App\Services\Products;

use App\Models\Product;
use App\Support\Products\ModelKitSeriesCatalog;

final class ProductPreAssembledFigureResolver
{
    /**
     * @return array{
     *     is_figure: bool,
     *     manufacturer: string|null,
     *     franchise: string|null,
     *     product_line: string|null,
     *     series: string|null,
     *     scale: string|null
     * }
     */
    public function resolve(Product $product, string $searchableText): array
    {
        $empty = [
            'is_figure' => false,
            'manufacturer' => null,
            'franchise' => null,
            'product_line' => null,
            'series' => null,
            'scale' => null,
        ];

        $sku = mb_strtoupper(trim((string) $product->sku));
        $known = $this->knownFigure($sku);
        if ($known !== null) {
            return $known;
        }

        if (! $this->isPreAssembledFigure($searchableText, $sku)) {
            return $empty;
        }

        return [
            'is_figure' => true,
            'manufacturer' => 'CCS Toys',
            'franchise' => $this->franchise($searchableText),
            'product_line' => 'CCS Toys',
            'series' => null,
            'scale' => $this->scale($searchableText),
        ];
    }

    /**
     * @return array{
     *     is_figure: true,
     *     manufacturer: string,
     *     franchise: string,
     *     product_line: string,
     *     series: string,
     *     scale: string
     * }|null
     */
    private function knownFigure(string $sku): ?array
    {
        return match ($sku) {
            'BAS68790' => $this->knownFigureValues(
                'Tamashii Nations',
                'Metal Robot Spirits',
                "Char's Counterattack",
            ),
            'BAS73998' => $this->knownFigureValues(
                'Tamashii Nations',
                'ABSOLUTE ACT',
                'Gundam SEED',
            ),
            'MGH83803' => $this->knownFigureValues(
                'MegaHouse',
                'Cosmo Fleet Special',
                'Gundam Unicorn',
            ),
            default => null,
        };
    }

    /**
     * @return array{
     *     is_figure: true,
     *     manufacturer: string,
     *     franchise: string,
     *     product_line: string,
     *     series: string,
     *     scale: string
     * }
     */
    private function knownFigureValues(string $manufacturer, string $productLine, string $series): array
    {
        return [
            'is_figure' => true,
            'manufacturer' => $manufacturer,
            'franchise' => 'Gundam',
            'product_line' => $productLine,
            'series' => $series,
            'scale' => 'non-scale',
        ];
    }

    private function isPreAssembledFigure(string $text, string $sku): bool
    {
        if (str_starts_with($sku, 'CCS')) {
            return true;
        }

        return preg_match('/\bCCS (?:TOYS|EVANGELION)\b/', $text) === 1;
    }

    private function franchise(string $text): ?string
    {
        return match (true) {
            ModelKitSeriesCatalog::textLooksLikeEvangelion($text) => 'Evangelion',
            str_contains($text, 'GETTER') => 'Getter Robo',
            default => null,
        };
    }

    private function scale(string $text): ?string
    {
        if (preg_match('/\b1\/(6|7|8|9|10|12|144)\b/', $text, $match) === 1) {
            return '1/'.$match[1];
        }

        return 'non-scale';
    }
}
