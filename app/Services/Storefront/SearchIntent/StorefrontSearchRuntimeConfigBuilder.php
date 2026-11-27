<?php

declare(strict_types=1);

namespace App\Services\Storefront\SearchIntent;

use App\Support\Storefront\StorefrontSearchResolverMode;

final class StorefrontSearchRuntimeConfigBuilder
{
    public function __construct(
        private readonly StorefrontSearchResolverSettingsService $settings,
    ) {}

    /**
     * @return array{resolver_mode: string, taxonomy_index_version: int, published_at: string}
     */
    public function build(): array
    {
        return [
            'resolver_mode' => $this->settings->activeMode()->value,
            'taxonomy_index_version' => StorefrontSearchIntentLexiconBuilder::PAYLOAD_VERSION,
            'published_at' => now()->toIso8601String(),
        ];
    }

    /**
     * @param  array{resolver_mode: string, taxonomy_index_version: int, published_at: string}  $config
     */
    public function toThemeJavaScript(array $config): string
    {
        $json = json_encode($config, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

        return "window.OVS_SEARCH_RUNTIME=Object.freeze(JSON.parse('".addslashes($json)."'));\n";
    }

    public function validateMode(string $mode): StorefrontSearchResolverMode
    {
        return StorefrontSearchResolverMode::tryFromString($mode);
    }
}
