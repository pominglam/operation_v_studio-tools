<?php

declare(strict_types=1);

namespace App\Services\Storefront;

/**
 * Shrinks Shopify CDN image URLs for the MK index Liquid size budget (256 KB).
 */
final class ModelKitStorefrontIndexImageUrlCompactor
{
    private const string FILES_PREFIX_PATTERN = '#^(https://cdn\.shopify\.com/s/files/(?:\d+/)+files/)#';

    /**
     * @param  array<int, string>  $urls
     * @return array{base: string, relative: array<string, string>} absolute URL → relative filename
     */
    public function compactMap(array $urls): array
    {
        $baseCounts = [];
        $parsed = [];
        foreach ($urls as $url) {
            $url = trim($url);
            if ($url === '' || ! preg_match(self::FILES_PREFIX_PATTERN, $url, $matches)) {
                continue;
            }
            $base = $matches[1];
            $relative = strtok(substr($url, strlen($base)), '?') ?: '';
            if ($relative === '') {
                continue;
            }
            $baseCounts[$base] = ($baseCounts[$base] ?? 0) + 1;
            $parsed[$url] = ['base' => $base, 'relative' => $relative];
        }

        if ($baseCounts === []) {
            return ['base' => '', 'relative' => []];
        }

        arsort($baseCounts);
        $base = (string) array_key_first($baseCounts);
        $relative = [];
        foreach ($parsed as $absolute => $parts) {
            if ($parts['base'] === $base) {
                $relative[$absolute] = $parts['relative'];
            }
        }

        return ['base' => $base, 'relative' => $relative];
    }
}
