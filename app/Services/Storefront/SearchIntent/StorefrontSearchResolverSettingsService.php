<?php

declare(strict_types=1);

namespace App\Services\Storefront\SearchIntent;

use App\DAL\Maintenance\MaintenanceNoteRepository;
use App\Models\MaintenanceNote;
use App\Support\Storefront\StorefrontSearchResolverMode;
use App\Support\Storefront\StorefrontSearchResolverSettings;

final class StorefrontSearchResolverSettingsService
{
    public const string KEY = 'storefront_search_resolver';

    /** @var array{active_mode: string, updated_at: string|null, updated_by: string|null}|null */
    private ?array $cached = null;

    public function __construct(
        private readonly MaintenanceNoteRepository $notes,
    ) {}

    public function activeMode(): StorefrontSearchResolverMode
    {
        return StorefrontSearchResolverMode::tryFromString($this->get()['active_mode']);
    }

    /**
     * @return array{active_mode: string, updated_at: string|null, updated_by: string|null}
     */
    public function get(): array
    {
        return $this->cached ??= $this->load();
    }

    public function upsert(StorefrontSearchResolverMode $mode, ?string $updatedBy = null): MaintenanceNote
    {
        $this->cached = null;

        $payload = [
            'active_mode' => $mode->value,
            'updated_at' => now()->toIso8601String(),
            'updated_by' => $updatedBy,
        ];

        return $this->notes->upsert(self::KEY, StorefrontSearchResolverSettings::encode($payload));
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $settings = $this->get();
        $mode = StorefrontSearchResolverMode::tryFromString($settings['active_mode']);

        return [
            'active_mode' => $mode->value,
            'active_mode_label' => $mode->label(),
            'updated_at' => $settings['updated_at'],
            'updated_by' => $settings['updated_by'],
            'modes' => array_map(
                static fn (StorefrontSearchResolverMode $m): array => ['id' => $m->value, 'label' => $m->label()],
                StorefrontSearchResolverMode::cases(),
            ),
        ];
    }

    /**
     * @return array{active_mode: string, updated_at: string|null, updated_by: string|null}
     */
    private function load(): array
    {
        $note = $this->notes->findByKey(self::KEY);
        $body = $note?->body;
        if (! is_string($body) || trim($body) === '') {
            return StorefrontSearchResolverSettings::defaults();
        }

        try {
            /** @var array<string, mixed>|null $decoded */
            $decoded = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
            if (! is_array($decoded)) {
                return StorefrontSearchResolverSettings::defaults();
            }

            return StorefrontSearchResolverSettings::decodeStoredBody($decoded);
        } catch (\JsonException) {
            return StorefrontSearchResolverSettings::defaults();
        }
    }
}
