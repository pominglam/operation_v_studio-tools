<?php

declare(strict_types=1);

namespace App\Support\Storefront;

final class StorefrontSearchProductTokenQuery
{
    /**
     * Short kit/MS tokens that must use the MK index (Shopify passthrough misses EG/MG/PG ν titles).
     *
     * @var list<string>
     */
    public const array SHORT_MS_PRODUCT_TOKENS = [
        'nu',
        'zz',
    ];

    public static function minTokenLength(): int
    {
        return max(3, (int) config('storefront_search.product_token_min_length', 3));
    }

    public static function isProductTokenQuery(string $phraseKey): bool
    {
        $normalized = self::normalizePhraseKey($phraseKey);
        if ($normalized === '') {
            return false;
        }

        $preferred = StorefrontSearchMsSynonymCatalog::preferredProductToken($normalized);
        if ($preferred !== null) {
            $normalized = $preferred;
        } elseif (str_contains($normalized, ' ')) {
            return false;
        }

        if (strlen($normalized) < self::minTokenLength()) {
            return in_array($normalized, StorefrontSearchGradeKitQuery::GRADE_PREFIX_TOKENS, true)
                || in_array($normalized, self::SHORT_MS_PRODUCT_TOKENS, true);
        }

        // Preferred synonym token is the kit identity — do not block on the original multi-word guard phrase.
        if (StorefrontSearchProductTitleGuard::isGuardedPhraseKey($normalized)) {
            return false;
        }

        if (StorefrontSearchGradeOnlyBrowse::isGradeOnlyBrowsePhraseKey($normalized)) {
            return false;
        }

        if (self::isBroadAllowlistPhrase($normalized)) {
            return false;
        }

        if (self::isSeriesBrowseHopPhraseKey($normalized)) {
            return false;
        }

        if (StorefrontSearchSublineKitQuery::isMixedSublineKitQuery($normalized)) {
            return false;
        }

        if (StorefrontSearchGradeKitQuery::isMixedGradeKitQuery($normalized)) {
            return false;
        }

        return true;
    }

    public static function shopifyKitQuery(string $phraseKey): string
    {
        $token = self::filterPhraseKey($phraseKey);
        if ($token === '') {
            return $token;
        }

        if (str_contains($token, ' ') || self::looksLikeShopifySearchSyntax($token)) {
            return $token;
        }

        return '"'.$token.'"';
    }

    public static function filterPhraseKey(string $phraseKey): string
    {
        $normalized = self::normalizePhraseKey($phraseKey);
        $preferred = StorefrontSearchMsSynonymCatalog::preferredProductToken($normalized);
        if ($preferred === null) {
            return StorefrontSearchAliasKey::fromAlias($phraseKey);
        }

        // Keep multi-word customer phrases (e.g. "god gundam", "gundam x") for Shopify q /
        // index filter identity; preferred compact ids (gx9900) are poor search strings.
        if (str_contains($normalized, ' ')) {
            return $normalized;
        }

        if ($normalized !== $preferred && StorefrontSearchMsSynonymCatalog::hasExplicitKey($normalized)) {
            return $normalized;
        }

        return $preferred;
    }

    public static function normalizePhraseKey(string $phrase): string
    {
        $lower = mb_strtolower(trim($phrase));
        $lower = str_replace(['’', "'", 'ν', '-'], ['', '', 'nu', ' '], $lower);
        $lower = (string) preg_replace('/[^a-z0-9\s]/u', ' ', $lower);

        return trim((string) preg_replace('/\s+/u', ' ', $lower));
    }

    public static function isSeriesBrowseHopPhraseKey(string $phraseKey): bool
    {
        /** @var array<string, list<string>> $browseByHandle */
        $browseByHandle = config('storefront_search.series_browse_hop_keys_by_handle', []);

        foreach ($browseByHandle as $keys) {
            foreach ($keys as $key) {
                if (StorefrontSearchAliasKey::fromAlias($key) === $phraseKey) {
                    return true;
                }
            }
        }

        return false;
    }

    private static function isBroadAllowlistPhrase(string $phraseKey): bool
    {
        /** @var list<string> $allowlist */
        $allowlist = config('storefront_search.taxonomy_broad_allowlist', []);

        foreach ($allowlist as $term) {
            if (StorefrontSearchAliasKey::fromAlias($term) === $phraseKey) {
                return true;
            }
        }

        return false;
    }

    private static function looksLikeShopifySearchSyntax(string $trimmed): bool
    {
        return str_contains($trimmed, ':')
            || str_contains($trimmed, '*')
            || (str_starts_with($trimmed, '"') && str_ends_with($trimmed, '"'));
    }
}
