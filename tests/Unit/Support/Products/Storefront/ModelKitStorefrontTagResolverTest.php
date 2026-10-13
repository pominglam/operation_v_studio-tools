<?php

declare(strict_types=1);

use App\Models\Product;
use App\Support\Products\ModelKitAccessoryKind;
use App\Support\Products\Storefront\ModelKitStorefrontTagResolver;
use App\Support\Products\Storefront\StorefrontTag;

it('tags gunpla action bases with dept, gunpla line, and action_base', function (): void {
    $resolver = new ModelKitStorefrontTagResolver;

    $product = new Product([
        'main_type' => 'model kit',
        'sku' => '5059255',
        'type' => 'ACTION BASE',
        'product_line' => 'Action Base',
        'accessory_kind' => ModelKitAccessoryKind::DISPLAY_STAND,
        'description' => 'Action Base 1/100 Gray',
    ]);

    expect($resolver->tagsForProduct($product))->toBe([
        StorefrontTag::MK_DEPT_MODEL_KITS,
        StorefrontTag::MK_LINE_GUNPLA,
        StorefrontTag::MK_LINE_ACTION_BASE,
    ]);
});

it('tags builders parts system base for gunpla as action_base', function (): void {
    $resolver = new ModelKitStorefrontTagResolver;

    $product = new Product([
        'main_type' => 'model kit',
        'sku' => '5059030',
        'type' => 'SYSTEM BASE',
        'product_line' => 'Action Base',
        'accessory_kind' => ModelKitAccessoryKind::DISPLAY_STAND,
        'description' => 'System Base 001',
    ]);

    expect($resolver->tagsForProduct($product))->toContain(StorefrontTag::MK_LINE_ACTION_BASE)
        ->and($resolver->tagsForProduct($product))->toContain(StorefrontTag::MK_DEPT_MODEL_KITS);
});

it('tags Figure-rise as other model kit line without gunpla grade', function (): void {
    $resolver = new ModelKitStorefrontTagResolver;

    $product = new Product([
        'main_type' => 'model kit',
        'sku' => '5066303',
        'product_line' => 'Figure-rise Standard',
        'franchise' => 'Gundam',
        'type' => 'FIGURE-RISE',
        'grade' => 'HG',
        'series' => 'Gundam Build Fighters',
        'description' => 'Figure-rise Standard AVATAR FUMINA',
    ]);

    $tags = $resolver->tagsForProduct($product);

    expect($tags)->toContain(StorefrontTag::MK_LINE_FIGURE_RISE)
        ->and($tags)->not->toContain(StorefrontTag::MK_LINE_GUNPLA)
        ->and($tags)->not->toContain(StorefrontTag::mkGrade('hg'));
});

it('tags pokemon plamo with mk grade pokemon not entry grade', function (): void {
    $resolver = new ModelKitStorefrontTagResolver;

    $product = new Product([
        'main_type' => 'model kit',
        'sku' => '5084707',
        'product_line' => 'Pokémon Plamo Collection',
        'franchise' => 'Pokémon',
        'description' => 'Pokémon PLAMO COLLECTION QUICK!! 30 Dragonair',
    ]);

    expect($resolver->tagsForProduct($product))->toContain(StorefrontTag::mkGrade('pokemon'))
        ->and($resolver->tagsForProduct($product))->not->toContain(StorefrontTag::mkGrade('eg'));
});

it('does not tag 30mm system base white as gunpla action_base', function (): void {
    $resolver = new ModelKitStorefrontTagResolver;

    $product = new Product([
        'main_type' => 'model kit',
        'sku' => '5058285',
        'type' => 'SYSTEM BASE',
        'product_line' => '30 Minutes Missions',
        'accessory_kind' => ModelKitAccessoryKind::DISPLAY_STAND,
        'description' => 'Builders Parts - System Base 001 (White)',
    ]);

    expect($resolver->tagsForProduct($product))->not->toContain(StorefrontTag::MK_LINE_ACTION_BASE);
});

