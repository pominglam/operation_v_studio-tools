<?php

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$client = app(App\Contracts\Shopify\ShopifyAdminGraphQlClientInterface::class);

$query = <<<'GQL'
query {
  shop {
    id
    name
    description
    primaryDomain { url }
    titleTag: metafield(namespace: "global", key: "title_tag") { value }
    descriptionTag: metafield(namespace: "global", key: "description_tag") { value }
  }
}
GQL;

echo json_encode($client->query($query), JSON_PRETTY_PRINT).PHP_EOL;
