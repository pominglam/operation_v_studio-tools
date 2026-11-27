<?php

declare(strict_types=1);

namespace App\Services\Storefront\SearchIntent;

use App\Support\Products\Storefront\ModelKitCollectionFilterProfileCatalog;
use App\Support\Products\Storefront\ModelKitShelfCatalog;
use App\Support\Storefront\StorefrontSearchAliasCollectionHandle;
use App\Support\Storefront\StorefrontSearchProductTokenQuery;

/**
 * Data-driven phrase key → shelf destination (algorithm v3).
 *
 * @phpstan-type TaxonomyIndexEntry array{
 *     destination: string,
 *     title: string,
 *     slot: string,
 *     handle: string,
 *     dimension: string
 * }
 */
final class StorefrontSearchTaxonomyIndexBuilder
{
    /**
     * @param  list<array{keys: list<string>, slot: string, handle: string, title: string, collection: string}>  $lexiconEntries
     * @return array<string, TaxonomyIndexEntry>
     */
    public function buildFromLexiconEntries(array $lexiconEntries): array
    {
        /** @var array<string, TaxonomyIndexEntry> $map */
        $map = [];

        foreach ($lexiconEntries as $entry) {
            foreach ($entry['keys'] as $key) {
                if ($key === '' || isset($map[$key])) {
                    continue;
                }
                $map[$key] = [
                    'destination' => $entry['collection'],
                    'title' => $entry['title'],
                    'slot' => $entry['slot'],
                    'handle' => $entry['handle'],
                    'dimension' => $this->dimensionForSlot($entry['slot']),
                ];
            }
        }

        $this->mergeFranchiseShortKeys($map);

        return $map;
    }

    private function dimensionForSlot(string $slot): string
    {
        return match ($slot) {
            'franchise' => 'franchise',
            'series' => 'series',
            'brand' => 'manufacturer',
            'line' => 'product_line',
            'grade' => 'grade',
            default => 'shelf',
        };
    }

    /**
     * @param  array<string, TaxonomyIndexEntry>  $map
     */
    private function mergeFranchiseShortKeys(array &$map): void
    {
        $profiles = ModelKitCollectionFilterProfileCatalog::handlesByProfile();

        foreach (ModelKitShelfCatalog::shelves() as $catalogKey => $meta) {
            $handle = trim((string) ($meta['handle'] ?? $catalogKey));
            if (($profiles[$handle] ?? null) !== 'franchise-leaf') {
                continue;
            }

            $title = trim((string) ($meta['title'] ?? ''));
            $destination = null;

            foreach ($map as $entry) {
                if ($entry['handle'] === $handle) {
                    $destination = $entry['destination'];
                    break;
                }
            }

            if ($destination === null && $title !== '') {
                $destination = StorefrontSearchAliasCollectionHandle::collectionPath($handle);
            }

            if ($destination === null) {
                continue;
            }

            $tagList = [];
            if (isset($meta['tag']) && is_string($meta['tag']) && $meta['tag'] !== '') {
                $tagList[] = $meta['tag'];
            }
            if (isset($meta['tags']) && is_array($meta['tags'])) {
                foreach ($meta['tags'] as $tag) {
                    if (is_string($tag) && $tag !== '') {
                        $tagList[] = $tag;
                    }
                }
            }

            foreach ($tagList as $tag) {
                if (! is_string($tag) || ! str_starts_with($tag, 'mk:series:')) {
                    continue;
                }
                $slug = substr($tag, strlen('mk:series:'));
                $short = explode('_', $slug)[0] ?? '';
                $phraseKey = StorefrontSearchProductTokenQuery::normalizePhraseKey($short);
                if ($phraseKey === '') {
                    continue;
                }
                if (isset($map[$phraseKey])) {
                    if ($map[$phraseKey]['handle'] === $handle) {
                        continue;
                    }
                    if ($map[$phraseKey]['handle'] !== 'other-series') {
                        continue;
                    }
                }
                $map[$phraseKey] = [
                    'destination' => $destination,
                    'title' => $title,
                    'slot' => 'franchise',
                    'handle' => $handle,
                    'dimension' => 'franchise',
                ];
            }
        }
    }
}
