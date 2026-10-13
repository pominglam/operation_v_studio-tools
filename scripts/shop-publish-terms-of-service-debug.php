<?php

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$domain = (string) config('shopify.store_domain');
$version = (string) config('shopify.api_version');
$token = app(App\Contracts\Shopify\ShopifyAdminAccessTokenProviderInterface::class)->currentAccessToken();
$body = trim((string) file_get_contents(__DIR__.'/../docs/planning/terms-of-service-published-body.html'));

$mutation = <<<'GQL'
mutation shopPolicyUpdate($shopPolicy: ShopPolicyInput!) {
  shopPolicyUpdate(shopPolicy: $shopPolicy) {
    shopPolicy { id title url type }
    userErrors { field message code }
  }
}
GQL;

$payload = json_encode([
    'query' => $mutation,
    'variables' => [
        'shopPolicy' => [
            'type' => 'TERMS_OF_SERVICE',
            'body' => $body,
        ],
    ],
]);

$ch = curl_init("https://{$domain}/admin/api/{$version}/graphql.json");
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => $payload,
    CURLOPT_HTTPHEADER => [
        'Content-Type: application/json',
        'X-Shopify-Access-Token: '.$token,
    ],
]);
$raw = curl_exec($ch);
curl_close($ch);
echo $raw.PHP_EOL;
