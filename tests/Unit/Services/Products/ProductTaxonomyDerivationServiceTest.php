<?php

declare(strict_types=1);

use App\Models\Product;
use App\Services\Products\ProductTaxonomyDerivationService;
use Illuminate\Support\Collection;
use Tests\TestCase;

uses(TestCase::class);

function taxonomyDerivationProduct(array $attributes): Product
{
    $product = new Product(array_merge([
        'sku' => 'TEST-1',
        'description' => 'Test product',
        'main_type' => 'model kits',
        'department' => 'model kits',
        'type' => 'Others',
    ], $attributes));
    $product->setRelation('externalContents', new Collection);

    return $product;
}

it('derives audited XSC paint and nipper rules without marker leakage', function (): void {
    $derive = app(ProductTaxonomyDerivationService::class);

    $paint = $derive->derive(taxonomyDerivationProduct([
        'sku' => 'XSC-401',
        'description' => 'Dspiae Pre Mixed Paint - Transparent Ice Blue',
        'manufacturer' => 'Dspiae',
    ]))->values;
    $racingNipper = $derive->derive(taxonomyDerivationProduct([
        'sku' => 'ST-C2-GSR2026',
        'description' => 'Racing Miku Single edge Nipper GSR2026',
        'manufacturer' => 'Stedi',
    ]))->values;
    $dspiaeNipper = $derive->derive(taxonomyDerivationProduct([
        'sku' => 'MS-112',
        'description' => 'Double-edged modeling nipper',
        'department' => 'tools',
        'type' => 'NIPPER',
        'manufacturer' => 'Dspiae',
    ]))->values;

    expect($paint['department'])->toBe('paints')
        ->and($paint['workshop_facets'])->toMatchArray([
            'paint_application' => ['pre-thinned-airbrush', 'airbrush'],
            'paint_type' => 'clear',
        ])
        ->and($racingNipper['department'])->toBe('tools')
        ->and($racingNipper['product_line'])->toBeNull()
        ->and($racingNipper['workshop_facets'])->toMatchArray([
            'cut_category' => 'nipper',
            'cut_style' => ['single-edge'],
        ])
        ->and($dspiaeNipper['manufacturer'])->toBe('Dspiae')
        ->and($dspiaeNipper['product_line'])->toBeNull();
});

it('keeps Gundam mobile-suit codes out of marker taxonomy and recognizes PLAMAX', function (): void {
    $derive = app(ProductTaxonomyDerivationService::class);

    $rg = $derive->derive(taxonomyDerivationProduct([
        'sku' => '5061595',
        'description' => 'RG 1/144 MS-06S ZAKU II',
        'type' => 'RG',
        'manufacturer' => 'Bandai Spirits',
        'brand' => 'Mobile Suit Gundam',
    ]))->values;
    $plamax = $derive->derive(taxonomyDerivationProduct([
        'sku' => 'GSC01430',
        'description' => 'PLAMAX Mari Makinami Illustrious (Re-run)',
        'type' => 'PLAMAX',
        'manufacturer' => 'Good Smile Company',
        'brand' => 'Evangelion',
    ]))->values;

    expect($rg)->toMatchArray([
        'department' => 'model kits',
        'manufacturer' => 'Bandai Spirits',
        'product_line' => 'Gunpla',
        'grade' => 'RG',
    ])->and($plamax)->toMatchArray([
        'department' => 'model kits',
        'manufacturer' => 'Good Smile Company',
        'franchise' => 'Evangelion',
        'product_line' => 'PLAMAX',
    ]);
});

it('derives Stedi adhesives and UCHG and Gundam Artifact without Gunpla kit leakage', function (): void {
    $derive = app(ProductTaxonomyDerivationService::class);

    $mg01 = $derive->derive(taxonomyDerivationProduct([
        'sku' => 'MG-01',
        'description' => 'Stedi MG-01 Adhesives (Low flow)',
        'type' => 'Others',
        'department' => 'supplies',
    ]))->values;

    $uchg = $derive->derive(taxonomyDerivationProduct([
        'sku' => '5065278',
        'description' => 'UCHG 1/35 CORE·FIGHTER',
        'type' => 'Others',
        'department' => 'model kits',
        'manufacturer' => 'Bandai Spirits',
        'brand' => 'Mobile Suit Gundam',
    ]))->values;

    $artifact = $derive->derive(taxonomyDerivationProduct([
        'sku' => 'BAN92600',
        'description' => 'Gundam Artifact 6 "Gundam" (Box/10), Bandai Shokugan Artifact',
        'type' => 'Others',
    ]))->values;

    expect($mg01)->toMatchArray(['department' => 'supplies'])
        ->and($uchg)->toMatchArray([
            'department' => 'model kits',
            'product_line' => 'Gunpla',
            'grade' => 'UCHG',
        ])
        ->and($artifact)->toMatchArray([
            'department' => 'model kits',
            'product_line' => 'Gundam Artifact',
            'franchise' => 'Gundam',
        ]);
});

