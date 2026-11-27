<?php

declare(strict_types=1);

namespace App\Services\Products;

use App\DTOs\Products\ProductTaxonomyProposalDTO;
use App\Models\Product;
use App\Support\Products\ModelKitSeriesCatalog;
use App\Support\Products\ProductBandaiCatalogClassifier;
use App\Support\Products\ProductGradeResolver;
use App\Support\Products\ProductGunplaMgClassificationResolver;
use App\Support\Products\ProductManufacturerNormalizer;
use App\Support\Products\ProductModelKitSeriesResolver;
use App\Support\Products\Storefront\CuttingProductResolver;
use App\Support\Products\Storefront\DecalProductResolver;
use App\Support\Products\Storefront\MarkerProductResolver;
use App\Support\Products\Storefront\PaintProductResolver;

final class ProductTaxonomyDerivationService
{
    /** @var array<string, string> */
    private const GUNPLA_SUBLINES = [
        'HGUC' => 'HGUC',
        'HGTB' => 'HGTB',
        'HGCE' => 'HGCE',
        'HGAC' => 'HGAC',
        'HGAW' => 'HGAW',
        'HGFC' => 'HGFC',
        'HGBF' => 'HGBF',
        'HGBD' => 'HGBD',
        'HGIBO' => 'HGIBO',
        'ORPHANS HG' => 'HGIBO',
        'VER.KA' => 'Ver.Ka',
        'VER KA' => 'Ver.Ka',
        'MGEX' => 'MGEX',
        'MGSD' => 'MGSD',
        'EX-STANDARD' => 'EX-Standard',
        'SDW' => 'SDW',
        'SDBF' => 'SDBF',
        'BB' => 'BB Senshi',
        'G GENERATION' => 'G Generation',
        'BUILD FIGHTERS' => 'Build Fighters',
        'BUILD DIVERS' => 'Build Divers',
    ];

    public function __construct(
        private readonly ProductGradeResolver $gradeResolver,
        private readonly DecalProductResolver $decalResolver,
        private readonly CuttingProductResolver $cuttingResolver,
        private readonly MarkerProductResolver $markerResolver,
        private readonly PaintProductResolver $paintResolver,
        private readonly ProductWorkshopTaxonomyResolver $workshopResolver,
        private readonly ProductModelKitAccessoryResolver $accessoryResolver,
        private readonly ProductMerchandiseTaxonomyResolver $merchandiseResolver,
        private readonly ProductPreAssembledFigureResolver $figureResolver,
        private readonly ProductDspiaePaintAccessoryResolver $dspiaePaintAccessoryResolver,
        private readonly ProductGunplaMgClassificationResolver $mgClassification,
        private readonly ProductModelKitSeriesResolver $seriesResolver,
        private readonly ProductGunplaKunTaxonomyResolver $gunplaKunResolver,
        private readonly ProductBandaiCatalogClassifier $bandaiCatalog,
    ) {}

