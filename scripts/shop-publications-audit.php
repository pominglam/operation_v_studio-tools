<?php

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$client = app(App\Contracts\Shopify\ShopifyAdminGraphQlClientInterface::class);

$query = <<<'GQL'
query ($first: Int!, $after: String) {
  publications(first: $first, after: $after) {
    nodes {
      id
      name
      catalog { title }
      autoPublish
    }
    pageInfo { hasNextPage endCursor }
  }
}
GQL;

$after = null;
$all = [];
do {
    $resp = $client->query($query, ['first' => 50, 'after' => $after]);
    $conn = $resp['data']['publications'] ?? null;
    if (! is_array($conn)) {
        break;
    }
    foreach ($conn['nodes'] ?? [] as $node) {
        if (is_array($node)) {
            $all[] = $node;
        }
    }
    $pageInfo = is_array($conn['pageInfo'] ?? null) ? $conn['pageInfo'] : [];
    $after = ($pageInfo['hasNextPage'] ?? false) && is_string($pageInfo['endCursor'] ?? null)
        ? $pageInfo['endCursor']
        : null;
} while ($after !== null);

echo json_encode($all, JSON_PRETTY_PRINT).PHP_EOL;
