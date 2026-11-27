<?php

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$result = app(App\Services\Storefront\SearchAliases\StorefrontSearchAliasPublishService::class)->publish();

echo json_encode([
    'theme_ids' => $result['theme_ids'],
    'published_at' => $result['published_at'],
    'alias_count' => count($result['payload']['aliases'] ?? []),
], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT).PHP_EOL;
