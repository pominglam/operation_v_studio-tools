<?php

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$domain = (string) config('shopify.store_domain');
$token = app(App\Contracts\Shopify\ShopifyAdminAccessTokenProviderInterface::class)->currentAccessToken();
$version = (string) config('shopify.api_version');

$url = "https://{$domain}/admin/api/{$version}/policies.json";
$ch = curl_init($url);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => [
        'X-Shopify-Access-Token: '.$token,
        'Content-Type: application/json',
    ],
    CURLOPT_TIMEOUT => 30,
]);
$body = curl_exec($ch);
$code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

echo "HTTP {$code}\n";
echo $body.PHP_EOL;
