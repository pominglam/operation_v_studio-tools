<?php

declare(strict_types=1);

namespace App\Support\Storefront;

/**
 * Algorithm v2: taxonomy-only queries → collection path (no product-name tokens).
 */
final class StorefrontSearchTaxonomyOnlyHop
{
    public static function destinationForPhraseKey(string $phraseKey): ?string
    {
        $normalized = self::normalize($phraseKey);
        if ($normalized === '') {
            return null;
        }

        /** @var array<string, string> $map */
        $map = config('storefront_search.taxonomy_only_collection_hops', []);
        if (isset($map[$normalized]) && is_string($map[$normalized]) && $map[$normalized] !== '') {
            return $map[$normalized];
        }

        // Token permutation for two-token brand+type (e.g. markers stedi already in map;
        // also try sorted join for unknown order).
        $tokens = preg_split('/\s+/u', $normalized, -1, PREG_SPLIT_NO_EMPTY);
        if (is_array($tokens) && count($tokens) === 2) {
            $swapped = $tokens[1].' '.$tokens[0];
            if (isset($map[$swapped]) && is_string($map[$swapped]) && $map[$swapped] !== '') {
                return $map[$swapped];
            }
        }

        return null;
    }

    private static function normalize(string $text): string
    {
        $lower = mb_strtolower(trim($text));
        $lower = str_replace(['’', "'", 'ν', '-'], ['', '', 'nu', ' '], $lower);
        $lower = (string) preg_replace('/[^a-z0-9\s]/u', ' ', $lower);

        return trim((string) preg_replace('/\s+/u', ' ', $lower));
    }
}
