<?php

declare(strict_types=1);

namespace App\Services\Shopify\Admin\Write;

/**
 * Keeps Google & YouTube off ERP "publish to all channels" until an explicit allowlist publishes SKUs.
 */
final class ShopifyPublicationScopeFilter
{
    /** @var list<string> */
    private const DEFAULT_EXCLUDED_NAMES = [
        'Google & YouTube',
    ];

    /**
     * @param  list<array{id?: string, name?: string}>  $publicationNodes
     * @return array<int, string>
     */
    public function publicationIdsForErpAutoPublish(array $publicationNodes): array
    {
        $excluded = $this->excludedPublicationNames();
        $ids = [];
        foreach ($publicationNodes as $node) {
            $name = is_string($node['name'] ?? null) ? trim($node['name']) : '';
            $id = is_string($node['id'] ?? null) ? trim($node['id']) : '';
            if ($id === '' || $name === '') {
                continue;
            }
            if (in_array($name, $excluded, true)) {
                continue;
            }
            $ids[] = $id;
        }

        return array_values(array_unique($ids));
    }

    public function googlePublicationName(): string
    {
        return 'Google & YouTube';
    }

    /**
     * @return list<string>
     */
    public function excludedPublicationNames(): array
    {
        /** @var list<string>|null $configured */
        $configured = config('merchant_center.excluded_auto_publish_publication_names');

        return is_array($configured) && $configured !== []
            ? $configured
            : self::DEFAULT_EXCLUDED_NAMES;
    }
}
