<?php

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$client = app(App\Contracts\Shopify\ShopifyAdminGraphQlClientInterface::class);

$query = <<<'GQL'
query {
  products(first: 3, query: "status:active") {
    edges {
      node {
        id
        title
        vendor
        metafields(first: 25) {
          edges {
            node {
              namespace
              key
              value
            }
          }
        }
      }
    }
  }
}
GQL;

echo json_encode($client->query($query), JSON_PRETTY_PRINT).PHP_EOL;
