<?php

declare(strict_types=1);

namespace App\Services\Storefront\SearchIntent;

use App\Support\Products\Storefront\ModelKitShelfCatalog;
use App\Support\Storefront\StorefrontSearchAliasCollectionHandle;
use App\Support\Storefront\StorefrontSearchFranchiseLeafPhraseKeys;
use App\Support\Storefront\StorefrontSearchMsSynonymCatalog;
use App\Support\Storefront\StorefrontSearchProductTitleGuard;
use App\Support\Storefront\StorefrontSearchShelfSlotResolver;

final class StorefrontSearchIntentLexiconBuilder
{
    public const int PAYLOAD_VERSION = 2;

    /** @var list<string> */
    private const array SKIP_HANDLES = [
        'model-kits',
        'gundam-universal-century',
        'gundam-alternate-universes',
        'gundam-other-uc-series',
        'gundam-other-au-series',
        'gundam-sd-franchise',
    ];

    /**
     * @return array{
     *     version: int,
     *     product_title_guard_phrases: list<string>,
     *     entries: list<array{
     *         keys: list<string>,
     *         slot: string,
     *         handle: string,
     *         title: string,
     *         collection: string
     *     }>,
     *     series_browse_hop_by_phrase_key: array<string, string>
     * }
     */
    public function buildPayload(): array
    {
        /** @var list<array{keys: list<string>, slot: string, handle: string, title: string, collection: string}> $entries */
        $entries = [];
        /** @var array<string, true> $claimedKeys First shelf to claim a phrase key wins (avoids mg/rg collisions). */
        $claimedKeys = [];

        foreach (ModelKitShelfCatalog::shelves() as $catalogKey => $meta) {
            $handle = trim((string) ($meta['handle'] ?? $catalogKey));
            if ($handle === '' || in_array($handle, self::SKIP_HANDLES, true)) {
                continue;
            }

            $slot = StorefrontSearchShelfSlotResolver::slotForHandle($handle);
            if ($slot === null) {
                continue;
            }

            $title = trim((string) ($meta['title'] ?? ''));
            if ($title === '') {
                continue;
            }

            $keys = $this->phraseKeysForShelf($title, $slot, $handle, $meta, $claimedKeys);
            if ($keys === []) {
                continue;
            }

            foreach ($keys as $key) {
                $claimedKeys[$key] = true;
            }

            $entries[] = [
                'keys' => $keys,
                'slot' => $slot,
                'handle' => $handle,
                'title' => $title,
                'collection' => StorefrontSearchAliasCollectionHandle::collectionPath($handle),
            ];
        }

        usort($entries, static fn (array $a, array $b): int => strlen($b['keys'][0]) <=> strlen($a['keys'][0]));

        $taxonomyIndex = app(StorefrontSearchTaxonomyIndexBuilder::class)->buildFromLexiconEntries($entries);

        return [
            'version' => self::PAYLOAD_VERSION,
            'product_title_guard_phrases' => config('storefront_search.product_title_guard_phrases', []),
            'taxonomy_broad_allowlist' => config('storefront_search.taxonomy_broad_allowlist', []),
            'grade_only_browse_by_phrase_key' => config('storefront_search.grade_only_browse_by_phrase_key', []),
            'taxonomy_broad_result_cap' => (int) config('storefront_search.taxonomy_broad_result_cap', 24),
            'series_browse_hop_by_phrase_key' => $this->seriesBrowseHopByPhraseKey(),
            'taxonomy_only_collection_hops' => config('storefront_search.taxonomy_only_collection_hops', []),
            'ms_synonym_groups' => StorefrontSearchMsSynonymCatalog::exportForLexicon(),
            'entries' => $entries,
            'taxonomy_index_by_phrase_key' => $taxonomyIndex,
        ];
    }

    /**
     * @return array<string, string> normalized phrase key => collection path
     */
    private function seriesBrowseHopByPhraseKey(): array
    {
        /** @var array<string, list<string>> $browseByHandle */
        $browseByHandle = config('storefront_search.series_browse_hop_keys_by_handle', []);
        $map = [];

        foreach ($browseByHandle as $handle => $keys) {
            $collection = StorefrontSearchAliasCollectionHandle::collectionPath($handle);
            foreach ($keys as $key) {
                $phraseKey = $this->normalizePhraseKey($key);
                if ($phraseKey === '') {
                    continue;
                }
                $map[$phraseKey] = $collection;
                $compact = $this->compactPhraseKey($phraseKey);
                if ($compact !== '' && $compact !== $phraseKey) {
                    $map[$compact] = $collection;
                }
            }
        }

        return $map;
    }

    /**
     * @param  array{version: int, product_title_guard_phrases: list<string>, entries: list<mixed>}  $payload
     */
    public function toThemeJavaScript(array $payload): string
    {
        $json = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

        return "window.OVS_SEARCH_INTENT_LEXICON=Object.freeze(JSON.parse('".addslashes($json)."'));\n";
    }

