<?php

declare(strict_types=1);

namespace App\Services\Storefront\Search;

use App\DTOs\Storefront\ModelKitStorefrontIndexRow;
use App\Support\Storefront\StorefrontSearchAliasKey;
use App\Support\Storefront\StorefrontSearchGradeKitQuery;

final class StorefrontTaxonomySearchMatcher
{
    /** @var list<string> */
    private const array GRADE_PREFIX_TOKENS = StorefrontSearchGradeKitQuery::GRADE_PREFIX_TOKENS;

    /** @var list<string> */
    private const array TOKEN_STOPWORDS = [
        'gundam',
        'kit',
        'model',
        'the',
        'and',
    ];

    /**
     * @param  list<ModelKitStorefrontIndexRow>  $rows
     * @return list<array{handle: string, score: int, available: bool, arrived: string}>
     */
    public function rankedMatches(
        string $displayQuery,
        string $resolverStrategy,
        ?string $filterPhraseKey,
        array $rows,
        string $mode = 'strict',
    ): array {
        $phraseKey = StorefrontSearchAliasKey::fromAlias(trim($displayQuery));
        if ($phraseKey === '') {
            return [];
        }

        if ($this->isBroadAllowlistPhrase($phraseKey)) {
            return $this->rankBroadBrowse($rows);
        }

        $filterKey = $this->normalizePhraseKey($filterPhraseKey ?? '');
        if ($filterKey === '') {
            $filterKey = $phraseKey;
        }

        $matches = [];
        foreach ($rows as $row) {
            $score = $this->scoreRow($row, $resolverStrategy, $filterKey, $phraseKey, $mode);
            if ($score <= 0) {
                continue;
            }

            $matches[] = [
                'handle' => $row->handle,
                'score' => $score,
                'available' => $row->available,
                'arrived' => $row->arrived,
            ];
        }

        usort($matches, function (array $left, array $right): int {
            $score = $right['score'] <=> $left['score'];
            if ($score !== 0) {
                return $score;
            }

            $stock = (int) $right['available'] <=> (int) $left['available'];
            if ($stock !== 0) {
                return $stock;
            }

            return strcmp($right['arrived'], $left['arrived']);
        });

        return $matches;
    }

    public function isBroadAllowlistPhrase(string $phraseKey): bool
    {
        $key = $this->normalizePhraseKey($phraseKey);
        if ($key === '') {
            return false;
        }

        /** @var list<string> $allowlist */
        $allowlist = config('storefront_search.taxonomy_broad_allowlist', []);

        return in_array($key, array_map(fn (string $term): string => $this->normalizePhraseKey($term), $allowlist), true);
    }

    /**
     * @param  list<ModelKitStorefrontIndexRow>  $rows
     * @return list<array{handle: string, score: int, available: bool, arrived: string}>
     */
    private function rankBroadBrowse(array $rows): array
    {
        $cap = (int) config('storefront_search.taxonomy_broad_result_cap', 24);
        $sorted = $rows;
        usort($sorted, function (ModelKitStorefrontIndexRow $left, ModelKitStorefrontIndexRow $right): int {
            $stock = (int) $right->available <=> (int) $left->available;
            if ($stock !== 0) {
                return $stock;
            }

            return strcmp($right->arrived, $left->arrived);
        });

        $out = [];
        foreach (array_slice($sorted, 0, max(1, $cap)) as $row) {
            $out[] = [
                'handle' => $row->handle,
                'score' => 1,
                'available' => $row->available,
                'arrived' => $row->arrived,
            ];
        }

        return $out;
    }

    private function scoreRow(
        ModelKitStorefrontIndexRow $row,
        string $resolverStrategy,
        string $filterPhraseKey,
        string $displayPhraseKey,
        string $mode,
    ): int {
        return match ($resolverStrategy) {
            'product_title_guard' => $this->matchesProductGuard($row->title, $filterPhraseKey) ? 100 : 0,
            'grade_kit_search' => $this->matchesGradeKit($row, $filterPhraseKey) ? 90 : 0,
            'subline_kit_search' => $this->matchesSublineKit($row, $filterPhraseKey) ? 90 : 0,
            default => $this->scorePassthroughTitle($row->title, $displayPhraseKey, $mode),
        };
    }

    private function scorePassthroughTitle(string $title, string $phraseKey, string $mode): int
    {
        $tokens = $this->significantTokens($phraseKey);
        if ($tokens === []) {
            return 0;
        }

        $required = $mode === 'widen'
            ? $this->widenRequiredTokens($tokens)
            : $tokens;

        if ($required === []) {
            return 0;
        }

        $norm = $this->normalizeTitle($title);
        if ($norm === '') {
            return 0;
        }

        $matched = 0;
        foreach ($required as $token) {
            if ($this->titleContainsToken($norm, $token)) {
                $matched++;
            }
        }

        if ($matched < count($required)) {
            return 0;
        }

        return 50 + $matched * 10;
    }

    /**
     * @param  list<string>  $tokens
     * @return list<string>
     */
    private function widenRequiredTokens(array $tokens): array
    {
        $withoutStop = array_values(array_filter(
            $tokens,
            fn (string $token): bool => ! in_array($token, self::TOKEN_STOPWORDS, true),
        ));

        if ($withoutStop !== []) {
            return $withoutStop;
        }

        return $tokens;
    }

