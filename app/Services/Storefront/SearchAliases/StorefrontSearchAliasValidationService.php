<?php

declare(strict_types=1);

namespace App\Services\Storefront\SearchAliases;

use App\Contracts\Storefront\StorefrontSearchAliasCollectionValidatorInterface;
use App\DAL\StorefrontSearchAliases\StorefrontSearchAliasRepository;
use App\Models\StorefrontSearchAlias;
use App\Services\Storefront\SearchAliases\Exceptions\StorefrontSearchAliasValidationException;
use App\Support\Storefront\StorefrontSearchAliasCollectionHandle;
use App\Support\Storefront\StorefrontSearchAliasKey;

final class StorefrontSearchAliasValidationService
{
    public function __construct(
        private readonly StorefrontSearchAliasRepository $aliases,
        private readonly StorefrontSearchAliasCollectionValidatorInterface $collectionValidator,
    ) {}

    /**
     * @return array{
     *     alias: string,
     *     alias_key: string,
     *     canonical_query: string,
     *     destination_type: string|null,
     *     destination_value: string|null
     * }
     */
    public function normalizeAttributes(
        string $alias,
        string $canonicalQuery,
        ?string $destinationType,
        ?string $destinationValue,
    ): array {
        $trimmedAlias = trim($alias);
        $trimmedCanonical = trim($canonicalQuery);

        if ($trimmedAlias === '') {
            throw new StorefrontSearchAliasValidationException('Alias is required.');
        }
        if ($trimmedCanonical === '') {
            throw new StorefrontSearchAliasValidationException('Canonical query is required.');
        }
        if (mb_strlen($trimmedAlias) > 255 || mb_strlen($trimmedCanonical) > 255) {
            throw new StorefrontSearchAliasValidationException('Alias and canonical query must be 255 characters or fewer.');
        }
        if (str_contains($trimmedAlias, "\0") || str_contains($trimmedCanonical, "\0")) {
            throw new StorefrontSearchAliasValidationException('Alias or canonical query contains invalid characters.');
        }

        $normalizedDestination = $this->normalizeDestination($destinationType, $destinationValue);

        return [
            'alias' => $trimmedAlias,
            'alias_key' => StorefrontSearchAliasKey::fromAlias($trimmedAlias),
            'canonical_query' => $trimmedCanonical,
            'destination_type' => $normalizedDestination['destination_type'],
            'destination_value' => $normalizedDestination['destination_value'],
        ];
    }

    /**
     * @return array{destination_type: string|null, destination_value: string|null}
     */
    private function normalizeDestination(?string $destinationType, ?string $destinationValue): array
    {
        $type = $destinationType !== null ? trim($destinationType) : null;
        if ($type === '' || $type === null) {
            return ['destination_type' => null, 'destination_value' => null];
        }

        if ($type !== StorefrontSearchAliasCollectionHandle::DESTINATION_TYPE_COLLECTION) {
            throw new StorefrontSearchAliasValidationException('Unsupported exact-intent destination type.');
        }

        $value = trim((string) $destinationValue);
        if ($value === '') {
            throw new StorefrontSearchAliasValidationException('Collection handle is required when routing to a collection.');
        }

        if (! StorefrontSearchAliasCollectionHandle::isValidFormat($value)) {
            throw new StorefrontSearchAliasValidationException(
                'Collection handle must use lowercase letters, numbers, and hyphens only.',
            );
        }

        $this->collectionValidator->assertCollectionAvailableOnOnlineStore($value);

        return [
            'destination_type' => StorefrontSearchAliasCollectionHandle::DESTINATION_TYPE_COLLECTION,
            'destination_value' => $value,
        ];
    }

    public function assertUniqueAliasKey(string $aliasKey, ?int $ignoreId = null): void
    {
        $existing = $this->aliases->findByAliasKey($aliasKey);
        if ($existing === null) {
            return;
        }
        if ($ignoreId !== null && $existing->id === $ignoreId) {
            return;
        }

        throw new StorefrontSearchAliasValidationException('An alias with the same spelling already exists (case and surrounding spaces are ignored).');
    }

    public function assertNoAliasLoop(StorefrontSearchAlias $candidate, string $aliasKey, string $canonicalQuery): void
    {
        $canonicalKey = StorefrontSearchAliasKey::fromAlias($canonicalQuery);
        if ($canonicalKey === '') {
            return;
        }

        $next = $this->aliases->findByAliasKey($canonicalKey);
        if ($next === null || ! $next->enabled || $next->id === $candidate->id) {
            return;
        }

        if ($next->alias_key === $aliasKey) {
            throw new StorefrontSearchAliasValidationException('Alias would create a redirect loop.');
        }

        $nextCanonicalKey = StorefrontSearchAliasKey::fromAlias($next->canonical_query);
        if ($nextCanonicalKey === $aliasKey) {
            throw new StorefrontSearchAliasValidationException('Alias would create a redirect loop.');
        }
    }
}
