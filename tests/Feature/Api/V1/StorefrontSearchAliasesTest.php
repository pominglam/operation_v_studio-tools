<?php

declare(strict_types=1);

use App\Contracts\Storefront\StorefrontSearchAliasCollectionValidatorInterface;
use App\Models\StorefrontSearchAlias;
use App\Services\Storefront\SearchAliases\StorefrontSearchAliasPayloadBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    StorefrontSearchAlias::query()->delete();
});

it('lists aliases and rejects duplicate alias keys ignoring case', function (): void {
    StorefrontSearchAlias::query()->create([
        'alias' => 'snaa',
        'alias_key' => 'snaa',
        'canonical_query' => 'SNAA',
        'enabled' => true,
    ]);

    $this->getJson('/api/v1/storefront/search-aliases')
        ->assertOk()
        ->assertJsonPath('data.0.alias', 'snaa');

    $this->postJson('/api/v1/storefront/search-aliases', [
        'alias' => ' SNAA ',
        'canonical_query' => 'SNAA',
        'enabled' => true,
    ])->assertStatus(422);
});

it('previews normalization without shopify', function (): void {
    StorefrontSearchAlias::query()->create([
        'alias' => 'snaa',
        'alias_key' => 'snaa',
        'canonical_query' => 'SNAA',
        'enabled' => true,
    ]);

    $this->postJson('/api/v1/storefront/search-aliases/preview', ['query' => 'Snaa'])
        ->assertOk()
        ->assertJsonPath('data.normalized', 'SNAA')
        ->assertJsonPath('data.matched_alias', 'snaa');

    $this->postJson('/api/v1/storefront/search-aliases/preview', ['query' => 'snaa blade king'])
        ->assertOk()
        ->assertJsonPath('data.normalized', 'snaa blade king')
        ->assertJsonPath('data.matched_alias', null);
});

it('ignores disabled aliases in preview', function (): void {
    StorefrontSearchAlias::query()->create([
        'alias' => 'snaa',
        'alias_key' => 'snaa',
        'canonical_query' => 'SNAA',
        'enabled' => false,
    ]);

    $this->postJson('/api/v1/storefront/search-aliases/preview', ['query' => 'snaa'])
        ->assertOk()
        ->assertJsonPath('data.matched_alias', null)
        ->assertJsonPath('data.resolver_strategy', 'compositional_shelf')
        ->assertJsonPath('data.exact_destination', '/collections/snaa');
});

it('previews exact destination when alias routes to a collection', function (): void {
    StorefrontSearchAlias::query()->create([
        'alias' => 'snaa',
        'alias_key' => 'snaa',
        'canonical_query' => 'SNAA',
        'destination_type' => 'collection',
        'destination_value' => 'snaa',
        'enabled' => true,
    ]);

    $this->postJson('/api/v1/storefront/search-aliases/preview', ['query' => ' snaa '])
        ->assertOk()
        ->assertJsonPath('data.normalized', 'SNAA')
        ->assertJsonPath('data.matched_alias', 'snaa')
        ->assertJsonPath('data.exact_destination', '/collections/snaa');

    $this->postJson('/api/v1/storefront/search-aliases/preview', ['query' => 'snaa blade king'])
        ->assertOk()
        ->assertJsonPath('data.exact_destination', null);
});

it('rejects invalid collection handles and requires shopify collection', function (): void {
    $this->mock(StorefrontSearchAliasCollectionValidatorInterface::class, function ($mock): void {
        $mock->shouldReceive('assertCollectionAvailableOnOnlineStore')
            ->with('snaa')
            ->once();
    });

    $this->postJson('/api/v1/storefront/search-aliases', [
        'alias' => 'snaa',
        'canonical_query' => 'SNAA',
        'destination_type' => 'collection',
        'destination_value' => 'snaa',
        'enabled' => true,
    ])->assertCreated();

    $this->postJson('/api/v1/storefront/search-aliases', [
        'alias' => 'bad',
        'canonical_query' => 'BAD',
        'destination_type' => 'collection',
        'destination_value' => 'Not_A_Valid_Handle',
        'enabled' => true,
    ])->assertStatus(422);
});

it('marks publication stale when destination fields change', function (): void {
    $builder = app(StorefrontSearchAliasPayloadBuilder::class);

    StorefrontSearchAlias::query()->create([
        'alias' => 'snaa',
        'alias_key' => 'snaa',
        'canonical_query' => 'SNAA',
        'enabled' => true,
    ]);

    $published = $builder->buildPayload(
        StorefrontSearchAlias::query()->where('enabled', true)->get(),
    );

    \App\Models\StorefrontSearchAliasPublication::query()->create([
        'published_payload' => $published,
        'published_payload_hash' => $builder->hash($published),
        'published_at' => now(),
    ]);

    StorefrontSearchAlias::query()->where('alias_key', 'snaa')->update([
        'destination_type' => 'collection',
        'destination_value' => 'snaa',
    ]);

    $status = $this->getJson('/api/v1/storefront/search-aliases')
        ->assertOk()
        ->json('publication.status');

    expect($status)->toBe('changes_not_published');
});
