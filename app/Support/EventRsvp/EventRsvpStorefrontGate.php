<?php

declare(strict_types=1);

namespace App\Support\EventRsvp;

use Illuminate\Http\Request;

final class EventRsvpStorefrontGate
{
    public static function matchesRequest(Request $request): bool
    {
        $path = '/'.ltrim($request->path(), '/');
        if (str_starts_with($path, '/index.php/')) {
            $path = '/'.ltrim(substr($path, strlen('/index.php/')), '/');
        }

        return str_starts_with($path, '/api/v1/storefront/event-rsvp');
    }

    public static function isAuthorized(Request $request): bool
    {
        if (! (bool) config('event_rsvp.storefront.enabled', true)) {
            return false;
        }

        $expected = config('event_rsvp.storefront.public_key');
        if (! is_string($expected) || trim($expected) === '') {
            return false;
        }

        $provided = $request->header('X-Storefront-Event-Rsvp-Key');

        return is_string($provided) && hash_equals($expected, $provided);
    }

    public static function customerGid(Request $request): ?string
    {
        $gid = $request->header('X-Shopify-Customer-Gid');
        if (! is_string($gid)) {
            return null;
        }

        $trimmed = trim($gid);

        return $trimmed !== '' ? $trimmed : null;
    }
}
