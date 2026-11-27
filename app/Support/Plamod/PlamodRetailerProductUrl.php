<?php

declare(strict_types=1);

namespace App\Support\Plamod;

final class PlamodRetailerProductUrl
{
    /**
     * @return array{sku: string, pdp_url: string}|null
     */
    public static function parse(?string $raw): ?array
    {
        $trimmed = trim((string) $raw);
        if ($trimmed === '') {
            return null;
        }

        $candidate = $trimmed;
        if (! str_contains($candidate, '://')) {
            $candidate = 'https://plamod.com/'.ltrim($candidate, '/');
        }

        $parts = parse_url($candidate);
        if (! is_array($parts)) {
            return null;
        }

        $host = strtolower((string) ($parts['host'] ?? ''));
        if ($host !== 'plamod.com' && $host !== 'www.plamod.com') {
            return null;
        }

        $path = (string) ($parts['path'] ?? '');
        if (! preg_match('#/retailer/products/([^/]+)/?$#i', $path, $matches)) {
            return null;
        }

        $sku = rawurldecode($matches[1]);
        $sku = trim($sku);
        if ($sku === '' || strlen($sku) > 64) {
            return null;
        }

        $pdpUrl = 'https://plamod.com/retailer/products/'.rawurlencode($sku);

        return [
            'sku' => $sku,
            'pdp_url' => $pdpUrl,
        ];
    }

    /**
     * @return list<array{sku: string, pdp_url: string}>
     */
    public static function parseMany(string $blob): array
    {
        $lines = preg_split('/\R/u', $blob) ?: [];
        $seen = [];
        $out = [];

        foreach ($lines as $line) {
            $parsed = self::parse($line);
            if ($parsed === null) {
                continue;
            }
            $key = strtolower($parsed['sku']);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $out[] = $parsed;
        }

        return $out;
    }
}