    /**
     * @param  array{title?: string, tag?: string, tags?: list<string>}  $meta
     * @param  array<string, true>  $claimedKeys
     * @return list<string>
     */
    private function phraseKeysForShelf(string $title, string $slot, string $handle, array $meta, array $claimedKeys): array
    {
        $normalized = $this->normalizePhraseKey($title);
        if ($normalized === '') {
            return [];
        }

        $candidates = [$normalized];

        $beforeColon = explode(':', $title, 2)[0] ?? $title;
        $short = $this->normalizePhraseKey($beforeColon);
        if ($short !== '') {
            $candidates[] = $short;
        }

        // "Real Grade (RG)" → spoken "real grade" + abbrev "rg"
        if (preg_match('/^(.+?)\s*\(([^)]+)\)\s*$/u', $title, $parenMatch) === 1) {
            $withoutParen = $this->normalizePhraseKey($parenMatch[1]);
            if ($withoutParen !== '') {
                $candidates[] = $withoutParen;
            }
            $abbrev = $this->normalizePhraseKey($parenMatch[2]);
            if ($abbrev !== '') {
                $candidates[] = $abbrev;
            }
        }

        // Handle as spaced phrase: real-grade-rg → real grade rg
        $handleSpaced = $this->normalizePhraseKey(str_replace('-', ' ', $handle));
        if ($handleSpaced !== '') {
            $candidates[] = $handleSpaced;
        }

        foreach ($this->shortCodesFromMeta($meta) as $code) {
            $candidates[] = $code;
        }

        if ($slot !== 'series') {
            foreach ([$normalized, $short] as $base) {
                if ($base === '') {
                    continue;
                }
                $tokens = preg_split('/\s+/u', $base, -1, PREG_SPLIT_NO_EMPTY);
                if (is_array($tokens) && count($tokens) === 2) {
                    $reversed = $tokens[1].' '.$tokens[0];
                    if ($reversed !== $base) {
                        $candidates[] = $reversed;
                    }
                }
            }

            if (preg_match('/\bgundam x\b/u', $normalized) === 1) {
                $candidates[] = 'x gundam';
            }
        }

        if ($slot === 'series') {
            /** @var array<string, list<string>> $browseByHandle */
            $browseByHandle = config('storefront_search.series_browse_hop_keys_by_handle', []);
            foreach ($browseByHandle[$handle] ?? [] as $extra) {
                $extraKey = $this->normalizePhraseKey($extra);
                if ($extraKey !== '') {
                    $candidates[] = $extraKey;
                }
            }
        }

        if ($slot === 'brand') {
            /** @var array<string, list<string>> $brandExtras */
            $brandExtras = config('storefront_search.brand_extra_keys_by_handle', []);
            foreach ($brandExtras[$handle] ?? [] as $extra) {
                $extraKey = $this->normalizePhraseKey($extra);
                if ($extraKey !== '') {
                    $candidates[] = $extraKey;
                }
            }
        }

        // Compact glued forms for every spaced candidate: "real grade" → "realgrade"
        $withCompact = $candidates;
        foreach ($candidates as $candidate) {
            $compact = $this->compactPhraseKey($candidate);
            if ($compact !== '' && $compact !== $candidate) {
                $withCompact[] = $compact;
            }
        }

        $keys = [];
        $franchiseReserved = $handle === 'other-series'
            ? StorefrontSearchFranchiseLeafPhraseKeys::reservedByPhraseKey()
            : [];
        foreach (array_values(array_unique($withCompact)) as $key) {
            if ($key === 'gundam' || StorefrontSearchProductTitleGuard::isGuardedPhraseKey($key)) {
                continue;
            }
            if ($handle === 'other-series' && isset($franchiseReserved[$key])) {
                continue;
            }
            if (isset($claimedKeys[$key])) {
                continue;
            }
            if (strlen($this->compactPhraseKey($key)) < 2) {
                continue;
            }
            $keys[] = $key;
        }

        return $keys;
    }

    /**
     * Primary shelf tag only (skip disjunctive hubs so MGEX/MGSD stay on their own shelves).
     *
     * @param  array{tag?: string, tags?: list<string>, disjunctive?: bool}  $meta
     * @return list<string>
     */
    private function shortCodesFromMeta(array $meta): array
    {
        if (($meta['disjunctive'] ?? false) === true) {
            return [];
        }

        $tag = isset($meta['tag']) && is_string($meta['tag']) ? $meta['tag'] : '';
        if ($tag === '' && isset($meta['tags'][0]) && is_string($meta['tags'][0])) {
            $tag = $meta['tags'][0];
        }
        if ($tag === '' || preg_match('/^mk:(?:grade|line|subline):([a-z0-9_]+)$/i', $tag, $match) !== 1) {
            return [];
        }

        $raw = strtolower(str_replace('_', ' ', $match[1]));
        $codes = [];
        $spaced = $this->normalizePhraseKey($raw);
        if ($spaced !== '') {
            $codes[] = $spaced;
        }
        $compact = $this->compactPhraseKey($raw);
        if ($compact !== '' && $compact !== $spaced) {
            $codes[] = $compact;
        }

        return $codes;
    }

    private function normalizePhraseKey(string $phrase): string
    {
        $lower = mb_strtolower(trim($phrase));
        $lower = str_replace(['’', "'"], '', $lower);
        $lower = (string) preg_replace('/[^a-z0-9\s]/u', ' ', $lower);
        $lower = (string) preg_replace('/\s+/u', ' ', $lower);

        return trim($lower);
    }

    private function compactPhraseKey(string $phraseKey): string
    {
        return (string) preg_replace('/[^a-z0-9]/u', '', mb_strtolower($phraseKey));
    }
}
