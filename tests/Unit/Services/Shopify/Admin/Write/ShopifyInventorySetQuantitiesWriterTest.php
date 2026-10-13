<?php

declare(strict_types=1);

use App\Contracts\Shopify\ShopifyAdminGraphQlClientInterface;
use App\Services\Shopify\Admin\Write\ShopifyInventorySetQuantitiesWriter;
use Tests\TestCase;

uses(TestCase::class);

it('sends a quantity payload supported by the configured Shopify API version', function (): void {
    config(['shopify.oauth_scopes' => 'write_inventory']);

    $client = new class implements ShopifyAdminGraphQlClientInterface
    {
        public string $graphql = '';

        /** @var array<string, mixed> */
        public array $variables = [];

        public function query(string $graphql, array $variables = []): array
        {
            $this->graphql = $graphql;
            $this->variables = $variables;

            return [
                'data' => [
                    'inventorySetQuantities' => [
                        'inventoryAdjustmentGroup' => ['reason' => 'correction'],
                        'userErrors' => [],
                    ],
                ],
            ];
        }
    };
    $this->app->instance(ShopifyAdminGraphQlClientInterface::class, $client);

    $result = app(ShopifyInventorySetQuantitiesWriter::class)->setAvailableAtLocation(
        'gid://shopify/Location/1',
        [['inventory_item_gid' => 'gid://shopify/InventoryItem/2', 'quantity' => 7]],
    );

    expect($result)->toMatchArray(['pushed' => 1, 'failed' => 0])
        ->and($client->graphql)->toContain('@idempotent(key: $idempotencyKey)')
        ->and($client->variables['idempotencyKey'])->toBeString()->not->toBeEmpty()
        ->and($client->variables['input'])->not->toHaveKey('ignoreCompareQuantity')
        ->and($client->variables['input']['quantities'])->toBe([[
            'inventoryItemId' => 'gid://shopify/InventoryItem/2',
            'locationId' => 'gid://shopify/Location/1',
            'quantity' => 7,
            'changeFromQuantity' => null,
        ]]);
});