    /**
     * @return list<string>
     */
    private function significantTokens(string $phraseKey): array
    {
        $parts = array_values(array_filter(
            explode(' ', $this->normalizePhraseKey($phraseKey)),
            static fn (string $part): bool => $part !== '' && strlen($part) >= 2,
        ));

        return $parts;
    }

    private function matchesProductGuard(string $title, string $phraseKey): bool
    {
        $key = $this->normalizePhraseKey($phraseKey);
        $norm = $this->normalizeTitle($title);
        if ($norm === '') {
            return false;
        }

        if ($key === 'god gundam') {
            return preg_match('/\bgod\b/', $norm) === 1 || str_contains($norm, 'burning gundam');
        }

        $tokens = explode(' ', $key);
        $words = explode(' ', $norm);

        return array_all($tokens, fn (string $token): bool => in_array($token, $words, true));
    }

    private function matchesGradeKit(ModelKitStorefrontIndexRow $row, string $filterPhraseKey): bool
    {
        $tokens = array_values(array_filter(explode(' ', $this->normalizePhraseKey($filterPhraseKey))));
        if (count($tokens) < 2) {
            return false;
        }

        $grade = $tokens[0];
        if (! in_array($grade, self::GRADE_PREFIX_TOKENS, true)) {
            return false;
        }

        if ($row->grade !== '' && $row->grade !== $grade) {
            return false;
        }

        $norm = $this->normalizeTitle($row->title);
        if ($norm === '') {
            return false;
        }

        if ($row->grade === '' && ! $this->titleContainsGrade($norm, $grade)) {
            return false;
        }

        $productPhrase = implode(' ', array_slice($tokens, 1));
        if ($this->isConfiguredProductGuardPhrase($productPhrase)) {
            return $this->matchesProductGuard($row->title, $productPhrase);
        }

        foreach (array_slice($tokens, 1) as $token) {
            if (! $this->titleContainsToken($norm, $token)) {
                return false;
            }
        }

        return true;
    }

    private function matchesSublineKit(ModelKitStorefrontIndexRow $row, string $filterPhraseKey): bool
    {
        $raw = $this->normalizePhraseKey($filterPhraseKey);
        $spaceAt = strpos($raw, ' ');
        if ($spaceAt === false || $spaceAt <= 0) {
            return false;
        }

        $subline = substr($raw, 0, $spaceAt);
        $productPhrase = trim(substr($raw, $spaceAt + 1));
        if ($productPhrase === '') {
            return false;
        }

        $sublines = array_values(array_filter(array_map('trim', explode(',', $row->sublines))));
        $hasSubline = in_array($subline, $sublines, true)
            || ($subline === 'ver_ka' && $this->titleHintsVerKa($row->title));

        if (! $hasSubline) {
            return false;
        }

        $norm = $this->normalizeTitle($row->title);
        foreach (array_values(array_filter(explode(' ', $productPhrase))) as $token) {
            if (! $this->titleContainsToken($norm, $token)) {
                return false;
            }
        }

        return true;
    }

    private function isConfiguredProductGuardPhrase(string $phrase): bool
    {
        $key = $this->normalizePhraseKey($phrase);
        if ($key === '') {
            return false;
        }

        /** @var list<string> $guards */
        $guards = config('storefront_search.product_title_guard_phrases', []);

        return in_array($key, array_map(fn (string $guard): string => $this->normalizePhraseKey($guard), $guards), true);
    }

    private function titleHintsVerKa(string $title): bool
    {
        $norm = $this->normalizeTitle($title);

        return str_contains($norm, 'ver ka') || str_contains($norm, 'verka');
    }

    private function titleContainsGrade(string $normalizedTitle, string $grade): bool
    {
        return preg_match('/\b'.preg_quote($grade, '/').'\b/i', $normalizedTitle) === 1;
    }

    private function titleContainsToken(string $normalizedTitle, string $token): bool
    {
        $compactTitle = $this->compactAlphanumeric($normalizedTitle);
        $compactToken = $this->compactAlphanumeric($token);
        if ($compactToken !== '' && str_contains($compactTitle, $compactToken)) {
            return true;
        }

        if ($token === 'nu' || $compactToken === 'nu') {
            if (str_contains($compactTitle, 'nu')) {
                return true;
            }

            return str_contains($compactTitle, 'rx93');
        }

        if (str_contains($normalizedTitle, $token)) {
            return true;
        }

        return preg_match('/\b'.preg_quote($token, '/').'\b/i', $normalizedTitle) === 1;
    }

    private function compactAlphanumeric(string $value): string
    {
        $lower = mb_strtolower(trim($value));
        $lower = str_replace(["'", '’', 'ν'], ['', '', 'nu'], $lower);

        return preg_replace('/[^a-z0-9]/u', '', $lower) ?? '';
    }

    private function normalizePhraseKey(string $phrase): string
    {
        $lower = mb_strtolower(trim($phrase));
        $lower = str_replace(["'", '’'], '', $lower);
        $lower = preg_replace('/[^a-z0-9\s]/u', ' ', $lower) ?? $lower;

        return trim(preg_replace('/\s+/u', ' ', $lower) ?? $lower);
    }

    private function normalizeTitle(string $title): string
    {
        $lower = mb_strtolower(trim($title));
        $lower = str_replace(["'", '’'], '', $lower);
        $lower = str_replace('ν', 'nu', $lower);
        $lower = preg_replace('/[^a-z0-9\s]/u', ' ', $lower) ?? $lower;

        return trim(preg_replace('/\s+/u', ' ', $lower) ?? $lower);
    }
}
