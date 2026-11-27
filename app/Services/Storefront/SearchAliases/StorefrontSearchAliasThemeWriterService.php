<?php

declare(strict_types=1);

namespace App\Services\Storefront\SearchAliases;

use App\Contracts\Shopify\ShopifyAdminGraphQlClientInterface;
use App\Services\Shopify\Admin\GraphQl\ShopifyAdminGraphQlMutations;
use App\Services\Storefront\SearchAliases\Exceptions\StorefrontSearchAliasPublishException;

final class StorefrontSearchAliasThemeWriterService
{
    public function __construct(
        private readonly ShopifyAdminGraphQlClientInterface $client,
    ) {}

    /**
     * @return array<int, string>
     */
    public function themeIds(): array
    {
        $configured = config('shopify.search_query_aliases.theme_ids', []);
        if (! is_array($configured)) {
            return [];
        }

        $ids = [];
        foreach ($configured as $themeId) {
            $trimmed = trim((string) $themeId);
            if ($trimmed !== '') {
                $ids[] = $trimmed;
            }
        }

        return array_values(array_unique($ids));
    }

    public function filename(): string
    {
        $filename = trim((string) config('shopify.search_query_aliases.filename', 'assets/ovs-search-query-aliases.js'));

        return $filename !== '' ? $filename : 'assets/ovs-search-query-aliases.js';
    }

    /**
     * @return array<int, string>
     */
    public function upsert(string $javascriptBody): array
    {
        return $this->upsertFiles([$this->filename() => $javascriptBody]);
    }

    /**
     * @param  array<string, string>  $filesByFilename
     * @return array<int, string>
     */
    public function upsertFiles(array $filesByFilename): array
    {
        $themeIds = $this->themeIds();
        if ($themeIds === []) {
            throw new StorefrontSearchAliasPublishException('No Shopify theme IDs configured for search alias publication.');
        }

        if ($filesByFilename === []) {
            throw new StorefrontSearchAliasPublishException('No theme files provided for search publication.');
        }

        foreach ($themeIds as $themeId) {
            $this->upsertThemeFiles($themeId, $filesByFilename);
        }

        return $themeIds;
    }

    /**
     * @param  array<string, string>  $filesByFilename
     */
    private function upsertThemeFiles(string $themeId, array $filesByFilename): void
    {
        $files = [];
        foreach ($filesByFilename as $filename => $body) {
            $name = trim($filename);
            if ($name === '') {
                continue;
            }
            $files[] = [
                'filename' => $name,
                'body' => [
                    'type' => 'TEXT',
                    'value' => $body,
                ],
            ];
        }

        $response = $this->client->query(ShopifyAdminGraphQlMutations::THEME_FILES_UPSERT, [
            'themeId' => $this->themeGid($themeId),
            'files' => $files,
        ]);

        $this->assertUpsertOk($themeId, $response);
    }

    /**
     * @param  array<string, mixed>  $response
     */
    private function assertUpsertOk(string $themeId, array $response): void
    {
        $graphErrors = $response['errors'] ?? [];
        if (is_array($graphErrors) && $graphErrors !== []) {
            $message = (string) ($graphErrors[0]['message'] ?? 'themeFilesUpsert GraphQL error');
            throw new StorefrontSearchAliasPublishException("Search alias publish failed for theme {$themeId}: {$message}");
        }

        $userErrors = $response['data']['themeFilesUpsert']['userErrors'] ?? [];
        if (is_array($userErrors) && $userErrors !== []) {
            $message = (string) ($userErrors[0]['message'] ?? 'themeFilesUpsert user error');
            throw new StorefrontSearchAliasPublishException("Search alias publish failed for theme {$themeId}: {$message}");
        }
    }

    private function themeGid(string $themeId): string
    {
        $id = trim($themeId);
        if (str_starts_with($id, 'gid://')) {
            return $id;
        }

        return 'gid://shopify/OnlineStoreTheme/'.$id;
    }
}
