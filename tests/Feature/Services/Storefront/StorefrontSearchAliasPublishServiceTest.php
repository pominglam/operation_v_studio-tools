<?php

declare(strict_types=1);

use App\Contracts\Shopify\ShopifyAdminGraphQlClientInterface;
use App\Models\StorefrontSearchAliasPublication;
use App\Services\Storefront\SearchAliases\Exceptions\StorefrontSearchAliasPublishException;
use App\Services\Storefront\SearchAliases\StorefrontSearchAliasPublishService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('preserves last-good publication when shopify upsert fails', function (): void {
    StorefrontSearchAliasPublication::query()->create([
        'published_payload' => ['snaa' => 'SNAA'],
        'published_payload_hash' => hash('sha256', json_encode(['snaa' => 'SNAA'], JSON_THROW_ON_ERROR)),
        'published_at' => now(),
        'last_publish_error' => null,
    ]);

    $this->mock(ShopifyAdminGraphQlClientInterface::class, function ($mock): void {
        $mock->shouldReceive('query')->andReturn([
            'data' => [
                'themeFilesUpsert' => [
                    'userErrors' => [['message' => 'boom']],
                ],
            ],
        ]);
    });

    expect(fn () => app(StorefrontSearchAliasPublishService::class)->publish())
        ->toThrow(StorefrontSearchAliasPublishException::class);

    $latest = StorefrontSearchAliasPublication::query()->orderByDesc('id')->first();
    expect($latest)->not->toBeNull();
    expect($latest->published_payload)->toBe(['snaa' => 'SNAA']);
    expect($latest->last_publish_error)->toContain('boom');
    expect(StorefrontSearchAliasPublication::query()->count())->toBe(1);
});
