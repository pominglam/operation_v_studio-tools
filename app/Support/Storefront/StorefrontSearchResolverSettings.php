<?php

declare(strict_types=1);

namespace App\Support\Storefront;

final class StorefrontSearchResolverSettings
{
    /**
     * @return array{active_mode: string, updated_at: string|null, updated_by: string|null}
     */
    public static function defaults(): array
    {
        return [
            'active_mode' => StorefrontSearchResolverMode::LegacyV2->value,
            'updated_at' => null,
            'updated_by' => null,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{active_mode: string, updated_at: string|null, updated_by: string|null}
     */
    public static function decodeStoredBody(array $payload): array
    {
        $mode = StorefrontSearchResolverMode::tryFromString(
            isset($payload['active_mode']) && is_string($payload['active_mode']) ? $payload['active_mode'] : null,
        );

        $updatedAt = isset($payload['updated_at']) && is_string($payload['updated_at']) ? $payload['updated_at'] : null;
        $updatedBy = isset($payload['updated_by']) && is_string($payload['updated_by']) ? $payload['updated_by'] : null;

        return [
            'active_mode' => $mode->value,
            'updated_at' => $updatedAt,
            'updated_by' => $updatedBy,
        ];
    }

    /**
     * @param  array{active_mode: string, updated_at: string|null, updated_by: string|null}  $settings
     */
    public static function encode(array $settings): string
    {
        return json_encode($settings, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }
}
