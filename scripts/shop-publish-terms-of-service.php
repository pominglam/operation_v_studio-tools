<?php

declare(strict_types=1);

use App\Contracts\Shopify\ShopifyAdminGraphQlClientInterface;
use App\Exceptions\Shopify\ShopifyGraphQlException;
use App\Services\Shopify\Admin\GraphQl\ShopifyAdminGraphQlMutations;

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$bodyPath = __DIR__.'/../docs/planning/terms-of-service-published-body.html';
if (! is_readable($bodyPath)) {
    fwrite(STDERR, "Missing body file: {$bodyPath}\n");
    exit(1);
}

$body = trim((string) file_get_contents($bodyPath));
if ($body === '') {
    fwrite(STDERR, "Empty policy body\n");
    exit(1);
}

$client = app(ShopifyAdminGraphQlClientInterface::class);

$response = $client->query(ShopifyAdminGraphQlMutations::SHOP_POLICY_UPDATE, [
    'shopPolicy' => [
        'type' => 'TERMS_OF_SERVICE',
        'body' => $body,
    ],
]);

$payload = is_array($response['data']['shopPolicyUpdate'] ?? null)
    ? $response['data']['shopPolicyUpdate']
    : null;
if ($payload === null) {
    throw new ShopifyGraphQlException('shopPolicyUpdate returned no payload.');
}

/** @var array<int, array{message?: mixed}> $userErrors */
$userErrors = is_array($payload['userErrors'] ?? null) ? $payload['userErrors'] : [];
if ($userErrors !== []) {
    fwrite(STDERR, json_encode($userErrors, JSON_PRETTY_PRINT).PHP_EOL);
    exit(1);
}

echo json_encode($payload['shopPolicy'] ?? null, JSON_PRETTY_PRINT).PHP_EOL;
