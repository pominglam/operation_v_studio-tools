<?php

declare(strict_types=1);

use App\Models\Product;
use App\Services\Products\ModelKitSeriesInferenceService;
use App\Support\Products\ProductModelKitSeriesResolver;

beforeEach(function (): void {
    $this->inference = app(ModelKitSeriesInferenceService::class);
});

it('infers Gundam Unicorn from title', function (): void {
    $product = new Product(['subline' => 'HGUC']);
    $text = 'HGUC 1/144 UNICORN GUNDAM DESTROY MODE';

    $proposal = $this->inference->infer($product, $text);

    expect($proposal)->not->toBeNull()
        ->and($proposal->erpSeries)->toBe('Gundam Unicorn')
        ->and($proposal->tagSlug)->toBe('gundam_unicorn')
        ->and($proposal->confidence)->toBe('high');
});

it('keeps Seed Destiny kits under Gundam SEED', function (): void {
    $product = new Product(['subline' => 'HGCE']);
    $text = 'HGCE GUNDAM SEED DESTINY STRIKE FREEDOM';

    $proposal = $this->inference->infer($product, $text);

    expect($proposal)->not->toBeNull()
        ->and($proposal->erpSeries)->toBe('Gundam SEED')
        ->and($proposal->tagSlug)->toBe('gundam_seed');
});

it('lumps Narrative kits into Gundam Unicorn but keeps Next UC separate', function (): void {
    $narrative = $this->inference->infer(
        new Product(['description' => 'HG UNICORN GUNDAM 03 PHENEX NARRATIVE VER.']),
        'HG UNICORN GUNDAM 03 PHENEX NARRATIVE VER.',
    );
    $nextUc = $this->inference->infer(
        new Product(['description' => 'HG MOBILE SUIT GUNDAM NARRATIVE (UC)']),
        'HG MOBILE SUIT GUNDAM NARRATIVE (UC)',
    );

    expect($narrative?->erpSeries)->toBe('Gundam Unicorn')
        ->and($nextUc?->erpSeries)->toBe('Mobile Suit Gundam Narrative (UC)');
});

it('uses Sangoku and SDW as franchise series on SD kits not Wing', function (): void {
    $sangoku = new Product([
        'grade' => 'SD',
        'description' => 'SD SANGOKU SOKETSUDEN [04] CAO CAO WING GUNDAM',
        'series' => 'SD Gundam',
    ]);
    $sdw = new Product([
        'grade' => 'SD',
        'description' => 'SDW HEROES MUSHA GUNDAM THE 78th',
        'series' => 'SD Gundam',
    ]);

    $sangokuProposal = $this->inference->infer($sangoku, $this->inference->searchableText($sangoku));
    $sdwProposal = $this->inference->infer($sdw, $this->inference->searchableText($sdw));

    expect($sangokuProposal?->erpSeries)->toBe('Gundam World Sangoku Soketsuden')
        ->and($sdwProposal?->erpSeries)->toBe('SD Gundam World Heroes');
});

it('maps Endless Waltz kits to Gundam Wing series', function (): void {
    $product = new Product(['subline' => 'MG']);
    $text = 'MG WING GUNDAM ZERO EW ENDLESS WALTZ';

    $proposal = $this->inference->infer($product, $text);

    expect($proposal)->not->toBeNull()
        ->and($proposal->erpSeries)->toBe('Gundam Wing')
        ->and($proposal->tagSlug)->toBe('gundam_wing');
});

it('keeps HGBF kits on Build Fighters when the title names a Wing mobile suit', function (): void {
    $product = new Product(['subline' => 'HGBF', 'description' => 'HGBF 1/144 GUNDAM FENICE']);
    $text = $this->inference->searchableText($product);

    $proposal = $this->inference->infer($product, $text);

    expect($proposal)->not->toBeNull()
        ->and($proposal->erpSeries)->toBe('Gundam Build Fighters')
        ->and($proposal->ruleId)->toBe('line:hgbf');
});

it('prefers Getter Robo over Mazinger signals', function (): void {
    $product = new Product(['description' => 'HG GETTER ROBO']);
    $text = $this->inference->searchableText($product);

    $proposal = $this->inference->infer($product, $text);

    expect($proposal)->not->toBeNull()
        ->and($proposal->erpSeries)->toBe('Getter Robo');
});

it('groups Crossbone kits under Crossbone Gundam', function (): void {
    $product = new Product(['description' => 'MG 1/100 CROSSBONE GUNDAM X1 VER.KA']);
    $text = $this->inference->searchableText($product);

    $proposal = $this->inference->infer($product, $text);

    expect($proposal)->not->toBeNull()
        ->and($proposal->erpSeries)->toBe('Mobile Suit Crossbone Gundam');
});

it('infers Iron-Blooded Orphans from Barbatos', function (): void {
    $product = new Product(['subline' => 'HGIBO']);
    $text = 'HGIBO 1/144 GUNDAM BARBATOS';

    $proposal = $this->inference->infer($product, $text);

    expect($proposal)->not->toBeNull()
        ->and($proposal->erpSeries)->toBe('Mobile Suit Gundam: Iron-Blooded Orphans');
});

it('normalizes stored series via catalog slug', function (): void {
    $canonical = $this->inference->normalizeStoredSeries('Gundam Seed');

    expect($canonical)->toBe('Gundam SEED');
});

it('collapses stored Endless Waltz series to Gundam Wing', function (): void {
    $canonical = $this->inference->normalizeStoredSeries('Gundam Wing: Endless Waltz');

    expect($canonical)->toBe('Gundam Wing');
});

it('overrides stored Votoms series when the title is Asuka Shikinami', function (): void {
    $resolver = app(ProductModelKitSeriesResolver::class);
    $product = new Product([
        'description' => 'PLAMAX Asuka Shikinami Langley',
        'series' => 'Armored Trooper Votoms',
        'brand' => 'Armored Trooper Votoms',
        'type' => 'PLAMAX',
    ]);

    expect($resolver->resolve($product, $this->inference->searchableText($product)))->toBe('Evangelion');
});

it('infers Evangelion from Asuka Shikinami even when brand is Votoms', function (): void {
    $product = new Product([
        'description' => 'PLAMAX Asuka Shikinami Langley',
        'brand' => 'Armored Trooper Votoms',
        'type' => 'PLAMAX',
    ]);
    $text = $this->inference->searchableText($product);

    $proposal = $this->inference->infer($product, $text);

    expect($proposal)->not->toBeNull()
        ->and($proposal->erpSeries)->toBe('Evangelion')
        ->and($proposal->tagSlug)->toBe('evangelion');
});

it('uses subline hint when title lacks series signal', function (): void {
    $product = new Product(['subline' => 'HGAC']);
    $text = 'HGAC 1/144 GUNDAM SANDROCK CUSTOM';

    $proposal = $this->inference->infer($product, $text);

    expect($proposal)->not->toBeNull()
        ->and($proposal->erpSeries)->toBe('Gundam Wing')
        ->and($proposal->ruleId)->toBe('subline:hgac');
});
