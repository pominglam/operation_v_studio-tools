<?php

declare(strict_types=1);

namespace App\Services\Storefront\SearchTelemetry;

final class StorefrontSearchTelemetryConfigBuilder
{
    /**
     * @return array{enabled: bool, api_base: string, public_key: string|null}
     */
    public function build(): array
    {
        $publicKey = config('storefront_search.telemetry.public_key');
        $key = is_string($publicKey) && trim($publicKey) !== '' ? trim($publicKey) : null;
        $enabled = (bool) config('storefront_search.telemetry.enabled', true) && $key !== null;

        $appUrl = rtrim(trim((string) config('app.url')), '/');

        return [
            'enabled' => $enabled,
            'api_base' => $appUrl.'/api/v1/storefront/search-telemetry',
            'public_key' => $key,
        ];
    }

    /**
     * @param  array{enabled: bool, api_base: string, public_key: string|null}  $config
     */
    public function toThemeJavaScript(array $config): string
    {
        $json = json_encode($config, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

        return "window.OVS_SEARCH_TELEMETRY=Object.freeze(JSON.parse('".addslashes($json)."'));\n";
    }
}
