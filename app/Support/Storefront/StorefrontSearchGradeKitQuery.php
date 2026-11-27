<?php

declare(strict_types=1);

namespace App\Support\Storefront;

final class StorefrontSearchGradeKitQuery
{
    /** @var list<string> */
    public const array GRADE_PREFIX_TOKENS = [
        'eg',
        'hg',
        'hgbf',
        'hguc',
        'mg',
        'mgex',
        'mgsd',
        'pg',
        'rg',
        'sd',
    ];

    /** @var array<string, string> longest phrases first (normalized phrase => grade token) */
    private const array LEADING_GRADE_PHRASES = [
        'real grade' => 'rg',
        'high grade' => 'hg',
        'master grade' => 'mg',
        'perfect grade' => 'pg',
        'entry grade' => 'eg',
    ];

    public static function isMixedGradeKitQuery(string $phraseKey): bool
    {
        return self::parse($phraseKey) !== null;
    }

    public static function shopifyKitQuery(string $phraseKey): string
    {
        $parsed = self::parse($phraseKey);
        if ($parsed === null) {
            return trim($phraseKey);
        }

        if (self::needsPhraseShopifyQuery($parsed['shopify_q'])) {
            return $parsed['filter_phrase_key'];
        }

        return $parsed['shopify_q'];
    }

    public static function filterPhraseKey(string $phraseKey): string
    {
        $parsed = self::parse($phraseKey);

        return $parsed !== null ? $parsed['filter_phrase_key'] : self::normalizeText($phraseKey);
    }

    /**
     * @return array{shopify_q: string, filter_phrase_key: string, grade_token: string}|null
     */
    public static function parse(string $phraseKey): ?array
    {
        $normalized = self::normalizeText($phraseKey);
        if ($normalized === '') {
            return null;
        }

        foreach (self::leadingGradePhrasesByLength() as $phrase => $gradeToken) {
            if ($normalized === $phrase) {
                return null;
            }
            if (str_starts_with($normalized, $phrase.' ')) {
                $productPart = trim(substr($normalized, strlen($phrase) + 1));
                $productTokens = self::tokensFromNormalized($productPart);
                if ($productTokens === []) {
                    return null;
                }

                return [
                    'grade_token' => $gradeToken,
                    'shopify_q' => implode(' ', $productTokens),
                    'filter_phrase_key' => $gradeToken.' '.implode(' ', $productTokens),
                ];
            }
        }

        $tokens = self::tokensFromNormalized($normalized);
        if (count($tokens) < 2) {
            return null;
        }

        // Leading grade abbrev: "hg nu", "mg guncannon"
        if (in_array($tokens[0], self::GRADE_PREFIX_TOKENS, true)) {
            $grade = $tokens[0];
            $rest = array_slice($tokens, 1);

            return [
                'grade_token' => $grade,
                'shopify_q' => implode(' ', $rest),
                'filter_phrase_key' => $grade.' '.implode(' ', $rest),
            ];
        }

        // Trailing spoken grade: "nu real grade"
        foreach (self::leadingGradePhrasesByLength() as $phrase => $gradeToken) {
            $suffix = ' '.$phrase;
            if (str_ends_with($normalized, $suffix)) {
                $productPart = trim(substr($normalized, 0, -strlen($suffix)));
                $productTokens = self::tokensFromNormalized($productPart);
                if ($productTokens === []) {
                    return null;
                }

                return [
                    'grade_token' => $gradeToken,
                    'shopify_q' => implode(' ', $productTokens),
                    'filter_phrase_key' => $gradeToken.' '.implode(' ', $productTokens),
                ];
            }
        }

        // Trailing grade abbrev: "nu hg", "guncannon mg" (order-independent)
        $last = $tokens[count($tokens) - 1];
        if (in_array($last, self::GRADE_PREFIX_TOKENS, true)) {
            $rest = array_slice($tokens, 0, -1);
            if ($rest === []) {
                return null;
            }

            return [
                'grade_token' => $last,
                'shopify_q' => implode(' ', $rest),
                'filter_phrase_key' => $last.' '.implode(' ', $rest),
            ];
        }

        return null;
    }

    public static function normalizePhraseKey(string $text): string
    {
        return self::normalizeText($text);
    }

