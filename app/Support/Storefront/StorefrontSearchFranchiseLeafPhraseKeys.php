<?php

declare(strict_types=1);

namespace App\Support\Storefront;

use App\Support\Products\Storefront\ModelKitCollectionFilterProfileCatalog;
use App\Support\Products\Storefront\ModelKitShelfCatalog;

/**
 * Phrase keys owned by dedicated franchise-leaf shelves (not other-series rollup).
 *
 * @return array<string, string> phrase key => shelf handle
 */
final class StorefrontSearchFranchiseLeafPhraseKeys
{
    /**
     * @return array<string, string>
     */
    public static function reservedByPhraseKey(): array
    {
        $profiles = ModelKitCollectionFilterProfileCatalog::handlesByProfile();
        /** @var array<string, string> $reserved */
        $reserved = [];

        foreach (ModelKitShelfCatalog::shelves() as $catalogKey => $meta) {
            $handle = trim((string) ($meta['handle'] ?? $catalogKey));
            if (($profiles[$handle] ?? null) !== 'franchise-leaf') {
                continue;
            }

            $titleKey = StorefrontSearchProductTokenQuery::normalizePhraseKey(trim((string) ($meta['title'] ?? '')));
            if ($titleKey !== '') {
                $reserved[$titleKey] = $handle;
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
                $shortKey = StorefrontSearchProductTokenQuery::normalizePhraseKey($short);
                if ($shortKey !== '') {
                    $reserved[$shortKey] = $handle;
                }
            }
        }

        return $reserved;
    }
}