    public function derive(Product $product): ProductTaxonomyProposalDTO
    {
        $text = $this->searchableText($product);

        $bandaiHint = $this->bandaiCatalog->classify($product);
        if ($bandaiHint !== null && $bandaiHint['kind'] === 'tcg') {
            return $this->deriveBandaiTcg($product, $bandaiHint);
        }

        $merchandise = $this->merchandiseResolver->resolve($product, $text);
        if ($merchandise['is_merchandise']) {
            return $this->deriveMerchandise($product, $merchandise);
        }

        $gunplaKun = $this->gunplaKunResolver->resolve($product, $text);
        if ($gunplaKun['is_gunpla_kun']) {
            return $this->deriveGunplaKun($product, $gunplaKun);
        }

        $accessory = $this->accessoryResolver->resolve($product, $text);
        if ($accessory['accessory_kind'] !== null) {
            return $this->deriveAccessory($product, $text, $accessory);
        }

        if ($this->isGundamArtifactKit($product, $text)) {
            return $this->deriveGundamArtifactKit($product, $text);
        }

        $figure = $this->figureResolver->resolve($product, $text);
        if ($figure['is_figure']) {
            return $this->deriveFigure($product, $figure);
        }

        $paintAccessory = $this->dspiaePaintAccessoryResolver->resolve($product, $text);
        if ($paintAccessory['is_paint_accessory']) {
            return $this->deriveDspiaePaintAccessory($product, $paintAccessory);
        }

        $productLine = $this->productLine($product, $text);
        $department = $this->department($product, $text, $productLine);
        $kitTaxonomy = $department === 'model kits';
        if (! $kitTaxonomy && ! in_array($productLine, [
            'Mr. Color',
            'Stedi Model Color',
            'Stedi Panel Liners',
            'Stedi Markers',
            'Dspiae Markers',
            'Water Decals',
            'Decal Softeners',
        ], true)) {
            $productLine = null;
        }
        $franchise = $kitTaxonomy ? $this->franchise($product, $text, $productLine) : null;
        $manufacturer = $this->manufacturer($product, $text, $productLine);
        if ($this->decalResolver->belongsToDecalsDepartment($product)) {
            $manufacturer = $this->decalManufacturer($product) ?? $manufacturer;
        }
        if ($this->markerResolver->belongsToMarkersDepartment($product)) {
            $manufacturer = $this->markerManufacturer($product) ?? $manufacturer;
        }
        if ($this->paintResolver->belongsToPaintsDepartment($product) && $manufacturer === null) {
            $manufacturer = $this->paintManufacturer($product, $text);
        }
        $subline = $kitTaxonomy ? $this->subline($product, $text, $productLine) : null;
        $grade = $kitTaxonomy ? $this->deriveModelKitGrade($product, $text, $productLine) : null;
        $series = $kitTaxonomy ? $this->seriesResolver->resolve($product, $text) : null;
        $scale = $kitTaxonomy ? $this->scale($product, $text, $productLine) : null;
        $confidence = $this->confidence($product, $department, $productLine, $manufacturer);
        $values = compact(
            'department',
            'manufacturer',
            'franchise',
            'productLine',
            'subline',
            'grade',
            'series',
            'scale',
        );
        $values['product_line'] = $values['productLine'];
        unset($values['productLine']);

        $workshop = $this->workshopResolver->resolve($product);
        $values['workshop_shelf'] = $workshop['workshop_shelf'];
        $values['workshop_facets'] = $workshop['workshop_facets'];
        if (! $kitTaxonomy && $workshop['canonical_department'] !== null) {
            if (in_array($department, [null, 'supplies', 'tools', 'paints', 'misc'], true)) {
                $department = $workshop['canonical_department'];
                $values['department'] = $department;
            }
        }
        $values['accessory_kind'] = null;
        if ($workshop['workshop_shelf'] !== null) {
            $confidence = max($confidence, 88);
        }

        return new ProductTaxonomyProposalDTO(
            values: $values,
            evidence: $this->evidence($values, $confidence, $product),
            overallConfidence: $confidence,
            notes: $this->notes($product, $department, $productLine),
        );
    }

    /**
     * @param  array{
     *     is_gunpla_kun: bool,
     *     manufacturer: string|null,
     *     franchise: string|null,
     *     scale: string|null
     * } $gunplaKun
     */
    private function deriveGunplaKun(Product $product, array $gunplaKun): ProductTaxonomyProposalDTO
    {
        $values = [
            'department' => 'model kits',
            'manufacturer' => $gunplaKun['manufacturer'],
            'franchise' => $gunplaKun['franchise'],
            'product_line' => 'Gunpla-kun',
            'subline' => 'Gunpla-kun',
            'grade' => 'SD',
            'series' => null,
            'scale' => $gunplaKun['scale'],
            'workshop_shelf' => null,
            'workshop_facets' => [],
            'accessory_kind' => null,
        ];

        return new ProductTaxonomyProposalDTO(
            values: $values,
            evidence: $this->evidence($values, 92, $product),
            overallConfidence: 92,
            notes: ['Gunpla-kun / Zakupla-kun SD mascot kits — storefront shelf sd-gunpla-kun (mk:subline:gunpla_kun).'],
        );
    }

    /**
     * @param  array{
     *     accessory_kind: string,
     *     product_line: string|null,
     *     scale: string|null,
     *     franchise: string|null,
     *     manufacturer: string|null
     * } $accessory
     */
    private function deriveAccessory(Product $product, string $text, array $accessory): ProductTaxonomyProposalDTO
    {
        $manufacturer = $accessory['manufacturer']
            ?? $this->manufacturer($product, $text, $accessory['product_line']);
        $values = [
            'department' => 'accessories',
            'manufacturer' => $manufacturer,
            'franchise' => $accessory['franchise'],
            'product_line' => $accessory['product_line'],
            'subline' => null,
            'grade' => null,
            'series' => null,
            'scale' => $accessory['scale'],
            'workshop_shelf' => null,
            'workshop_facets' => [],
            'accessory_kind' => $accessory['accessory_kind'],
        ];
        $confidence = $manufacturer !== null && $accessory['product_line'] !== null ? 90 : 88;

        return new ProductTaxonomyProposalDTO(
            values: $values,
            evidence: $this->evidence($values, $confidence, $product),
            overallConfidence: $confidence,
            notes: [],
        );
    }

    private function isGundamArtifactKit(Product $product, string $text): bool
    {
        $sku = mb_strtoupper(trim((string) $product->sku));

        return $sku === 'BAN92600' || preg_match('/\bGUNDAM ARTIFACT\b/', $text) === 1;
    }

