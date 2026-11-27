<?php

declare(strict_types=1);

use App\Models\User;
use App\Services\Storefront\SearchIntent\StorefrontSearchResolverSettingsService;
use App\Support\Storefront\StorefrontSearchResolverMode;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('reads and updates storefront search resolver mode on maintenance API', function (): void {
    $user = User::factory()->create();

    $show = $this->actingAs($user)->getJson('/api/v1/maintenance/storefront-search-resolver');
    $show->assertOk();
    $show->assertJsonPath('data.active_mode', StorefrontSearchResolverMode::LegacyV2->value);
    expect($show->json('data.modes'))->toBeArray()->not->toBeEmpty();

    $put = $this->actingAs($user)->putJson('/api/v1/maintenance/storefront-search-resolver', [
        'active_mode' => StorefrontSearchResolverMode::TaxonomyV3->value,
    ]);
    $put->assertOk();
    $put->assertJsonPath('data.active_mode', StorefrontSearchResolverMode::TaxonomyV3->value);

    expect(app(StorefrontSearchResolverSettingsService::class)->activeMode())
        ->toBe(StorefrontSearchResolverMode::TaxonomyV3);
});

it('runs resolver compare regression via maintenance API', function (): void {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->postJson('/api/v1/maintenance/storefront-search-resolver/compare');
    $response->assertOk();
    $response->assertJsonStructure([
        'data' => [
            'legacy' => ['passed', 'failed'],
            'taxonomy_v3' => ['passed', 'failed'],
            'comparisons',
        ],
    ]);
});
