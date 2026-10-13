<?php

declare(strict_types=1);

namespace App\Support\Plamod;

final class PlamodProductImageUrl
{
    public static function toFullSize(?string $url): ?string
    {
        $url = is_string($url) ? trim($url) : '';
        if ($url === '') {
            return null;
        }
        if (str_starts_with($url, '//')) {
            $url = 'https:'.$url;
        }

        $upgraded = preg_replace('/-S(\.(png|jpe?g|webp|gif))(\?.*)?$/i', '$1$3', $url);

        return is_string($upgraded) && $upgraded !== '' ? $upgraded : $url;
    }

    public static function isProductImage(?string $url): bool
    {
        $url = is_string($url) ? trim($url) : '';
        if ($url === '' || ! preg_match('/plamod/i', $url)) {
            return false;
        }

        return ! preg_match('/icon|logo|avatar|placeholder|no[-_ ]?image|\.svg(?:\?|$)/i', $url);
    }

    public static function basePathKey(string $url): string
    {
        $full = self::toFullSize($url) ?? $url;
        $path = strtolower((string) parse_url($full, PHP_URL_PATH));
        $normalized = preg_replace('/-S(\.[a-z0-9]+)$/i', '$1', $path);

        return is_string($normalized) && $normalized !== '' ? $normalized : $path;
    }

    /**
     * @param  list<string>  $urls
     * @return list<string>
     */
    public static function uniqueFullSizeUrls(array $urls): array
    {
        $unique = [];
        $seen = [];
        foreach ($urls as $raw) {
            if (! is_string($raw)) {
                continue;
            }
            $full = self::toFullSize($raw);
            if ($full === null || ! self::isProductImage($full)) {
                continue;
            }
            $key = self::basePathKey($full);
            if ($key === '' || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $unique[] = $full;
        }

        return $unique;
    }
}
