<?php

declare(strict_types=1);

namespace App\Services\EventRsvp;

use App\DAL\EventRsvp\EventRsvpOpeningRepository;
use App\Models\EventRsvpOpening;
use App\Support\EventRsvp\EventRsvpClock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

final class EventRsvpOpeningService
{
    public function __construct(
        private readonly EventRsvpOpeningRepository $openings,
        private readonly EventRsvpSettingsService $settings,
    ) {}

    /** @return Collection<int, EventRsvpOpening> */
    public function listAll(): Collection
    {
        return $this->openings->listAll();
    }

    /** @return Collection<int, EventRsvpOpening> */
    public function listBookableForStorefront(): Collection
    {
        return $this->openings->listBookableForStorefront();
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function create(array $payload): EventRsvpOpening
    {
        $defaults = $this->settings->defaultsForNewOpening();

        return $this->openings->create([
            ...$defaults,
            ...$this->normalizeOpeningPayload($payload),
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function update(EventRsvpOpening $opening, array $payload): EventRsvpOpening
    {
        return $this->openings->update($opening, $this->normalizeOpeningPayload($payload));
    }

    public function delete(EventRsvpOpening $opening): void
    {
        $this->openings->delete($opening);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function normalizeOpeningPayload(array $payload): array
    {
        $out = $payload;

        if (isset($out['starts_at']) && is_string($out['starts_at'])) {
            $out['starts_at'] = CarbonImmutable::parse($out['starts_at'], EventRsvpClock::timezone());
        }
        if (isset($out['ends_at']) && is_string($out['ends_at'])) {
            $out['ends_at'] = CarbonImmutable::parse($out['ends_at'], EventRsvpClock::timezone());
        }
        if (isset($out['event_date']) && is_string($out['event_date'])) {
            $out['event_date'] = CarbonImmutable::parse($out['event_date'], EventRsvpClock::timezone())->toDateString();
        }

        return $out;
    }
}