    /**
     * @param  array{
     *     kind: string,
     *     department: string|null,
     *     manufacturer: string,
     *     accessory_kind: string|null,
     *     product_line: string|null
     * }  $hint
     */
    private function deriveBandaiTcg(Product $product, array $hint): ProductTaxonomyProposalDTO
    {
        $values = [
            'department' => $hint['department'] ?? ProductBandaiCatalogClassifier::DEPARTMENT_TCG,
            'manufacturer' => $hint['manufacturer'],
            'franchise' => 'Gundam',
            'product_line' => $hint['product_line'],
            'subline' => null,
            'grade' => null,
            'series' => null,
            'scale' => null,
            'workshop_shelf' => null,
            'workshop_facets' => null,
            'accessory_kind' => null,
        ];

        return new ProductTaxonomyProposalDTO(
            values: $values,
            evidence: $this->evidence($values, 92, $product),
            overallConfidence: 92,
            notes: ['Bandai Gundam Card Game → department tcg; vendor (supplier) unchanged.'],
        );
    }

    private function deriveGundamArtifactKit(Product $product, string $text): ProductTaxonomyProposalDTO
    {
        $values = [
            'department' => 'model kits',
            'manufacturer' => 'Bandai Spirits',
            'franchise' => 'Gundam',
            'product_line' => 'Gundam Artifact',
            'subline' => null,
            'grade' => null,
            'series' => null,
            'scale' => $this->scale($product, $text, 'Gundam Artifact'),
            'workshop_shelf' => null,
            'workshop_facets' => [],
            'accessory_kind' => null,
        ];

        return new ProductTaxonomyProposalDTO(
            values: $values,
            evidence: $this->evidence($values, 88, $product),
            overallConfidence: 88,
            notes: ['Gundam Artifact miniature kit line; not finished figure or No Grade Gunpla.'],
        );
    }

    /**
     * @param  array{
     *     is_figure: bool,
     *     manufacturer: string|null,
     *     franchise: string|null,
     *     product_line: string|null,
     *     series: string|null,
     *     scale: string|null
     * } $figure
     */
    private function deriveFigure(Product $product, array $figure): ProductTaxonomyProposalDTO
    {
        $values = [
            'department' => 'figures',
            'manufacturer' => $figure['manufacturer'],
            'franchise' => $figure['franchise'],
            'product_line' => $figure['product_line'],
            'subline' => null,
            'grade' => null,
            'series' => $figure['series'],
            'scale' => $figure['scale'],
            'workshop_shelf' => null,
            'workshop_facets' => [],
            'accessory_kind' => null,
        ];
        $confidence = $figure['manufacturer'] !== null ? 88 : 80;

        return new ProductTaxonomyProposalDTO(
            values: $values,
            evidence: $this->evidence($values, $confidence, $product),
            overallConfidence: $confidence,
            notes: ['Pre-assembled figure; no assembly required.'],
        );
    }

    /**
     * @param  array{is_paint_accessory: bool, label: string|null}  $paintAccessory
     */
    private function deriveDspiaePaintAccessory(Product $product, array $paintAccessory): ProductTaxonomyProposalDTO
    {
        $values = [
            'department' => 'supplies',
            'manufacturer' => 'Dspiae',
            'franchise' => null,
            'product_line' => null,
            'subline' => null,
            'grade' => null,
            'series' => null,
            'scale' => null,
            'workshop_shelf' => 'Paints',
            'workshop_facets' => ['paint_accessory' => 'mixing_paper'],
            'accessory_kind' => null,
        ];
        $confidence = 90;

        return new ProductTaxonomyProposalDTO(
            values: $values,
            evidence: $this->evidence($values, $confidence, $product),
            overallConfidence: $confidence,
            notes: array_filter([$paintAccessory['label']]),
        );
    }

    /**
     * @param  array{
     *     is_merchandise: bool,
     *     product_line: string|null,
     *     franchise: string|null,
     *     manufacturer: string|null
     * } $merchandise
     */
    private function deriveMerchandise(Product $product, array $merchandise): ProductTaxonomyProposalDTO
    {
        $values = [
            'department' => 'misc',
            'manufacturer' => $merchandise['manufacturer'],
            'franchise' => $merchandise['franchise'],
            'product_line' => $merchandise['product_line'],
            'subline' => null,
            'grade' => null,
            'series' => null,
            'scale' => null,
            'workshop_shelf' => null,
            'workshop_facets' => [],
            'accessory_kind' => null,
        ];
        $confidence = $merchandise['manufacturer'] !== null ? 85 : 80;

        return new ProductTaxonomyProposalDTO(
            values: $values,
            evidence: $this->evidence($values, $confidence, $product),
            overallConfidence: $confidence,
            notes: ['Storefront Miscellaneous / keychains shelf; not a model kit.'],
        );
    }

