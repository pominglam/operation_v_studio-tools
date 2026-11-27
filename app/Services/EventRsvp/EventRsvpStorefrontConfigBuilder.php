<?php

declare(strict_types=1);

namespace App\Services\EventRsvp;

use App\Http\Resources\Api\V1\EventRsvpOpeningResource;

final class EventRsvpStorefrontConfigBuilder
{
    public function __construct(
        private readonly EventRsvpOpeningService $openings,
    ) {}

    /**
     * @return array{
     *   enabled: bool,
     *   api_base: string|null,
     *   public_key: string|null,
     *   openings: list<array<string, mixed>>
     * }
     */
    public function build(): array
    {
        $publicKey = config('event_rsvp.storefront.public_key');
        $key = is_string($publicKey) && trim($publicKey) !== '' ? trim($publicKey) : null;
        $enabled = (bool) config('event_rsvp.storefront.enabled', true) && $key !== null;

        $appUrl = rtrim(trim((string) config('app.url')), '/');
        $apiBase = $appUrl !== '' ? $appUrl.'/api/v1' : null;

        /** @var list<array<string, mixed>> $openingRows */
        $openingRows = EventRsvpOpeningResource::collection(
            $this->openings->listBookableForStorefront(),
        )->resolve();

        return [
            'enabled' => $enabled,
            'api_base' => $apiBase,
            'public_key' => $key,
            'openings' => $openingRows,
        ];
    }

    /**
     * @param  array{
     *   enabled: bool,
     *   api_base: string|null,
     *   public_key: string|null,
     *   openings?: list<array<string, mixed>>
     * }  $config
     */
    public function toThemeJavaScript(array $config): string
    {
        $json = json_encode($config, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

        return "window.OVS_EVENT_RSVP=Object.freeze(JSON.parse('".addslashes($json)."'));\n";
    }
}