it('tags PLAMAX Asuka as Evangelion and PLAMAX, not Votoms', function (): void {
    $resolver = new ModelKitStorefrontTagResolver;

    $product = new Product([
        'main_type' => 'model kit',
        'sku' => 'GSC-M01345',
        'description' => 'PLAMAX Asuka Shikinami Langley',
        'type' => 'PLAMAX',
        'series' => 'Evangelion',
        'franchise' => 'Evangelion',
    ]);

    $tags = $resolver->tagsForProduct($product);

    expect($tags)->toContain(StorefrontTag::MK_LINE_EVANGELION)
        ->and($tags)->toContain(StorefrontTag::MK_LINE_PLAMAX)
        ->and($tags)->toContain(StorefrontTag::mkSeries('evangelion'))
        ->and($tags)->not->toContain(StorefrontTag::mkSeries('armored_trooper_votoms'));
});

it('tags GG MS collection kits as SD G Generation not Others', function (): void {
    $resolver = new ModelKitStorefrontTagResolver;

    $product = new Product([
        'main_type' => 'model kit',
        'sku' => '5064114',
        'description' => 'GG Z GUNDAM MS COLLECTION',
        'type' => 'Others',
        'product_line' => 'Gunpla',
        'series' => 'SD Gundam',
    ]);

    $tags = $resolver->tagsForProduct($product);

    expect($tags)->toContain(StorefrontTag::mkGrade('sd'))
        ->and($tags)->toContain(StorefrontTag::mkSubline('g_generation'))
        ->and($tags)->not->toContain(StorefrontTag::mkGrade('others'));
});

it('tags Sangoku Soketsuden kits with the SD franchise series, not generic SD Gundam', function (): void {
    $resolver = new ModelKitStorefrontTagResolver;

    $product = new Product([
        'main_type' => 'model kit',
        'sku' => '5056768',
        'description' => 'SD SANGOKU SOKETSUDEN [04] CAO CAO WING GUNDAM',
        'grade' => 'SD',
        'series' => 'SD Gundam',
        'subline' => 'Sangoku Soketsuden',
        'product_line' => 'Gunpla',
        'franchise' => 'Gundam',
    ]);

    $tags = $resolver->tagsForProduct($product);

    expect($tags)->toContain(StorefrontTag::mkGrade('sd'))
        ->and($tags)->toContain(StorefrontTag::mkSubline('sangoku_soketsuden'))
        ->and($tags)->toContain(StorefrontTag::mkSeries('gundam_world_sangoku_soketsuden'))
        ->and($tags)->not->toContain(StorefrontTag::mkSeries('sd_gundam'));
});

it('tags Keroro kits with mk grade keroro only not entry grade or hg', function (): void {
    $resolver = new ModelKitStorefrontTagResolver;

    $egKeroro = new Product([
        'main_type' => 'model kit',
        'sku' => '5056837',
        'description' => 'KERORO - SERGENT KERORO',
        'grade' => 'EG',
        'product_line' => 'Gunpla',
        'franchise' => 'Sgt. Frog',
    ]);

    $hgKeroro = new Product([
        'main_type' => 'model kit',
        'sku' => '5072561',
        'description' => 'HG New KERORO ROBO',
        'grade' => 'HG',
        'product_line' => 'Gunpla',
        'franchise' => 'Sgt. Frog',
    ]);

    foreach ([$egKeroro, $hgKeroro] as $product) {
        $tags = $resolver->tagsForProduct($product);
        expect($tags)->toContain(StorefrontTag::mkGrade('keroro'))
            ->and($tags)->not->toContain(StorefrontTag::mkGrade('eg'))
            ->and($tags)->not->toContain(StorefrontTag::mkGrade('hg'));
    }
});

it('tags Asuka as Evangelion from the character name when franchise is empty', function (): void {
    $resolver = new ModelKitStorefrontTagResolver;

    $product = new Product([
        'main_type' => 'model kit',
        'sku' => 'GSC-M01345',
        'description' => 'PLAMAX Asuka Shikinami Langley',
        'type' => 'PLAMAX',
    ]);

    expect($resolver->tagsForProduct($product))->toContain(StorefrontTag::MK_LINE_EVANGELION);
});
