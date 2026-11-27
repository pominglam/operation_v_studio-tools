<?php

declare(strict_types=1);

use App\Contracts\Shopify\ShopifyAdminGraphQlClientInterface;
use App\Services\Shopify\Admin\GraphQl\ShopifyAdminGraphQlMutations;

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

/** @var list<string> $handles in display order */
$handles = [
    'hgtb-1144-zaku-i-gundam-thunderbolt-ver',
    '30mm-daemon-x-machina-ts-the-unspeakable',
    'rg-1144-sazabi',
    'rg-1144-36-rx-93-n2-hi-v-gundam',
];

$client = app(ShopifyAdminGraphQlClientInterface::class);

$collectionQuery = <<<'GQL'
query HomepageFeaturedCollection {
  collectionByHandle(handle: "homepage-featured") {
    id
    title
    ruleSet {
      appliedDisjunctively
      rules {
        column
        relation
        condition
      }
    }
    products(first: 50) {
      edges {
        node {
          id
          handle
        }
      }
    }
  }
}
GQL;

$collectionResponse = $client->query($collectionQuery, []);
$collection = $collectionResponse['data']['collectionByHandle'] ?? null;
if (! is_array($collection) || empty($collection['id'])) {
    fwrite(STDERR, "Collection homepage-featured not found\n");
    exit(1);
}

$collectionGid = (string) $collection['id'];
echo 'Collection: '.($collection['title'] ?? '')." ({$collectionGid})\n";
if (! empty($collection['ruleSet']['rules'])) {
    echo "Smart collection rules — manual product swap not supported via productsToJoin.\n";
    echo json_encode($collection['ruleSet'], JSON_PRETTY_PRINT)."\n";
    exit(2);
}
/** @var list<string> $currentGids */
$currentGids = [];
foreach ($collection['products']['edges'] ?? [] as $edge) {
    $id = $edge['node']['id'] ?? null;
    if (is_string($id) && $id !== '') {
        $currentGids[] = $id;
    }
}

$productGids = [];
foreach ($handles as $handle) {
    $productQuery = <<<'GQL'
query ProductByHandle($handle: String!) {
  productByHandle(handle: $handle) {
    id
    title
    handle
  }
}
GQL;
    $productResponse = $client->query($productQuery, ['handle' => $handle]);
    $product = $productResponse['data']['productByHandle'] ?? null;
    if (! is_array($product) || empty($product['id'])) {
        fwrite(STDERR, "Product not found for handle: {$handle}\n");
        exit(1);
    }
    $productGids[] = (string) $product['id'];
    echo "Resolved {$handle} => {$product['title']}\n";
}

$toLeave = array_values(array_diff($currentGids, $productGids));
$toJoin = array_values(array_diff($productGids, $currentGids));

if ($toLeave !== []) {
    $removeMutation = <<<'GQL'
mutation RemoveFromHomepageFeatured($id: ID!, $productIds: [ID!]!) {
  collectionRemoveProducts(id: $id, productIds: $productIds) {
    userErrors { field message }
  }
}
GQL;
    $removeResponse = $client->query($removeMutation, [
        'id' => $collectionGid,
        'productIds' => $toLeave,
    ]);
    $errors = $removeResponse['data']['collectionRemoveProducts']['userErrors'] ?? [];
    if (is_array($errors) && $errors !== []) {
        fwrite(STDERR, json_encode($errors, JSON_PRETTY_PRINT)."\n");
        exit(1);
    }
    echo 'Removed '.count($toLeave)." products\n";
}

if ($toJoin !== []) {
    $addMutation = <<<'GQL'
mutation AddToHomepageFeatured($id: ID!, $productIds: [ID!]!) {
  collectionAddProducts(id: $id, productIds: $productIds) {
    userErrors { field message }
  }
}
GQL;
    $addResponse = $client->query($addMutation, [
        'id' => $collectionGid,
        'productIds' => $toJoin,
    ]);
    $errors = $addResponse['data']['collectionAddProducts']['userErrors'] ?? [];
    if (is_array($errors) && $errors !== []) {
        fwrite(STDERR, json_encode($errors, JSON_PRETTY_PRINT)."\n");
        exit(1);
    }
    echo 'Added '.count($toJoin)." products\n";
}

$moves = [];
foreach ($productGids as $index => $gid) {
    $moves[] = [
        'id' => $gid,
        'newPosition' => (string) $index,
    ];
}

$reorderResponse = $client->query(ShopifyAdminGraphQlMutations::COLLECTION_REORDER_PRODUCTS, [
    'id' => $collectionGid,
    'moves' => $moves,
]);

$reorderErrors = $reorderResponse['data']['collectionReorderProducts']['userErrors'] ?? [];
if (is_array($reorderErrors) && $reorderErrors !== []) {
    fwrite(STDERR, json_encode($reorderErrors, JSON_PRETTY_PRINT)."\n");
    exit(1);
}

echo 'Reordered '.count($moves)." products on homepage-featured ({$collectionGid})\n";
