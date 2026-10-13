<?php

declare(strict_types=1);

use App\Support\Products\Storefront\ModelKitSdSublineResolver;

it('resolves Bandai GG prefix titles as G Generation', function (): void {
    $resolver = new ModelKitSdSublineResolver;

    expect($resolver->resolveLabel(null, 'Others', 'GG Z GUNDAM MS COLLECTION', 'Gunpla'))
        ->toBe(ModelKitSdSublineResolver::G_GENERATION)
        ->and($resolver->resolveSlug(null, 'Others', 'GG Z GUNDAM MS COLLECTION', 'Gunpla'))
        ->toBe('g_generation');
});

it('does not treat non-GG SD titles as G Generation', function (): void {
    $resolver = new ModelKitSdSublineResolver;

    expect($resolver->resolveLabel(null, 'SD', 'EX-Standard 013 Sinanju', 'Gunpla'))
        ->toBe(ModelKitSdSublineResolver::EX_STANDARD);
});
