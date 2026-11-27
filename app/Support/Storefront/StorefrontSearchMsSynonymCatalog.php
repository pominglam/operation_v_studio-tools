<?php

declare(strict_types=1);

namespace App\Support\Storefront;

/**
 * Catalog-wide MS nickname / orthography groups for product-token search recall.
 *
 * Generated data: config/storefront_search_ms_synonyms.php (scripts/build-ms-synonym-catalog.php).
 */
final class StorefrontSearchMsSynonymCatalog
{
    /** @var list<array{id: string, preferred: string, keys: list<string>, needles: list<string>}>|null */
    private static ?array $groups = null;

    /** @var array<string, array{id: string, preferred: string, keys: list<string>, needles: list<string>}>|null */
    private static ?array $byKey = null;

    /**
     * @return list<array{id: string, preferred: string, keys: list<string>, needles: list<string>}>
     */
    public static function groups(): array
    {
        if (self::$groups !== null) {
            return self::$groups;
        }

        /** @var list<array{id: string, preferred: string, keys: list<string>, needles: list<string>}> $loaded */
        $loaded = require config_path('storefront_search_ms_synonyms.php');
        self::$groups = $loaded;

        return self::$groups;
    }

    /**
     * @return list<array{id: string, preferred: string, keys: list<string>, needles: list<string>}>
     */
    public static function exportForLexicon(): array
    {
        return array_map(static fn (array $group): array => [
            'preferred' => $group['preferred'],
            'keys' => $group['keys'],
            'needles' => $group['needles'],
        ], self::groups());
    }

    public static function preferredProductToken(string $phraseKey): ?string
    {
        $group = self::groupForPhraseKey($phraseKey);

        return $group['preferred'] ?? null;
    }

    public static function hasExplicitKey(string $phraseKey): bool
    {
        $normalized = self::normalize($phraseKey);
        if ($normalized === '') {
            return false;
        }

        return isset(self::keyMap()[$normalized]);
    }

    /**
     * @return list<string>
     */
    public static function titleNeedlesForToken(string $token): array
    {
        $normalized = self::normalize($token);
        if ($normalized === '') {
            return [];
        }

        $group = self::groupForPhraseKey($normalized);
        if ($group === null) {
            return [$normalized];
        }

        $needles = $group['needles'];
        if (! in_array($normalized, $needles, true)) {
            $needles[] = $normalized;
        }

        return array_values(array_unique($needles));
    }

    public static function titleMatchesToken(string $productTitle, string $token): bool
    {
        $needles = self::titleNeedlesForToken($token);
        if ($needles === []) {
            return false;
        }

        foreach ($needles as $needle) {
            if (self::titleContainsNeedle($productTitle, $needle)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array{id: string, preferred: string, keys: list<string>, needles: list<string>}|null
     */
    private static function groupForPhraseKey(string $phraseKey): ?array
    {
        $normalized = self::normalize($phraseKey);
        if ($normalized === '') {
            return null;
        }

        $map = self::keyMap();
        if (isset($map[$normalized])) {
            return $map[$normalized];
        }

        $compact = self::compact($normalized);
        if ($compact !== '' && $compact !== $normalized && isset($map[$compact])) {
            return $map[$compact];
        }

        return null;
    }

    /**
     * @return array<string, array{id: string, preferred: string, keys: list<string>, needles: list<string>}>
     */
    private static function keyMap(): array
    {
        if (self::$byKey !== null) {
            return self::$byKey;
        }

        $map = [];
        foreach (self::groups() as $group) {
            foreach ($group['keys'] as $key) {
                if (! isset($map[$key])) {
                    $map[$key] = $group;
                }
            }
        }
        self::$byKey = $map;

        return self::$byKey;
    }

    private static function titleContainsNeedle(string $productTitle, string $needle): bool
    {
        $needle = self::normalize($needle);
        if ($needle === '') {
            return false;
        }

        $normalizedTitle = self::normalize($productTitle);
        if ($normalizedTitle === '') {
            return false;
        }

        if (str_contains($needle, ' ')) {
            $pattern = '/(?:^|\s)'.preg_quote($needle, '/').'(?:\s|$)/u';

            return preg_match($pattern, $normalizedTitle) === 1;
        }

        if (StorefrontSearchGradeKitQuery::titleContainsTokenPublic($normalizedTitle, $needle)) {
            return true;
        }

        // Compact substring only for model-code style needles (gp01, msz006) — never plain words.
        $compactNeedle = self::compact($needle);
        if ($compactNeedle !== '' && preg_match('/\d/u', $compactNeedle) === 1 && strlen($compactNeedle) >= 3) {
            return str_contains(self::compact($normalizedTitle), $compactNeedle);
        }

        return false;
    }

    private static function normalize(string $phrase): string
    {
        $lower = mb_strtolower(trim($phrase));
        $lower = str_replace(['’', "'", 'ν'], ['', '', 'nu'], $lower);
        $lower = (string) preg_replace('/[^a-z0-9\s]/u', ' ', $lower);

        return trim((string) preg_replace('/\s+/u', ' ', $lower));
    }

    private static function compact(string $phrase): string
    {
        return (string) preg_replace('/[^a-z0-9]/u', '', self::normalize($phrase));
    }
}