    /**
     * @return array<int, string>
     */
    private function notes(Product $product, ?string $department, ?string $productLine): array
    {
        $notes = [];
        if ($department === 'misc' && str_contains($this->searchableText($product), 'ACTION BASE')) {
            $notes[] = 'Action base should use accessories department; re-run research refresh.';
        }
        if ($department === 'misc' && $this->looksLikeWorkshopSupply($product)) {
            $notes[] = 'Title or SKU suggests tools/supplies; verify department manually.';
        }
        if ($productLine === null && $this->markerResolver->belongsToMarkersDepartment($product)) {
            $notes[] = 'Marker product detected from SKU/title; confirm product line.';
        }

        return $notes;
    }

    private function looksLikeWorkshopSupply(Product $product): bool
    {
        $text = $this->searchableText($product);

        return str_contains($text, 'STEDI')
            || str_contains($text, 'DSPIAE')
            || preg_match('/\bMARKERS?\b/', $text) === 1
            || preg_match('/\b(?:MK|MKF|MKM|DMM|MA|MS)-/', $text) === 1;
    }

    private function searchableText(Product $product): string
    {
        return mb_strtoupper(implode(' ', array_filter([
            $product->sku,
            $product->description,
            $product->type,
            $product->brand,
            $product->vendor,
        ], static fn (mixed $value): bool => is_string($value) && trim($value) !== '')));
    }

    private function isPanelLinerProduct(Product $product, string $text): bool
    {
        $sku = mb_strtoupper(trim((string) $product->sku));
        if (preg_match('/^MP-0[12]/', $sku) === 1) {
            return false;
        }

        if ($this->paintResolver->resolveProduct($product) === 'panel-line') {
            return true;
        }

        $type = mb_strtoupper(trim((string) $product->type));
        if ($type === 'PANEL LINER') {
            return true;
        }

        return str_contains($text, 'PANEL LINER')
            || preg_match('/\bMP-(?:1[3-9]|2\d)\b/', $text) === 1;
    }

    private function department(Product $product, string $text, ?string $productLine): ?string
    {
        $sku = mb_strtoupper(trim((string) $product->sku));
        if (in_array($sku, ['MG-01', 'MG-02', 'ETC-01', 'ETC-02'], true)) {
            return 'supplies';
        }
        if (mb_strtoupper(trim((string) $product->type)) === 'BRUSHES' || $sku === 'MS-132') {
            return 'tools';
        }
        if (preg_match('/^MP-0[12]/', $sku) === 1) {
            return 'tools';
        }
        if (mb_strtoupper(trim((string) $product->type)) === 'AIRBRUSH' || preg_match('/^GHAD-/', $sku) === 1) {
            return 'tools';
        }
        if (mb_strtoupper(trim((string) $product->type)) === 'SANDING'
            || preg_match('/^MS-K\d+$/', $sku) === 1
            || preg_match('/^MS-(?:4[0-6]|D\d|D15|D20|D2|D4)$/', $sku) === 1
            || in_array($sku, ['MS-40', 'PT-MPS', 'TZ-01'], true)
        ) {
            return 'tools';
        }

        if ($this->paintResolver->belongsToPaintsDepartment($product)
            || $productLine === 'Stedi Panel Liners'
            || $this->isPanelLinerProduct($product, $text)
            || preg_match('/\b(SUPER CLEAR|SURFACER|MR COLOR|MR\. COLOR)\b/', $text) === 1
        ) {
            return 'paints';
        }
        if (preg_match('/\bCUTTING MAT\b/', $text) === 1) {
            return 'tools';
        }
        if ($this->cuttingResolver->resolveCategory($product) !== null
            || preg_match('/\b(?:SCRAPER|GAP SCRAPER)\b/', $text) === 1
        ) {
            return 'tools';
        }
        if ($this->markerResolver->belongsToMarkersDepartment($product)
            || $productLine === 'Stedi Markers'
            || $productLine === 'Dspiae Markers'
            || preg_match('/\bDMM-\d/', $text) === 1
            || preg_match('/\b(?:MK|MKF|MKM)-\d/', $text) === 1
            || mb_strtoupper(trim((string) $product->type)) === 'MARKERS'
            || preg_match('/\bMARKERS?\b/', $text) === 1
        ) {
            return 'supplies';
        }
        if ($this->decalResolver->belongsToDecalsDepartment($product)) {
            return 'supplies';
        }
        if (preg_match('/\b(?:CCS TOYS|CCS EVANGELION)\b/', $text) === 1) {
            return 'figures';
        }
        if ($this->isModelKitProductLine($productLine) || $this->isModelKitLegacyType($product->main_type)) {
            return 'model kits';
        }

        $bandaiHint = $this->bandaiCatalog->classify($product);
        if ($bandaiHint !== null && $bandaiHint['kind'] === 'model_kit') {
            return 'model kits';
        }
        if ($bandaiHint !== null && $bandaiHint['kind'] === 'tcg') {
            return ProductBandaiCatalogClassifier::DEPARTMENT_TCG;
        }

        return $this->normalizedLegacyDepartment($product);
    }

