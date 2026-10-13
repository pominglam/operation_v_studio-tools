<?php

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$client = app(App\Contracts\Shopify\ShopifyAdminGraphQlClientInterface::class);

$queries = [
    'shopPolicies' => <<<'GQL'
query { shop { shopPolicies { type title body url } } }
GQL,
    'policySettings' => <<<'GQL'
query { shop { privacyPolicy { title body url } termsOfService { title body url } refundPolicy { title body url } shippingPolicy { title body url } } }
GQL,
];

foreach ($queries as $label => $q) {
    echo "=== {$label} ===\n";
    try {
        echo json_encode($client->query($q, []), JSON_PRETTY_PRINT).PHP_EOL;
    } catch (Throwable $e) {
        echo 'ERROR: '.$e->getMessage().PHP_EOL;
    }
}
