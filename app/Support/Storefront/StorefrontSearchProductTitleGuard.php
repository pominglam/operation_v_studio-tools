<?php

declare(strict_types=1);

namespace App\Support\Storefront;

final class StorefrontSearchProductTitleGuard
{
    public static function isGuardedPhraseKey(string $phraseKey): bool
    {
        if ($phraseKey === '') {
            return false;
        }

        /** @var list<string> $guards */
        $guards = config('storefront_search.product_title_guard_phrases', []);
        foreach ($guards as $guard) {
            if (StorefrontSearchAliasKey::fromAlias($guard) === $phraseKey) {
                return true;
            }
        }

        return false;
    }

    public static function isTitleGuardStrategyPhraseKey(string $phraseKey): bool
    {
        if ($phraseKey === '') {
            return false;
        }

        /** @var list<string> $guards */
        $guards = config('storefront_search.product_title_guard_strategy_phrases', []);
        foreach ($guards as $guard) {
            if (StorefrontSearchAliasKey::fromAlias($guard) === $phraseKey) {
                return true;
            }
        }

        return false;
    }

    public static function titleMatches(string $productTitle, string $phraseKey): bool
    {
        $phraseKey = StorefrontSearchAliasKey::fromAlias($phraseKey);
        if ($phraseKey === '') {
            return true;
        }

        $normalizedTitle = self::normalizeTitle($productTitle);
        if ($normalizedTitle === '') {
            return false;
        }

        if ($phraseKey === 'god gundam') {
            return preg_match('/\bgod\b/u', $normalizedTitle) === 1
                || str_contains($normalizedTitle, 'burning gundam');
        }

        $tokens = preg_split('/\s+/u', $phraseKey, -1, PREG_SPLIT_NO_EMPTY);
        if (! is_array($tokens) || $tokens === []) {
            return true;
        }

        $words = self::titleWords($productTitle);
        foreach ($tokens as $token) {
            if (! in_array($token, $words, true)) {
                return false;
            }
        }

        return true;
    }

    private static function normalizeTitle(string $text): string
    {
        $lower = mb_strtolower(trim($text));
        $lower = str_replace(['’', "'", 'ν'], ['', '', 'nu'], $lower);
        $lower = (string) preg_replace('/[^a-z0-9\s]/u', ' ', $lower);

        return trim((string) preg_replace('/\s+/u', ' ', $lower));
    }

    /**
     * @return list<string>
     */
    private static function titleWords(string $title): array
    {
        $normalized = self::normalizeTitle($title);
        if ($normalized === '') {
            return [];
        }

        return array_values(array_filter(explode(' ', $normalized), static fn (string $word): bool => $word !== ''));
    }
}