    private function normalizedLegacyDepartment(Product $product): ?string
    {
        $legacy = mb_strtolower(trim((string) $product->main_type));
        $type = mb_strtoupper(trim((string) $product->type));

        if ($type === 'PAINT' || $this->paintResolver->belongsToPaintsDepartment($product)) {
            return 'paints';
        }
        if ($type === 'MARKERS' || $this->markerResolver->belongsToMarkersDepartment($product)) {
            return 'supplies';
        }

        return $legacy !== '' ? $legacy : null;
    }

    private function productLine(Product $product, string $text): ?string
    {
        $sku = mb_strtoupper(trim((string) $product->sku));
        if (in_array($sku, ['MS-03', 'MS-06', 'MS-58'], true)) {
            return null;
        }

        if ($this->cuttingResolver->resolveCategory($product) !== null) {
            return null;
        }

        if ($this->isPanelLinerProduct($product, $text)) {
            return 'Stedi Panel Liners';
        }

        if ($this->markerResolver->belongsToMarkersDepartment($product)) {
            return match ($this->markerResolver->resolveMarkerBrand($product)) {
                'stedi' => 'Stedi Markers',
                'dspiae' => 'Dspiae Markers',
                default => str_contains($text, 'STEDI') ? 'Stedi Markers' : null,
            };
        }

        if ($this->paintResolver->belongsToPaintsDepartment($product)) {
            if (preg_match('/\b(?:MC-|MMC-)/', $text) === 1 || (str_contains($text, 'STEDI') && preg_match('/\bMATTE\b/', $text) === 1)) {
                return 'Stedi Model Color';
            }
            if (preg_match('/\b(MR COLOR|MR\. COLOR)\b/', $text) === 1) {
                return 'Mr. Color';
            }
        }

        if ($this->isKeroroProduct($text)) {
            return null;
        }

        return match (true) {
            str_contains($text, 'KOTO-VI') => 'Variable Infinity',
            str_contains($text, 'MEGAMI DEVICE') => 'Megami Device',
            str_contains($text, 'FRAME ARMS GIRL') => 'Frame Arms Girl',
            str_contains($text, 'PLAMAX') => 'PLAMAX',
            str_contains($text, 'POKEMON'), str_contains($text, 'POKÉMON') => 'Pokémon Plamo Collection',
            preg_match('/\b30MM\b|30 MINUTES MISSIONS/', $text) === 1 => '30 Minutes Missions',
            preg_match('/\b30MS\b|30 MINUTES SISTERS/', $text) === 1 => '30 Minutes Sisters',
            preg_match('/\b30MF\b|30 MINUTES FANTASY/', $text) === 1 => '30 Minutes Fantasy',
            str_contains($text, 'MODEROID') => 'MODEROID',
            str_contains($text, 'FIGURE-RISE') => 'Figure-rise Standard',
            str_contains($text, 'MECHATROWEGO') => 'MechatroWeGo',
            str_contains($text, 'SNAA') => 'SNAA',
            str_contains($text, 'SWORD OF RAGE'), str_contains($text, 'FROZEN METAL') => 'Frozen Metal',
            str_contains($text, 'MR COLOR'), str_contains($text, 'MR. COLOR') => 'Mr. Color',
            preg_match('/\bDMM-\d/', $text) === 1 => 'Stedi Markers',
            preg_match('/\b(?:MK|MKF|MKM)-\d/', $text) === 1 => 'Dspiae Markers',
            preg_match('/\bETC-0[34]\b/', $text) === 1 => 'Decal Softeners',
            preg_match('/\bWD-/', $text) === 1, str_contains($text, 'WATER DECAL') => 'Water Decals',
            str_contains($text, 'EUREKA SEVEN') => 'Eureka Seven',
            $this->isGunpla($product, $text) => 'Gunpla',
            default => null,
        };
    }

