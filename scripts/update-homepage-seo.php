<?php

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$title = 'Montreal Gunpla & Gundam Model Kit Store | Operation V Studio';
$meta = 'Shop Gunpla and Gundam model kits online across Canada or visit our Montreal store for kits, tools, supplies, in-store pickup and build space.';

$client = app(App\Contracts\Shopify\ShopifyAdminGraphQlClientInterface::class);

$idQuery = <<<'GQL'
query {
  shop {
    id
    metafield(namespace: "global", key: "title_tag") { value }
    metafieldDescription: metafield(namespace: "global", key: "description_tag") { value }
  }
}
GQL;

$shop = $client->query($idQuery);
$shopId = $shop['data']['shop']['id'] ?? null;
if (! is_string($shopId) || $shopId === '') {
    fwrite(STDERR, "Missing shop id\n".json_encode($shop, JSON_PRETTY_PRINT).PHP_EOL);
    exit(1);
}

echo "Shop id: {$shopId}\n";
echo 'Before title_tag: '.($shop['data']['shop']['metafield']['value'] ?? '(none)')."\n";
echo 'Before description_tag: '.($shop['data']['shop']['metafieldDescription']['value'] ?? '(none)')."\n";

$metaMutation = <<<'GQL'
mutation metafieldsSet($metafields: [MetafieldsSetInput!]!) {
  metafieldsSet(metafields: $metafields) {
    metafields { namespace key value }
    userErrors { field message }
  }
}
GQL;

$metaResult = $client->query($metaMutation, [
    'metafields' => [
        [
            'ownerId' => $shopId,
            'namespace' => 'global',
            'key' => 'title_tag',
            'type' => 'single_line_text_field',
            'value' => $title,
        ],
        [
            'ownerId' => $shopId,
            'namespace' => 'global',
            'key' => 'description_tag',
            'type' => 'single_line_text_field',
            'value' => $meta,
        ],
    ],
]);

echo json_encode($metaResult, JSON_PRETTY_PRINT).PHP_EOL;

$descMutation = <<<'GQL'
mutation shopUpdate($input: ShopUpdateInput!) {
  shopUpdate(input: $input) {
    shop { description }
    userErrors { field message }
  }
}
GQL;

try {
    $descResult = $client->query($descMutation, ['input' => ['description' => $meta]]);
    echo json_encode($descResult, JSON_PRETTY_PRINT).PHP_EOL;
} catch (Throwable $e) {
    echo 'shopUpdate failed: '.$e->getMessage().PHP_EOL;
}