    public static function needsShortTokenPhraseShopifyQuery(string $productQuery): bool
    {
        return self::needsPhraseShopifyQuery($productQuery);
    }

    public static function titleContainsTokenPublic(string $normalizedTitle, string $token): bool
    {
        return self::titleContainsToken($normalizedTitle, $token);
    }

    public static function productGuardPhraseFromGradeKitFilterKey(string $filterPhraseKey): ?string
    {
        $tokens = self::tokensFromNormalized(self::normalizeText($filterPhraseKey));
        if (count($tokens) < 2 || ! in_array($tokens[0], self::GRADE_PREFIX_TOKENS, true)) {
            return null;
        }

        $productPhrase = implode(' ', array_slice($tokens, 1));
        if ($productPhrase === '' || ! self::isConfiguredProductGuardPhrase($productPhrase)) {
            return null;
        }

        return $productPhrase;
    }

    public static function titleMatches(string $productTitle, string $phraseKey, ?string $mkGradeSlug = null): bool
    {
        $filterKey = self::filterPhraseKey($phraseKey);
        $tokens = self::tokensFromNormalized($filterKey);
        if (count($tokens) < 2) {
            return true;
        }

        $grade = $tokens[0];
        $rest = array_slice($tokens, 1);
        if ($grade === '' || $rest === []) {
            return true;
        }

        $normalizedTitle = self::normalizeText($productTitle);
        if ($normalizedTitle === '') {
            return false;
        }

        $mkGradeSlug = self::normalizeText($mkGradeSlug ?? '');
        if ($mkGradeSlug !== '') {
            if ($mkGradeSlug !== $grade) {
                return false;
            }
        } elseif (! self::titleContainsGrade($productTitle, $grade)) {
            return false;
        }

        $productPhrase = implode(' ', $rest);
        if (self::isConfiguredProductGuardPhrase($productPhrase)) {
            return StorefrontSearchProductTitleGuard::titleMatches($productTitle, $productPhrase);
        }

        foreach ($rest as $token) {
            if ($token === '') {
                continue;
            }
            if (! self::titleContainsToken($normalizedTitle, $token)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return list<string>
     */
    private static function tokensFromNormalized(string $normalized): array
    {
        return $normalized === ''
            ? []
            : array_values(array_filter(explode(' ', $normalized), static fn (string $t): bool => $t !== ''));
    }

    /**
     * @return array<string, string>
     */
    private static function leadingGradePhrasesByLength(): array
    {
        $phrases = self::LEADING_GRADE_PHRASES;
        uksort($phrases, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));

        return $phrases;
    }

    private static function normalizeText(string $text): string
    {
        $lower = mb_strtolower(trim($text));
        // Hyphen is a word break (z-gundam → z gundam).
        $lower = str_replace(['’', "'", 'ν', '-'], ['', '', 'nu', ' '], $lower);
        $lower = (string) preg_replace('/[^a-z0-9\s]/u', ' ', $lower);

        return trim((string) preg_replace('/\s+/u', ' ', $lower));
    }

    private static function titleContainsGrade(string $productTitle, string $gradeKey): bool
    {
        $pattern = '/\b'.preg_quote($gradeKey, '/').'\b/u';

        return preg_match($pattern, self::normalizeText($productTitle)) === 1;
    }

    private static function isConfiguredProductGuardPhrase(string $phrase): bool
    {
        $key = self::normalizeText($phrase);
        if ($key === '') {
            return false;
        }

        /** @var list<string> $guards */
        $guards = config('storefront_search.product_title_guard_phrases', []);
        foreach ($guards as $guard) {
            if (self::normalizeText($guard) === $key) {
                return true;
            }
        }

        return false;
    }

    private static function needsPhraseShopifyQuery(string $productQuery): bool
    {
        $tokens = self::tokensFromNormalized(self::normalizeText($productQuery));

        if (count($tokens) !== 1) {
            return false;
        }

        return strlen($tokens[0]) <= 4;
    }

    private static function titleContainsToken(string $normalizedTitle, string $token): bool
    {
        if (str_contains($normalizedTitle, $token)) {
            return true;
        }

        $pattern = '/\b'.preg_quote($token, '/').'\b/u';

        return preg_match($pattern, $normalizedTitle) === 1;
    }
}
