<?php

declare(strict_types=1);

namespace App\Services\Storefront\SearchAliases;

use App\Models\StorefrontSearchAlias;
use App\Support\Storefront\StorefrontSearchAliasCollectionHandle;
use Illuminate\Support\Collection;

final class StorefrontSearchAliasPayloadBuilder
{
    public const int PAYLOAD_VERSION = 2;

    /**
     * @param  Collection<int, StorefrontSearchAlias>  $enabledAliases
     * @return array{version: int, aliases: array<string, array{canonical_query: string, exact_destination?: string}>}
     */
    public function buildPayload(Collection $enabledAliases): array
    {
        $aliases = [];
        foreach ($enabledAliases as $alias) {
            $key = trim($alias->alias_key);
            if ($key === '') {
                continue;
            }
            $canonical = trim($alias->canonical_query);
            if ($canonical === '') {
                continue;
            }

            $entry = ['canonical_query' => $canonical];

            if ($alias->destination_type === StorefrontSearchAliasCollectionHandle::DESTINATION_TYPE_COLLECTION) {
                $handle = trim((string) $alias->destination_value);
                if ($handle !== '') {
                    $entry['exact_destination'] = StorefrontSearchAliasCollectionHandle::collectionPath($handle);
                }
            }

            $aliases[$key] = $entry;
        }

        ksort($aliases, SORT_STRING);

        return [
            'version' => self::PAYLOAD_VERSION,
            'aliases' => $aliases,
        ];
    }

    /**
     * @param  Collection<int, StorefrontSearchAlias>  $enabledAliases
     * @return array<string, string> alias_key => canonical_query (legacy helper)
     */
    public function buildMap(Collection $enabledAliases): array
    {
        $map = [];
        foreach ($this->buildPayload($enabledAliases)['aliases'] as $key => $entry) {
            $map[$key] = $entry['canonical_query'];
        }

        return $map;
    }

    /**
     * @param  array{version?: int, aliases?: array<string, mixed>}|array<string, string>  $payload
     */
    public function hash(array $payload): string
    {
        return hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));
    }

    /**
     * @param  array{version: int, aliases: array<string, array<string, string>>}  $payload
     */
    public function toThemeJavaScript(array $payload): string
    {
        $json = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

        return "window.OVS_SEARCH_QUERY_ALIASES=Object.freeze(JSON.parse('".addslashes($json)."'));\n";
    }
}