it('keeps Super Robot Wars franchise on HG OG kits without Gundam in the title', function (): void {
    $derive = app(ProductTaxonomyDerivationService::class);

    $values = $derive->derive(taxonomyDerivationProduct([
        'sku' => '5068573',
        'description' => 'HG ASHSAVIOUR',
        'type' => 'HG',
        'department' => 'model kits',
        'franchise' => 'Super Robot Wars',
        'manufacturer' => 'Bandai Spirits',
    ]))->values;

    expect($values)->toMatchArray([
        'department' => 'model kits',
        'franchise' => 'Super Robot Wars',
        'series' => 'Super Robot Wars',
    ]);
});

it('derives reusable workshop T&S as tools including airbrush sanding pens and cutting mats', function (): void {
    $derive = app(ProductTaxonomyDerivationService::class);

    $airbrush = $derive->derive(taxonomyDerivationProduct([
        'sku' => 'GHAD-39',
        'description' => 'Gaahleri 0.35mm & 0.5mm Advanced Series (GHAD-39)',
        'type' => 'AIRBRUSH',
        'department' => 'supplies',
    ]))->values;

    $pen = $derive->derive(taxonomyDerivationProduct([
        'sku' => 'MP-01B',
        'description' => 'Panel Line Accent Pen (Blue)',
        'type' => 'Others',
        'department' => 'supplies',
    ]))->values;

    $sanding = $derive->derive(taxonomyDerivationProduct([
        'sku' => 'MS-D15',
        'description' => 'Carbon Fiber Sanding Board 15mm',
        'type' => 'SANDING',
        'department' => 'supplies',
    ]))->values;

    $mat = $derive->derive(taxonomyDerivationProduct([
        'sku' => 'cutting-mat-mint-green-a3',
        'description' => 'Self-Healing Cutting mat - Mint green (A3)',
        'type' => 'Others',
        'department' => 'supplies',
    ]))->values;

    expect($airbrush)->toMatchArray(['department' => 'tools'])
        ->and($pen)->toMatchArray(['department' => 'tools'])
        ->and($sanding)->toMatchArray(['department' => 'tools'])
        ->and($mat)->toMatchArray([
            'department' => 'tools',
            'workshop_shelf' => 'Cutting mats',
        ]);
});

it('derives Stedi sanding blades as tools on the Sanding shelf, not model kits', function (): void {
    $derive = app(ProductTaxonomyDerivationService::class);

    $values = $derive->derive(taxonomyDerivationProduct([
        'sku' => 'MS-K400',
        'description' => 'Stedi Sanding Blade #400',
        'type' => 'SANDING',
        'main_type' => 'model kit',
        'department' => 'model kits',
        'manufacturer' => 'Stedi',
    ]))->values;

    expect($values)->toMatchArray([
        'department' => 'tools',
        'workshop_shelf' => 'Sanding',
        'grade' => null,
        'series' => null,
        'product_line' => null,
    ]);
});

it('derives self-healing cutting mats as tools on the Cutting mats shelf', function (): void {
    $derive = app(ProductTaxonomyDerivationService::class);

    $values = $derive->derive(taxonomyDerivationProduct([
        'sku' => 'cutting-mat-mint-green-a3',
        'description' => 'Self-Healing Cutting mat - Mint green (A3)',
        'type' => 'Others',
        'department' => 'tools',
        'workshop_shelf' => 'Cutting mats',
    ]))->values;

    expect($values)->toMatchArray([
        'department' => 'tools',
        'workshop_shelf' => 'Cutting mats',
    ]);
});

