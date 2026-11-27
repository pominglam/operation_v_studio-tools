<?php

declare(strict_types=1);

namespace App\Services\Storefront\SearchAliases;

use App\DAL\StorefrontSearchAliases\StorefrontSearchAliasRepository;
use App\Models\StorefrontSearchAliasPublication;

final class StorefrontSearchAliasPublicationStatusService
{
    public function __construct(
        private readonly StorefrontSearchAliasRepository $aliases,
        private readonly StorefrontSearchAliasPayloadBuilder $payloadBuilder,
    ) {}

    /**
     * @return array{status: string, current_payload_hash: string|null, published_payload_hash: string|null, published_at: string|null, last_publish_error: string|null}
     */
    public function status(): array
    {
        $currentPayload = $this->payloadBuilder->buildPayload($this->aliases->listEnabled());
        $currentHash = $currentPayload['aliases'] === []
            ? null
            : $this->payloadBuilder->hash($currentPayload);

        $publication = StorefrontSearchAliasPublication::query()->orderByDesc('id')->first();

        $publishedHash = $publication?->published_payload_hash;
        $publishedAt = $publication?->published_at?->toIso8601String();
        $lastError = $publication?->last_publish_error;

        if ($lastError !== null && $lastError !== '') {
            return [
                'status' => 'publication_failed',
                'current_payload_hash' => $currentHash,
                'published_payload_hash' => $publishedHash,
                'published_at' => $publishedAt,
                'last_publish_error' => $lastError,
            ];
        }

        if ($publication === null || $publishedAt === null) {
            return [
                'status' => 'changes_not_published',
                'current_payload_hash' => $currentHash,
                'published_payload_hash' => $publishedHash,
                'published_at' => $publishedAt,
                'last_publish_error' => null,
            ];
        }

        if ($currentHash !== null && $currentHash === $publishedHash) {
            return [
                'status' => 'published',
                'current_payload_hash' => $currentHash,
                'published_payload_hash' => $publishedHash,
                'published_at' => $publishedAt,
                'last_publish_error' => null,
            ];
        }

        return [
            'status' => 'changes_not_published',
            'current_payload_hash' => $currentHash,
            'published_payload_hash' => $publishedHash,
            'published_at' => $publishedAt,
            'last_publish_error' => null,
        ];
    }
}
