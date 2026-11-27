<?php

declare(strict_types=1);

namespace App\Support\Storefront;

use Illuminate\Http\Request;

final class StorefrontSearchTelemetryGate
{
    public static function matchesRequest(Request $request): bool
    {
        if (! $request->isMethod('POST')) {
            return false;
        }

        $path = '/'.ltrim($request->path(), '/');
        if (str_starts_with($path, '/index.php/')) {
            $path = '/'.ltrim(substr($path, strlen('/index.php/')), '/');
        }

        return $path === '/api/v1/storefront/search-telemetry';
    }

    public static function isAuthorized(Request $request): bool
    {
        if (! (bool) config('storefront_search.telemetry.enabled', true)) {
            return false;
        }

        $expected = config('storefront_search.telemetry.public_key');
        if (! is_string($expected) || trim($expected) === '') {
            return false;
        }

        $provided = $request->header('X-Storefront-Search-Telemetry-Key');

        return is_string($provided) && hash_equals($expected, $provided);
    }
}