    private function franchise(Product $product, string $text, ?string $productLine): ?string
    {
        $storedFranchise = $this->nullableTrim($product->franchise);
        if ($storedFranchise === 'Super Robot Wars'
            || ModelKitSeriesCatalog::textLooksLikeSuperRobotWars($text)
        ) {
            return 'Super Robot Wars';
        }

        $derived = match (true) {
            $this->isKeroroProduct($text) => 'Sgt. Frog',
            str_contains($text, 'GUNDAM') => 'Gundam',
            $productLine === 'Gunpla' => 'Gundam',
            $productLine === 'Pokémon Plamo Collection' => 'Pokémon',
            str_contains($text, 'ARMORED CORE') => 'Armored Core',
            ModelKitSeriesCatalog::textLooksLikeEvangelion($text) => 'Evangelion',
            str_contains($text, 'VOTOMS') => 'Armored Trooper Votoms',
            str_contains($text, 'EUREKA SEVEN') => 'Eureka Seven',
            default => null,
        };
        if ($derived !== null) {
            return $derived;
        }

        $brand = $this->nullableTrim($product->brand);

        return match ($brand) {
            'Mobile Suit Gundam', 'Gundam' => 'Gundam',
            'PokÃ©mon', 'Pokémon', 'Pokemon' => 'Pokémon',
            'Neon Genesis Evangelion', 'Evangelion' => 'Evangelion',
            'Macross / Robotech' => 'Macross',
            '30 Minutes Missions', '30 Minutes Sisters', '30 Minutes Fantasy',
            'Megami Device', 'Frame Arms Girl', 'Mr Hobby', 'Bandai',
            'Bandai Spirits', 'Kotobukiya', 'Good Smile Company', 'Plamod' => null,
            default => $brand,
        };
    }

    private function manufacturer(Product $product, string $text, ?string $productLine): ?string
    {
        $storedManufacturer = ProductManufacturerNormalizer::normalize($product->manufacturer);
        if ($storedManufacturer !== null && $storedManufacturer !== 'Bandai Spirits') {
            return $storedManufacturer;
        }

        if ($this->cuttingResolver->resolveCategory($product) !== null) {
            if ($storedManufacturer !== null) {
                return $storedManufacturer;
            }
        }

        $fromLine = $this->manufacturerFromProductLine($productLine);
        if ($fromLine !== null) {
            return $fromLine;
        }

        $bandaiHint = $this->bandaiCatalog->classify($product);
        if ($bandaiHint !== null && in_array($bandaiHint['kind'], ['model_kit', 'action_base', 'tcg'], true)) {
            return ProductBandaiCatalogClassifier::MANUFACTURER;
        }

        if (preg_match('/\b50\d{5}\b/', $text) === 1 || preg_match('/\b0\d{6}\b/', $text) === 1) {
            return 'Bandai Spirits';
        }
        if (str_starts_with(mb_strtoupper((string) $product->sku), 'HSE-')) {
            return 'Hasegawa';
        }

        foreach (ProductManufacturerNormalizer::aliases() as $alias => $manufacturer) {
            if (str_contains($text, $alias)) {
                return $manufacturer;
            }
        }

        return null;
    }

    private function manufacturerFromProductLine(?string $productLine): ?string
    {
        return match ($productLine) {
            'Gunpla',
            'Pokémon Plamo Collection',
            '30 Minutes Missions',
            '30 Minutes Sisters',
            '30 Minutes Fantasy',
            'Figure-rise Standard' => 'Bandai Spirits',
            'Action Base', 'Builders Parts HD' => 'Bandai Spirits',
            'Option System' => 'Wave',
            'MODEROID' => 'Good Smile Company',
            'PLAMAX' => 'Good Smile Company',
            'Variable Infinity', 'Megami Device', 'Frame Arms Girl' => 'Kotobukiya',
            'MechatroWeGo' => 'Hasegawa',
            'SNAA' => 'SNAA',
            'Frozen Metal' => 'Cold Steel Power',
            'Stedi Markers' => 'Stedi',
            'Stedi Panel Liners' => 'Stedi',
            'Dspiae Markers' => 'Dspiae',
            'Stedi Model Color' => 'Stedi',
            'Decal Softeners' => 'Dspiae',
            default => null,
        };
    }

    private function markerManufacturer(Product $product): ?string
    {
        return match ($this->markerResolver->resolveMarkerBrand($product)) {
            'stedi' => 'Stedi',
            'dspiae' => 'Dspiae',
            default => str_contains($this->searchableText($product), 'STEDI') ? 'Stedi' : null,
        };
    }

    private function paintManufacturer(Product $product, string $text): ?string
    {
        if (preg_match('/\b(?:MC-|MMC-)/', $text) === 1 || str_contains($text, 'STEDI')) {
            return 'Stedi';
        }

        return null;
    }

    private function decalManufacturer(Product $product): ?string
    {
        return match ($this->decalResolver->resolveBrand($product)) {
            'dspiae' => 'Dspiae',
            'g-rework' => 'G-Rework',
            'stedi' => 'Stedi',
            default => null,
        };
    }

