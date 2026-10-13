<?php

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$client = app(App\Contracts\Shopify\ShopifyAdminGraphQlClientInterface::class);

$query = <<<'GQL'
query {
  shop {
    name
    email
    contactEmail
  }
}
GQL;

echo json_encode($client->query($query, []), JSON_PRETTY_PRINT).PHP_EOL;

$restTerms = <<<'GQL'
query {
  shop {
    termsOfService {
      body
      title
      url
    }
  }
}
GQL;

try {
    echo json_encode($client->query($restTerms, []), JSON_PRETTY_PRINT).PHP_EOL;
} catch (Throwable $e) {
    echo 'termsOfService query error: '.$e->getMessage().PHP_EOL;
}