it('derives approved option parts and action base rows as accessories without kit grade or series', function (): void {
    $derive = app(ProductTaxonomyDerivationService::class);
    $cases = [
        '5061922' => [
            'description' => '30MS OPTION PARTS SET 1 (COLOR A)',
            'type' => 'OPTION PARTS',
            'expected' => [
                'department' => 'accessories',
                'accessory_kind' => 'option_parts',
                'product_line' => '30 Minutes Sisters',
                'grade' => null,
                'series' => null,
            ],
        ],
        '5066385' => [
            'description' => 'OPTION PARTS SET GUNPLA 01 (AILE STRIKER)',
            'type' => 'OPTION PARTS',
            'expected' => [
                'department' => 'accessories',
                'accessory_kind' => 'option_parts',
                'product_line' => 'Gunpla',
                'franchise' => 'Gundam',
                'grade' => null,
                'series' => null,
            ],
        ],
        '5059578' => [
            'description' => 'ACTION BASE 1/144 GRAY',
            'type' => 'ACTION BASE',
            'expected' => [
                'department' => 'accessories',
                'accessory_kind' => 'display_stand',
                'product_line' => 'Action Base',
                'grade' => null,
                'series' => null,
            ],
        ],
    ];

    foreach ($cases as $sku => $case) {
        $values = $derive->derive(taxonomyDerivationProduct([
            'sku' => $sku,
            'description' => $case['description'],
            'type' => $case['type'],
            'manufacturer' => 'Bandai Spirits',
        ]))->values;

        expect($values)->toMatchArray($case['expected']);
    }
});

it('derives the approved Tamashii Nations and MegaHouse products as figures', function (): void {
    $derive = app(ProductTaxonomyDerivationService::class);
    $cases = [
        'BAS68790' => [
            'title' => '<SIDE MS> v Gundam Mobile Suit Gundam: Chars Counterattack, TAMASHII NATIONS Metal Robot Spirits',
            'manufacturer' => 'Tamashii Nations',
            'line' => 'Metal Robot Spirits',
            'series' => "Char's Counterattack",
        ],
        'BAS73998' => [
            'title' => 'STRIKE FREEDOM GUNDAM (ABSOLUTE ACT)',
            'manufacturer' => 'Tamashii Nations',
            'line' => 'ABSOLUTE ACT',
            'series' => 'Gundam SEED',
        ],
        'MGH83803' => [
            'title' => 'Cosmo Fleet Special Mobile Suit Gundam UC Nahel Argama Re.',
            'manufacturer' => 'MegaHouse',
            'line' => 'Cosmo Fleet Special',
            'series' => 'Gundam Unicorn',
        ],
    ];

    foreach ($cases as $sku => $expected) {
        $values = $derive->derive(taxonomyDerivationProduct([
            'sku' => $sku,
            'description' => $expected['title'],
        ]))->values;

        expect($values)->toMatchArray([
            'department' => 'figures',
            'manufacturer' => $expected['manufacturer'],
            'franchise' => 'Gundam',
            'product_line' => $expected['line'],
            'series' => $expected['series'],
            'scale' => 'non-scale',
        ]);
    }
});

it('derives Keroro as Sgt. Frog EG kits and HG for the Keroro robo', function (): void {
    $derive = app(ProductTaxonomyDerivationService::class);

    $frog = $derive->derive(taxonomyDerivationProduct([
        'sku' => '5056837',
        'description' => 'EG KERORO',
        'type' => 'EG',
        'department' => 'model kits',
        'franchise' => 'Sgt. Frog',
        'grade' => 'Keroro',
        'series' => 'Keroro',
    ]))->values;

    $robo = $derive->derive(taxonomyDerivationProduct([
        'sku' => '5072561',
        'description' => 'HG New KERORO ROBO',
        'type' => 'HG',
        'department' => 'model kits',
        'franchise' => 'Gundam',
        'product_line' => 'Gunpla',
        'grade' => 'HG',
        'series' => 'Keroro',
    ]))->values;

    expect($frog)->toMatchArray([
        'franchise' => 'Sgt. Frog',
        'grade' => 'EG',
        'product_line' => null,
    ])->and($robo)->toMatchArray([
        'franchise' => 'Sgt. Frog',
        'grade' => 'HG',
        'product_line' => null,
        'series' => 'Keroro',
    ]);
});

it('derives HGCE and Full Mechanics grades for Gunpla kits', function (): void {
    $derive = app(ProductTaxonomyDerivationService::class);

    $hgce = $derive->derive(taxonomyDerivationProduct([
        'sku' => '5059241',
        'description' => 'HGCE FORCE IMPULSE GUNDAM',
        'type' => 'FG',
        'department' => 'model kits',
        'product_line' => 'Gunpla',
        'grade' => 'FG',
    ]))->values;

    $fm = $derive->derive(taxonomyDerivationProduct([
        'sku' => '5084507',
        'description' => 'FULL MECHANICS GRAZE EIN',
        'type' => 'Others',
        'department' => 'model kits',
        'product_line' => 'Gunpla',
        'grade' => 'FM',
    ]))->values;

    expect($hgce['grade'])->toBe('HG')
        ->and($fm['grade'])->toBe('FM');
});