    private function subline(Product $product, string $text, ?string $productLine): ?string
    {
        if ($productLine !== 'Gunpla') {
            return null;
        }

        $mgFamily = $this->mgClassification->classify($text);
        if ($mgFamily !== null && $mgFamily['subline'] !== null) {
            return $mgFamily['subline'];
        }

        $type = mb_strtoupper(trim((string) $product->type));
        foreach (self::GUNPLA_SUBLINES as $alias => $subline) {
            if ($type === $alias || preg_match('/\b'.preg_quote($alias, '/').'\b/', $text) === 1) {
                return $subline;
            }
        }

        $storedSubline = $this->nullableTrim($product->subline);
        if ($storedSubline !== null && in_array($type, ['SD', 'EX-STANDARD', 'SDW', 'SDBF', 'BB', 'GG'], true)) {
            return $storedSubline;
        }

        return null;
    }

    private function scale(Product $product, string $text, ?string $productLine): ?string
    {
        if ($productLine === 'Pokémon Plamo Collection') {
            $stored = $this->nullableTrim($product->scale);
            if ($stored !== null) {
                return strtolower($stored) === 'non' ? 'non-scale' : $stored;
            }

            return null;
        }

        $stored = $this->nullableTrim($product->scale);
        if ($stored !== null && preg_match('/^(?:1\/\d+|non-scale)$/i', $stored) === 1) {
            return strtolower($stored) === 'non-scale' ? 'non-scale' : $stored;
        }
        if (preg_match('/\b1\/(10|12|15|20|24|35|48|60|72|100|144|550)\b/', $text, $match) === 1) {
            return '1/'.$match[1];
        }

        return null;
    }

    private function confidence(
        Product $product,
        ?string $department,
        ?string $productLine,
        ?string $manufacturer,
    ): int {
        if ($this->markerResolver->belongsToMarkersDepartment($product) && $manufacturer !== null) {
            return 92;
        }
        if ($this->paintResolver->belongsToPaintsDepartment($product) && $manufacturer !== null) {
            return 88;
        }
        if ($this->decalResolver->belongsToDecalsDepartment($product)) {
            return 85;
        }
        if (in_array($department, ['paints', 'tools', 'supplies'], true) && $department !== null) {
            return $manufacturer !== null ? 85 : 80;
        }
        if ($department === 'misc') {
            return 75;
        }
        if ($department === 'accessories') {
            return 88;
        }
        if ($this->isModelKitProductLine($productLine) && $manufacturer !== null) {
            return 90;
        }

        return $manufacturer !== null ? 85 : 70;
    }

    /**
     * @param  array<string, string|null>  $values
     * @return array<string, array{
     *     value: string|null,
     *     source_url: string|null,
     *     source_label: string,
     *     confidence: int,
     *     notes: string|null
     * }>
     */
    private function evidence(array $values, int $confidence, Product $product): array
    {
        $label = $this->evidenceSourceLabel($product);
        $evidence = [];
        foreach ($values as $field => $value) {
            $isEmpty = $value === null || (is_array($value) && $value === []);
            $evidence[$field] = [
                'value' => is_array($value) ? json_encode($value, JSON_THROW_ON_ERROR) : $value,
                'source_url' => $this->preferredExternalUrl($product),
                'source_label' => $label,
                'confidence' => $isEmpty ? min($confidence, 60) : $confidence,
                'notes' => $this->evidenceNote($product, $field),
            ];
        }

        return $evidence;
    }

    private function evidenceSourceLabel(Product $product): string
    {
        $content = $product->externalContents->first(
            static fn ($item): bool => is_string($item->source_url) && trim($item->source_url) !== '',
        );

        if ($content !== null) {
            return ucfirst((string) $content->source).' product page';
        }

        return 'ERP title, SKU, and legacy type';
    }

    private function preferredExternalUrl(Product $product): ?string
    {
        foreach (['bandai', 'hlj', 'gundamplanet', 'newtype', 'plamod'] as $source) {
            $match = $product->externalContents->first(
                static fn ($item): bool => $item->source === $source
                    && is_string($item->source_url)
                    && trim($item->source_url) !== '',
            );
            if ($match !== null) {
                return $match->source_url;
            }
        }

        return null;
    }

