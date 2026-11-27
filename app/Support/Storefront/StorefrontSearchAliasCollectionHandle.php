<?php

declare(strict_types=1);

namespace App\Support\Storefront;

final class StorefrontSearchAliasCollectionHandle
{
    public const string DESTINATION_TYPE_COLLECTION = 'collection';

    /**
     * Shopify collection handle (lowercase alphanumeric + hyphens).
     */
    public static function isValidFormat(string $handle): bool
    {
        $trimmed = trim($handle);
        if ($trimmed === '' || mb_strlen($trimmed) > 255) {
            return false;
        }

        if (preg_match('#^https?://#i', $trimmed) === 1) {
            return false;
        }
        if (str_contains($trimmed, '://') || str_contains($trimmed, '..')) {
            return false;
        }
        if (str_starts_with($trimmed, '/') || str_starts_with($trimmed, 'javascript:')) {
            return false;
        }

        return preg_match('/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?$/', $trimmed) === 1;
    }

    public static function collectionPath(string $handle): string
    {
        return '/collections/'.trim($handle);
    }
}
