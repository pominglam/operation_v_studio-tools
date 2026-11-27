<?php

declare(strict_types=1);

namespace App\Services\Storefront\SearchAliases;

use App\Support\Storefront\StorefrontSearchAliasKey;
use App\Support\Storefront\StorefrontSearchGradeKitQuery;

final class StorefrontSearchQueryNormalizeService
{
    /**
     * @param  array<string, string|array{canonical_query?: string, exact_destination?: string}>  $aliasEntries
     * @return array{
     *     original_query: string,
     *     canonical_query: string,
     *     matched_alias: string|null,
     *     exact_destination: string|null,
     *     phrase_shaped: bool
     * }
     */
    public function resolve(string $rawQuery, array $aliasEntries): array
    {
        $trimmed = trim($rawQuery);
        if ($trimmed === '') {
            return $this->result($rawQuery, $trimmed, null, null, false);
        }

        $key = StorefrontSearchAliasKey::fromAlias($trimmed);
        if ($key !== '' && array_key_exists($key, $aliasEntries)) {
            $entry = $aliasEntries[$key];
            $canonical = $this->entryCanonical($entry);
            if ($canonical !== '') {
                return $this->result(
                    $rawQuery,
                    $canonical,
                    $key,
                    $this->entryExactDestination($entry),
                    false,
                );
            }
        }

        $shaped = $this->applyPhraseShape($trimmed);

        return $this->result($rawQuery, $shaped['query'], null, null, $shaped['shaped']);
    }

    /**
     * @param  array<string, string>  $aliasMap
     */
    public function normalize(string $rawQuery, array $aliasMap): string
    {
        $entries = [];
        foreach ($aliasMap as $key => $canonical) {
            $entries[$key] = is_string($canonical)
                ? ['canonical_query' => $canonical]
                : $canonical;
        }

        return $this->resolve($rawQuery, $entries)['canonical_query'];
    }

    /**
     * @param  array<string, string|array{canonical_query?: string, exact_destination?: string}>  $aliasEntries
     * @return array{
     *     original: string,
     *     normalized: string,
     *     matched_alias: string|null,
     *     matched_canonical: string|null,
     *     exact_destination: string|null,
     *     phrase_shaped: bool
     * }
     */
    public function preview(string $rawQuery, array $aliasEntries): array
    {
        $resolved = $this->resolve($rawQuery, $aliasEntries);

        return [
            'original' => $resolved['original_query'],
            'normalized' => $resolved['canonical_query'],
            'matched_alias' => $resolved['matched_alias'],
            'matched_canonical' => $resolved['matched_alias'] !== null ? $resolved['canonical_query'] : null,
            'exact_destination' => $resolved['exact_destination'],
            'phrase_shaped' => $resolved['phrase_shaped'],
        ];
    }

    /**
     * @param  array<string, string|array{canonical_query?: string, exact_destination?: string}>  $payload
     * @return array<string, string|array{canonical_query?: string, exact_destination?: string}>
     */
    public function aliasEntriesFromPayload(array $payload): array
    {
        if (isset($payload['aliases']) && is_array($payload['aliases'])) {
            /** @var array<string, string|array{canonical_query?: string, exact_destination?: string}> $aliases */
            $aliases = $payload['aliases'];

            return $aliases;
        }

        /** @var array<string, string> $legacy */
        $legacy = $payload;

        return $legacy;
    }

    /** @var list<string> */
    private const array UBIQUITOUS_SEARCH_TOKENS = [
        'gundam',
        'gunpla',
    ];

    /**
     * @return array{query: string, shaped: bool}
     */
    public function applyPhraseShape(string $trimmed): array
    {
        if ($trimmed === '' || $this->looksLikeShopifySearchSyntax($trimmed)) {
            return ['query' => $trimmed, 'shaped' => false];
        }

        $tokens = preg_split('/\s+/u', $trimmed, -1, PREG_SPLIT_NO_EMPTY);
        if (! is_array($tokens) || count($tokens) < 2) {
            return ['query' => $trimmed, 'shaped' => false];
        }

        $hasShortToken = false;
        $hasUbiquitousToken = false;
        foreach ($tokens as $token) {
            $tokenString = (string) $token;
            $length = $this->significantTokenLength($tokenString);
            if ($length > 0 && $length <= 2 && ! $this->isGradePrefixToken($tokenString)) {
                $hasShortToken = true;
            }
            if (in_array($this->tokenKey($tokenString), self::UBIQUITOUS_SEARCH_TOKENS, true)) {
                $hasUbiquitousToken = true;
            }
        }

        if (! $hasShortToken && ! $hasUbiquitousToken) {
            return ['query' => $trimmed, 'shaped' => false];
        }

        $cleaned = str_replace('"', '', $trimmed);

        return ['query' => '"'.$cleaned.'"', 'shaped' => true];
    }

    private function tokenKey(string $token): string
    {
        return strtolower((string) preg_replace('/[^a-zA-Z0-9]/u', '', $token));
    }

    private function looksLikeShopifySearchSyntax(string $query): bool
    {
        if (str_contains($query, ':')) {
            return true;
        }
        if (preg_match('/^".*"$/u', $query) === 1) {
            return true;
        }
        if (preg_match('/\b(?:AND|OR|NOT)\b/u', $query) === 1) {
            return true;
        }

        return false;
    }

    private function significantTokenLength(string $token): int
    {
        return strlen((string) preg_replace('/[^a-zA-Z0-9]/u', '', $token));
    }

    private function isGradePrefixToken(string $token): bool
    {
        return in_array($this->tokenKey($token), StorefrontSearchGradeKitQuery::GRADE_PREFIX_TOKENS, true);
    }

    /**
     * @param  string|array{canonical_query?: string, exact_destination?: string}  $entry
     */
    private function entryCanonical(string|array $entry): string
    {
        if (is_string($entry)) {
            return trim($entry);
        }

        return trim((string) ($entry['canonical_query'] ?? ''));
    }

    /**
     * @param  string|array{canonical_query?: string, exact_destination?: string}  $entry
     */
    private function entryExactDestination(string|array $entry): ?string
    {
        if (is_string($entry)) {
            return null;
        }

        $path = trim((string) ($entry['exact_destination'] ?? ''));
        if ($path === '' || ! str_starts_with($path, '/collections/')) {
            return null;
        }

        return $path;
    }

    /**
     * @return array{
     *     original_query: string,
     *     canonical_query: string,
     *     matched_alias: string|null,
     *     exact_destination: string|null,
     *     phrase_shaped: bool
     * }
     */
    private function result(
        string $originalQuery,
        string $canonicalQuery,
        ?string $matchedAlias,
        ?string $exactDestination,
        bool $phraseShaped,
    ): array {
        return [
            'original_query' => $originalQuery,
            'canonical_query' => $canonicalQuery,
            'matched_alias' => $matchedAlias,
            'exact_destination' => $exactDestination,
            'phrase_shaped' => $phraseShaped,
        ];
    }
}
