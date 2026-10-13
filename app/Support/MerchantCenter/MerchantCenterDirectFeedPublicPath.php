<?php

declare(strict_types=1);

namespace App\Support\MerchantCenter;

use Illuminate\Http\Request;

final class MerchantCenterDirectFeedPublicPath
{
    public static function configuredPath(): string
    {
        $path = (string) config('merchant_center.direct_feed.public_uri_path', '/feeds/google/merchant-center.xml');

        return '/'.ltrim(trim($path), '/');
    }

    public static function normalizeRequestPath(Request $request): string
    {
        $path = '/'.ltrim($request->path(), '/');
        if (str_starts_with($path, '/index.php/')) {
            $path = '/'.ltrim(substr($path, strlen('/index.php/')), '/');
        }

        return $path;
    }

    public static function matchesRequest(Request $request): bool
    {
        return self::normalizeRequestPath($request) === self::configuredPath();
    }

    public static function publicUrl(): string
    {
        $base = rtrim((string) config('app.url', ''), '/');
        if ($base === '') {
            $base = 'https://ovs.centredentairevsl.com';
        }

        return $base.self::configuredPath();
    }
}
