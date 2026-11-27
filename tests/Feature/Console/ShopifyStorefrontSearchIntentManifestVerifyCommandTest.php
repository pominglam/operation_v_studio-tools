<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;

it('passes when storefront search intent manifest is valid', function (): void {
    $themeRoot = realpath(base_path('../ovs-shopify-theme'));
    if ($themeRoot === false) {
        test()->markTestSkipped('ovs-shopify-theme sibling checkout not available (set OVS_SHOPIFY_THEME_PATH).');
    }

    Artisan::call('shopify:storefront-search-intent-manifest-verify', [
        '--theme-path' => $themeRoot,
    ]);

    expect(Artisan::output())->toContain('Manifest OK');
})->group('storefront', 'manifest', 'search-intent');

it('reports flagged cases without failing by default', function (): void {
    $themeRoot = realpath(base_path('../ovs-shopify-theme'));
    if ($themeRoot === false) {
        test()->markTestSkipped('ovs-shopify-theme sibling checkout not available.');
    }

    $manifestPath = $themeRoot.'/docs/storefront-search-intent.manifest.json';
    $original = file_get_contents($manifestPath);
    expect($original)->not->toBeFalse();

    $manifest = json_decode((string) $original, true, 512, JSON_THROW_ON_ERROR);
    $flagReason = 'E2E fixture operator review';
    $manifest['submitCases'][0]['regressionReview'] = [
        'status' => 'flagged',
        'reason' => $flagReason,
        'flaggedAt' => '2026-11-04',
    ];
    file_put_contents($manifestPath, json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");

    try {
        $exitCode = Artisan::call('shopify:storefront-search-intent-manifest-verify', [
            '--theme-path' => $themeRoot,
        ]);
        $firstOutput = Artisan::output();

        expect($exitCode)->toBe(0);
        expect($firstOutput)->toContain('Operator-flagged cases');
        expect($firstOutput)->toContain($flagReason);

        $strictExit = Artisan::call('shopify:storefront-search-intent-manifest-verify', [
            '--theme-path' => $themeRoot,
            '--fail-on-flagged' => true,
        ]);
        expect($strictExit)->toBe(1);
        expect(Artisan::output())->toContain('--fail-on-flagged');
    } finally {
        file_put_contents($manifestPath, $original);
    }
})->group('storefront', 'manifest', 'search-intent');