    private function evidenceNote(Product $product, string $field): string
    {
        $description = trim((string) $product->description);
        $sku = trim((string) $product->sku);

        return match (true) {
            $field === 'department' && $this->markerResolver->belongsToMarkersDepartment($product) => "Classified from marker SKU/title ({$sku}; {$description}).",
            $field === 'manufacturer' && str_contains(mb_strtoupper($description), 'STEDI') => 'Manufacturer inferred from Stedi in product title.',
            $field === 'product_line' && $this->paintResolver->belongsToPaintsDepartment($product) => 'Product line inferred from paint SKU/title.',
            $field === 'workshop_shelf' => 'Derived from storefront Tools & Supplies rules; stored in ERP until mega menu cutover.',
            $field === 'workshop_facets' => 'Filter facet values derived from storefront classifier; Shopify tags unchanged until mega menu.',
            $field === 'accessory_kind' => 'Model kit accessory kind (display stand, option parts, detail parts, scene base).',
            $field === 'department' && preg_match('/\b(?:ACTION BASE|30MS OPTION|MS HAND|OPTION SYSTEM)\b/', $this->searchableText($product)) === 1 => 'Accessories are buildable add-ons, not primary model kits or T&S supplies.',
            $field === 'department' && preg_match('/\b(?:KEYCHAIN|RUBBER MASCOT)\b/', $this->searchableText($product)) === 1 => 'Miscellaneous keychains live under storefront Miscellaneous, not model kits.',
            $field === 'department' && preg_match('/\bCCS (?:TOYS|EVANGELION)\b/', $this->searchableText($product)) === 1 => 'Pre-assembled figure; department figures, not model kits.',
            default => 'Verify against manufacturer or retailer listing when possible.',
        };
    }

    private function deriveModelKitGrade(Product $product, string $text, ?string $productLine): ?string
    {
        if ($this->isKeroroProduct($text)) {
            if (preg_match('/\bHG\b/', $text) === 1) {
                return $this->gradeResolver->resolveFromProduct($product) ?? 'HG';
            }

            return 'EG';
        }

        if ($productLine === 'Gunpla' || ($productLine === null && $this->isGunpla($product, $text))) {
            return $this->gradeResolver->resolveFromProduct($product);
        }

        return null;
    }

    private function isKeroroProduct(string $text): bool
    {
        if (preg_match('/\b(?:KERORO|SGT\.?\s*FROG)\b/', $text) !== 1) {
            return false;
        }

        return preg_match('/\bGUNDAM\b/', $text) !== 1;
    }

    private function isGunpla(Product $product, string $text): bool
    {
        $sku = mb_strtoupper(trim((string) $product->sku));
        if (in_array($sku, ['MG-01', 'MG-02', 'ETC-01', 'ETC-02'], true)) {
            return false;
        }
        if (preg_match('/\bADHESIVE/', $text) === 1 && str_contains($text, 'STEDI')) {
            return false;
        }
        if ($this->isKeroroProduct($text)) {
            return false;
        }
        // Gundam Assemble is tabletop, not Gunpla kits. Gundam CG is department tcg.
        if ($this->bandaiCatalog->isGundamAssemble($text)
            || $this->bandaiCatalog->isGundamCardGame($text, (string) $product->sku)
        ) {
            return false;
        }

        $hint = $this->bandaiCatalog->classify($product);
        if ($hint !== null && $hint['kind'] === 'model_kit' && $hint['product_line'] === 'Gunpla') {
            return true;
        }

        return str_contains($text, 'GUNDAM')
            || preg_match('/\bFULL\s+MECHANICS\b/', $text) === 1
            || preg_match('/\b(?:HGUC|HGTB|HGCE|HGAC|HGAW|HGFC|HGBF|HGBD|HGIBO|MGEX|MGSD|SDW|SDBF|UCHG)\b/', $text) === 1
            || preg_match('/\b(?:HG|MG|RG|PG|EG|FM|RE|SD)\s+(?:1\s*\/\s*\d+|[#0-9])/', $text) === 1
            || preg_match('/\b(?:HG|MG|RG|PG|EG|FM|RE|SD)\b/', $text) === 1
            || preg_match('/\bBB\d+\b/', $text) === 1
            || preg_match('/\bEX-STANDARD\b/', $text) === 1
            || preg_match('/\b(?:LEGEND BB|PG UNLEASHED)\b/', $text) === 1;
    }

    private function isModelKitLegacyType(?string $mainType): bool
    {
        return in_array(mb_strtolower(trim((string) $mainType)), ['model kit', 'model kits'], true);
    }

    private function isModelKitProductLine(?string $productLine): bool
    {
        return in_array($productLine, [
            'Gunpla',
            'Pokémon Plamo Collection',
            '30 Minutes Missions',
            '30 Minutes Sisters',
            '30 Minutes Fantasy',
            'MODEROID',
            'PLAMAX',
            'Figure-rise Standard',
            'Variable Infinity',
            'Megami Device',
            'Frame Arms Girl',
            'MechatroWeGo',
            'SNAA',
            'Frozen Metal',
            'Eureka Seven',
        ], true);
    }

    private function nullableTrim(?string $value): ?string
    {
        $value = $value !== null ? trim($value) : '';

        return $value !== '' ? $value : null;
    }
}
