<?php

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$key = config('storefront_search.telemetry.public_key');
if (! is_string($key) || trim($key) === '') {
    fwrite(STDERR, "telemetry public key not configured\n");
    exit(1);
}

$session = (string) Str::uuid();
$submitUuid = (string) Str::uuid();

$response = Illuminate\Support\Facades\Http::withHeaders([
    'X-Storefront-Search-Telemetry-Key' => trim($key),
])->post(rtrim((string) config('app.url'), '/').'/api/v1/storefront/search-telemetry', [
    'events' => [
        [
            'event_uuid' => $submitUuid,
            'session_uuid' => $session,
            'event_type' => 'submit',
            'raw_query' => 'smoke telemetry ingest',
            'shopify_q' => 'smoke telemetry ingest',
            'resolver_strategy' => 'phrase_shape',
            'destination_path' => '/search',
            'source' => 'smoke-script',
        ],
        [
            'event_uuid' => (string) Str::uuid(),
            'session_uuid' => $session,
            'event_type' => 'results',
            'raw_query' => 'smoke telemetry ingest',
            'results_count' => 3,
            'source' => 'smoke-script',
        ],
    ],
]);

$ok = $response->successful();
$row = App\Models\StorefrontSearchTelemetryEvent::query()
    ->where('event_uuid', $submitUuid)
    ->first();

echo json_encode([
    'http_status' => $response->status(),
    'db_row_found' => $row !== null,
    'event_type' => $row?->event_type,
    'raw_query' => $row?->raw_query,
], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT).PHP_EOL;

exit($ok && $row !== null ? 0 : 1);
