<?php

declare(strict_types=1);

use App\Contracts\Shopify\ShopifyAdminGraphQlClientInterface;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$themeId = $argv[1] ?? '190542250065';
$filename = $argv[2] ?? 'templates/index.json';

$query = <<<'GQL'
query ThemeFile($themeId: ID!, $filenames: [String!]!) {
  theme(id: $themeId) {
    files(filenames: $filenames) {
      nodes {
        filename
        body {
          ... on OnlineStoreThemeFileBodyText { content }
        }
      }
    }
  }
}
GQL;

/** @var ShopifyAdminGraphQlClientInterface $client */
$client = $app->make(ShopifyAdminGraphQlClientInterface::class);
$response = $client->query($query, [
    'themeId' => 'gid://shopify/OnlineStoreTheme/'.$themeId,
    'filenames' => [$filename],
]);

echo $response['data']['theme']['files']['nodes'][0]['body']['content'] ?? '';
