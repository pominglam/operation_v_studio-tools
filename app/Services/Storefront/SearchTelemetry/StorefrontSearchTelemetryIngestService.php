<?php

declare(strict_types=1);

namespace App\Services\Storefront\SearchTelemetry;

use App\Models\StorefrontSearchTelemetryEvent;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

final class StorefrontSearchTelemetryIngestService
{
    /**
     * @param  list<array<string, mixed>>  $events
     * @return array{accepted: int}
     */
    public function ingest(array $events): array
    {
        $accepted = 0;

        foreach ($events as $event) {
            if (! $this->persistEvent($event)) {
                continue;
            }
            $accepted++;
        }

        return ['accepted' => $accepted];
    }

    /**
     * @param  array<string, mixed>  $event
     */
    private function persistEvent(array $event): bool
    {
        $type = strtolower(trim((string) ($event['event_type'] ?? '')));
        if (! in_array($type, ['submit', 'results', 'click'], true)) {
            return false;
        }

        $sessionUuid = trim((string) ($event['session_uuid'] ?? ''));
        $eventUuid = trim((string) ($event['event_uuid'] ?? ''));
        if (! Str::isUuid($sessionUuid) || ! Str::isUuid($eventUuid)) {
            return false;
        }

        $rawQuery = mb_substr(trim((string) ($event['raw_query'] ?? '')), 0, 512);
        if ($rawQuery === '') {
            return false;
        }

        $resolverPayload = $event['resolver_payload'] ?? null;
        if ($resolverPayload !== null && ! is_array($resolverPayload)) {
            $resolverPayload = null;
        }

        StorefrontSearchTelemetryEvent::query()->create([
            'event_uuid' => $eventUuid,
            'session_uuid' => $sessionUuid,
            'event_type' => $type,
            'raw_query' => $rawQuery,
            'shopify_q' => $this->nullableString($event['shopify_q'] ?? null, 512),
            'results_count' => $this->nullableInt($event['results_count'] ?? null),
            'resolver_strategy' => $this->nullableString($event['resolver_strategy'] ?? null, 64),
            'resolver_payload' => $resolverPayload,
            'destination_path' => $this->nullableString($event['destination_path'] ?? null, 512),
            'product_handle' => $this->nullableString($event['product_handle'] ?? null, 255),
            'click_position' => $this->nullableInt($event['click_position'] ?? null),
            'source' => $this->nullableString($event['source'] ?? null, 64),
        ]);

        Log::channel('external_api')->info('storefront_search_telemetry', [
            'event_type' => $type,
            'session_uuid' => $sessionUuid,
            'raw_query' => $rawQuery,
            'results_count' => $event['results_count'] ?? null,
            'resolver_strategy' => $event['resolver_strategy'] ?? null,
        ]);

        return true;
    }

    private function nullableString(mixed $value, int $max): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $trimmed = trim($value);
        if ($trimmed === '') {
            return null;
        }

        return mb_substr($trimmed, 0, $max);
    }

    private function nullableInt(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (! is_numeric($value)) {
            return null;
        }

        return max(0, (int) $value);
    }
}
