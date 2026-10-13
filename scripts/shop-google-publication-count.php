<?php

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$client = app(App\Contracts\Shopify\ShopifyAdminGraphQlClientInterface::class);

$googlePub = 'gid://shopify/Publication/383443435601';

$query = <<<'GQL'
query ($pubId: ID!, $first: Int!) {
  publication(id: $pubId) {
    id
    name
    autoPublish
    products(first: $first) {
      nodes { id title }
    }
  }
}
GQL;

echo json_encode($client->query($query, ['pubId' => $googlePub, 'first' => 5]), JSON_PRETTY_PRINT).PHP_EOL;
