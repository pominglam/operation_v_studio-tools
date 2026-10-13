<?php

declare(strict_types=1);

use App\Support\Plamod\PlamodProductImageUrl;

it('upgrades plamod thumbnail urls to full size', function (): void {
    expect(PlamodProductImageUrl::toFullSize('https://images.plamod.com/x/kit-S.png'))
        ->toBe('https://images.plamod.com/x/kit.png');
});

it('dedupes thumbnail and full size to one full url', function (): void {
    $urls = PlamodProductImageUrl::uniqueFullSizeUrls([
        'https://images.plamod.com/x/hero-S.png',
        'https://images.plamod.com/x/hero.png',
        'https://images.plamod.com/x/angle.png',
    ]);

    expect($urls)->toBe([
        'https://images.plamod.com/x/hero.png',
        'https://images.plamod.com/x/angle.png',
    ]);
});
