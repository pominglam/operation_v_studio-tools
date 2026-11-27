<?php

declare(strict_types=1);

namespace App\Support\Storefront;

/**
 * Whole-query grade browse on /search (MK index), e.g. re100 → all RE/100 kits.
 */
final class StorefrontSearchGradeOnlyBrowse
{
    public static function mkGradeForPhraseKey(string $phraseKey): ?string
    {
        $normalized = self::normalize($phraseKey);
        if ($normalized === '') {
            return null;
        }

        /** @var array<string, string> $map */
        $map = config('storefront_search.grade_only_browse_by_phrase_key', []);
        if (isset($map[$normalized]) && is_string($map[$normalized]) && $map[$normalized] !== '') {
            return $map[$normalized];
        }

        $compact = self::compact($normalized);
        if ($compact !== '' && isset($map[$compact]) && is_string($map[$compact]) && $map[$compact] !== '') {
            return $map[$compact];
        }

        return null;
    }

    public static function isGradeOnlyBrowsePhraseKey(string $phraseKey): bool
    {
        return self::mkGradeForPhraseKey($phraseKey) !== null;
    }

    public static function shopifyBootstrapQuery(string $mkGrade): string
    {
        return match ($mkGrade) {
            're' => 'RE/100',
            'fm' => 'Full Mechanics',
            'mega_size' => 'Mega Size',
            default => $mkGrade,
        };
    }

    private static function normalize(string $text): string
    {
        $lower = mb_strtolower(trim($text));
        $lower = str_replace(['’', "'", 'ν', '-'], ['', '', 'nu', ' '], $lower);
        $lower = (string) preg_replace('/[^a-z0-9\s]/u', ' ', $lower);

        return trim((string) preg_replace('/\s+/u', ' ', $lower));
    }

    private static function compact(string $phraseKey): string
    {
        return (string) preg_replace('/[^a-z0-9]/u', '', $phraseKey);
    }
}
