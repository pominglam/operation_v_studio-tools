<?php

declare(strict_types=1);

namespace App\Support\Storefront;

final class StorefrontSearchSublineKitQuery
{
    /** @var array<string, string> spoken / alias token => mk:subline slug */
    private const array SUBLINE_PREFIX_ALIASES = [
        'verka' => 'ver_ka',
        'ver_ka' => 'ver_ka',
    ];

    /** @var array<string, string> longest phrase first */
    private const array LEADING_SUBLINE_PHRASES = [
        'ver ka' => 'ver_ka',
    ];

    public static function isMixedSublineKitQuery(string $phraseKey): bool
    {
        return self::parse($phraseKey) !== null;
    }

    public static function shopifyKitQuery(string $phraseKey): string
    {
        $parsed = self::parse($phraseKey);
        if ($parsed === null) {
            return trim($phraseKey);
        }

        return $parsed['shopify_q'];
    }

    public static function filterPhraseKey(string $phraseKey): string
    {
        $parsed = self::parse($phraseKey);

        return $parsed !== null ? $parsed['filter_phrase_key'] : StorefrontSearchGradeKitQuery::normalizePhraseKey($phraseKey);
    }

    /**
     * @return array{shopify_q: string, filter_phrase_key: string, subline_token: string}|null
     */
    public static function parse(string $phraseKey): ?array
    {
        $normalized = StorefrontSearchGradeKitQuery::normalizePhraseKey($phraseKey);
        if ($normalized === '') {
            return null;
        }

        foreach (self::leadingSublinePhrasesByLength() as $phrase => $sublineToken) {
            if ($normalized === $phrase) {
                return null;
            }
            if (str_starts_with($normalized, $phrase.' ')) {
                $productPart = trim(substr($normalized, strlen($phrase) + 1));
                $productTokens = self::tokensFromNormalized($productPart);
                if ($productTokens === []) {
                    return null;
                }

                return self::parsedRow($sublineToken, $productTokens);
            }
        }

        $tokens = self::tokensFromNormalized($normalized);
        if (count($tokens) < 2) {
            return null;
        }

        $alias = self::SUBLINE_PREFIX_ALIASES[$tokens[0]] ?? null;
        if ($alias === null) {
            return null;
        }

        return self::parsedRow($alias, array_slice($tokens, 1));
    }

    public static function titleMatches(string $productTitle, string $phraseKey, ?string $mkSublineCsv = null): bool
    {
        $filterKey = self::filterPhraseKey($phraseKey);
        $tokens = self::tokensFromNormalized($filterKey);
        if (count($tokens) < 2) {
            return true;
        }

        $subline = $tokens[0];
        $rest = array_slice($tokens, 1);
        if ($subline === '' || $rest === []) {
            return true;
        }

        if (! self::rowHasSubline($mkSublineCsv, $subline) && ! self::titleHintsSubline($productTitle, $subline)) {
            return false;
        }

        $normalizedTitle = StorefrontSearchGradeKitQuery::normalizePhraseKey($productTitle);
        if ($normalizedTitle === '') {
            return false;
        }

        foreach ($rest as $token) {
            if ($token === '') {
                continue;
            }
            if (! self::titleContainsProductToken($normalizedTitle, $token)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  list<string>  $productTokens
     * @return array{shopify_q: string, filter_phrase_key: string, subline_token: string}
     */
    private static function parsedRow(string $sublineToken, array $productTokens): array
    {
        $productPart = implode(' ', $productTokens);
        $shopifyQ = self::shopifyProductQueryForSubline($sublineToken, $productPart);

        return [
            'subline_token' => $sublineToken,
            'shopify_q' => $shopifyQ,
            'filter_phrase_key' => $sublineToken.' '.$productPart,
        ];
    }

    public static function shopifyProductQueryForSubline(string $sublineToken, string $productPart): string
    {
        $normalized = StorefrontSearchGradeKitQuery::normalizePhraseKey($productPart);
        if ($sublineToken === 'ver_ka' && $normalized === 'nu') {
            return 'nu ver ka';
        }
        if ($normalized === 'nu') {
            return 'nu gundam';
        }

        if (StorefrontSearchGradeKitQuery::needsShortTokenPhraseShopifyQuery($productPart)) {
            return $sublineToken.' '.$productPart;
        }

        return $productPart;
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
    private static function leadingSublinePhrasesByLength(): array
    {
        $phrases = self::LEADING_SUBLINE_PHRASES;
        uksort($phrases, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));

        return $phrases;
    }

    private static function rowHasSubline(?string $mkSublineCsv, string $subline): bool
    {
        $csv = trim((string) $mkSublineCsv);
        if ($csv === '') {
            return false;
        }

        foreach (explode(',', $csv) as $part) {
            if (trim($part) === $subline) {
                return true;
            }
        }

        return false;
    }

    private static function titleContainsProductToken(string $normalizedTitle, string $token): bool
    {
        if ($token === 'nu') {
            if (StorefrontSearchGradeKitQuery::titleContainsTokenPublic($normalizedTitle, 'nu')) {
                return true;
            }

            return str_contains($normalizedTitle, 'rx 93') || str_contains($normalizedTitle, 'rx-93');
        }

        return StorefrontSearchGradeKitQuery::titleContainsTokenPublic($normalizedTitle, $token);
    }

    private static function titleHintsSubline(string $productTitle, string $subline): bool
    {
        if ($subline !== 'ver_ka') {
            return false;
        }

        $norm = StorefrontSearchGradeKitQuery::normalizePhraseKey($productTitle);

        return str_contains($norm, 'ver ka') || str_contains($norm, 'verka');
    }
}
