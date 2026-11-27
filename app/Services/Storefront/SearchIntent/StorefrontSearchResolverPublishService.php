<?php

declare(strict_types=1);

namespace App\Services\Storefront\SearchIntent;

use App\Services\Storefront\SearchAliases\Exceptions\StorefrontSearchAliasPublishException;
use App\Services\Storefront\SearchAliases\StorefrontSearchAliasThemeWriterService;

final class StorefrontSearchResolverPublishService
{
    public function __construct(
        private readonly StorefrontSearchRuntimeConfigBuilder $runtimeConfig,
        private readonly StorefrontSearchAliasThemeWriterService $themeWriter,
        private readonly StorefrontSearchResolverSettingsService $settings,
    ) {}

    /**
     * @return array{theme_ids: array<int, string>, resolver_mode: string, published_at: string}
     */
    public function publishRuntimeOnly(): array
    {
        $config = $this->runtimeConfig->build();
        $javascript = $this->runtimeConfig->toThemeJavaScript($config);

        try {
            $themeIds = $this->themeWriter->upsertFiles([
                'assets/ovs-search-runtime-config.js' => $javascript,
            ]);
        } catch (StorefrontSearchAliasPublishException $exception) {
            throw $exception;
        }

        $this->writeLocalThemeMirror($javascript, 'assets/ovs-search-runtime-config.js');

        return [
            'theme_ids' => $themeIds,
            'resolver_mode' => $config['resolver_mode'],
            'published_at' => $config['published_at'],
        ];
    }

    private function writeLocalThemeMirror(string $javascript, string $filename): void
    {
        $mirrorRoot = realpath(base_path('../ovs-shopify-theme'));
        if ($mirrorRoot === false) {
            return;
        }

        $path = $mirrorRoot.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $filename);
        $dir = dirname($path);
        if (! is_dir($dir) && ! mkdir($dir, 0775, true) && ! is_dir($dir)) {
            return;
        }

        file_put_contents($path, $javascript);
    }
}
