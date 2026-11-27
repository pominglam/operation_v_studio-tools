<?php

declare(strict_types=1);

namespace App\Services\Products;

use App\DAL\Products\ProductRepository;
use App\Models\Product;
use App\Models\ProductExternalAsset;
use App\Models\ProductExternalContent;
use App\Services\Shopify\ShopifyImageServeService;
use App\Services\Shopify\ShopifyImageUrlSigner;
use App\Support\Shopify\ShopifyPublicBodyHtmlSanitizer;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class ShopifyContentExportService
{
    public function __construct(
        private readonly ProductRepository $products,
        private readonly ProductExportService $exports,
        private readonly ShopifyImageUrlSigner $signer,
        private readonly ShopifyImageServeService $imageServe,
        private readonly ShopifyPublicBodyHtmlSanitizer $bodySanitizer,
    ) {}

    /**
     * @return array{
     *   export_id: string,
     *   storage_path: string,
     *   exported_products: int,
     *   exported_rows: int,
     *   skipped_missing_handle: array<int, array{sku:string, description:string}>,
     *   skipped_duplicate_handle: array<int, array{sku:string, description:string, handle:string}>,
     *   tunnel_base_url: string|null,
     *   images_enabled: bool
     * }
     */
    public function prepare(?string $tunnelBaseUrl, array $productUuids = []): array
    {
        return $this->prepareInternal(
            tunnelBaseUrl: $tunnelBaseUrl,
            productUuids: $productUuids,
            includeInventory: true,
        );
    }

    /**
     * @return array{
     *   export_id: string,
     *   storage_path: string,
     *   exported_products: int,
     *   exported_rows: int,
     *   skipped_missing_handle: array<int, array{sku:string, description:string}>,
     *   skipped_duplicate_handle: array<int, array{sku:string, description:string, handle:string}>,
     *   tunnel_base_url: string|null,
     *   images_enabled: bool
     * }
     */
    public function prepareNoInventory(?string $tunnelBaseUrl, array $productUuids = []): array
    {
        return $this->prepareInternal(
            tunnelBaseUrl: $tunnelBaseUrl,
            productUuids: $productUuids,
            includeInventory: false,
        );
    }

    public function bodyHtmlForProduct(Product $product): string
    {
        return $this->normalizeBodyHtmlForShopify($this->resolveBodyHtml($product));
    }

    /**
     * @return array<int, array{originalSource:string, alt:string, filename:string, contentType:string}>
     */
    public function productSetFilesForProduct(Product $product, ?string $tunnelBaseUrl): array
    {
        $tunnelBaseUrl = is_string($tunnelBaseUrl) ? trim($tunnelBaseUrl) : '';
        if ($tunnelBaseUrl === '') {
            return [];
        }

        $files = [];
        foreach ($this->imagesForProduct($product) as $asset) {
            if ($this->imageExceedsShopifyLimit($asset)) {
                Log::warning('shopify.image.skipped_over_size_limit', [
                    'sku' => (string) $product->sku,
                    'asset_id' => (int) $asset->id,
                    'filename' => (string) $asset->filename,
                ]);

                continue;
            }

            $filename = $this->publicImageFilename($asset);

            $files[] = [
                'originalSource' => $this->signedImageUrl($asset, $tunnelBaseUrl),
                'alt' => (string) $product->description,
                'filename' => $filename,
                'contentType' => 'IMAGE',
            ];
        }

        return $files;
    }

    /**
     * Readable Shopify image assets for push/export (excludes oversize / missing files).
     *
     * @return array<int, ProductExternalAsset>
     */
    public function pushableShopifyImageAssets(Product $product): array
    {
        return $this->imagesForProduct($product);
    }

    /**
     * @return array{
     *   export_id: string,
     *   storage_path: string,
     *   exported_products: int,
     *   exported_rows: int,
     *   skipped_missing_handle: array<int, array{sku:string, description:string}>,
     *   skipped_duplicate_handle: array<int, array{sku:string, description:string, handle:string}>,
     *   tunnel_base_url: string|null,
     *   images_enabled: bool
     * }
     */
    private function prepareInternal(?string $tunnelBaseUrl, array $productUuids, bool $includeInventory): array
    {
        $exportId = (string) Str::uuid();
        $storagePath = "exports/shopify_content/{$exportId}.csv";

        $header = $includeInventory ? $this->exports->shopifyHeader() : $this->exports->shopifyHeaderNoInventory();
        /** @var array<string, int> $idx */
        $idx = array_flip($header);

        $disk = Storage::disk('local');
        $disk->makeDirectory('exports/shopify_content');
        $abs = $disk->path($storagePath);

        $fh = fopen($abs, 'wb');
        if ($fh === false) {
            throw new \RuntimeException('Failed to create export file.');
        }

        $imagesEnabled = is_string($tunnelBaseUrl) && trim($tunnelBaseUrl) !== '';
        $tunnelBaseUrl = $imagesEnabled ? rtrim(trim($tunnelBaseUrl), '/') : null;

        $exportedProducts = 0;
        $exportedRows = 0;

        $skippedMissingHandle = [];
        $skippedDuplicateHandle = [];

        $usedHandles = [];

        try {
            fputcsv($fh, $header);

            $list = $productUuids === []
                ? $this->products->listForShopifyContentExport()
                : $this->products->listForShopifyContentExportByUuids($productUuids);

            foreach ($list as $product) {
                $handle = $this->ensureHandle($product, $usedHandles);
                if ($handle === null) {
                    $skippedMissingHandle[] = [
                        'sku' => (string) $product->sku,
                        'description' => (string) $product->description,
                    ];

                    continue;
                }

                if (isset($usedHandles[$handle]) && $usedHandles[$handle] !== $product->uuid) {
                    $skippedDuplicateHandle[] = [
                        'sku' => (string) $product->sku,
                        'description' => (string) $product->description,
                        'handle' => $handle,
                    ];

                    continue;
                }
                $usedHandles[$handle] = $product->uuid;

                $bodyHtml = $this->normalizeBodyHtmlForShopify($this->resolveBodyHtml($product));

                $row = $includeInventory
                    ? $this->exports->shopifyRow($product, $handle)
                    : $this->exports->shopifyRowNoInventory($product, $handle);
                $row[$idx['Body (HTML)']] = $bodyHtml;

                $images = $this->imagesForProduct($product);
                if ($imagesEnabled && $images !== []) {
                    $img1 = $images[0];
                    $row[$idx['Image Src']] = $this->signedImageUrl($img1, $tunnelBaseUrl);
                    $row[$idx['Image Position']] = '1';
                    $row[$idx['Image Alt Text']] = (string) $product->description;
                }

                fputcsv($fh, $row);
                $exportedRows++;
                $exportedProducts++;

                if ($imagesEnabled && count($images) > 1) {
                    $pos = 1;
                    foreach (array_slice($images, 1) as $img) {
                        $pos++;
                        $blank = array_fill(0, count($header), '');
                        $blank[$idx['Handle']] = $handle;
                        $blank[$idx['Image Src']] = $this->signedImageUrl($img, $tunnelBaseUrl);
                        $blank[$idx['Image Position']] = (string) $pos;
                        $blank[$idx['Image Alt Text']] = (string) $product->description;
                        fputcsv($fh, $blank);
                        $exportedRows++;
                    }
                }
            }
        } finally {
            fclose($fh);
        }

        return [
            'export_id' => $exportId,
            'storage_path' => $storagePath,
            'exported_products' => $exportedProducts,
            'exported_rows' => $exportedRows,
            'skipped_missing_handle' => $skippedMissingHandle,
            'skipped_duplicate_handle' => $skippedDuplicateHandle,
            'tunnel_base_url' => $tunnelBaseUrl,
            'images_enabled' => $imagesEnabled,
        ];
    }

    private function ensureHandle(Product $product, array &$usedHandles): ?string
    {
        $existing = is_string($product->handle) ? trim($product->handle) : '';
        if ($existing !== '') {
            return $existing;
        }

        $tmpUsed = [];
        foreach ($usedHandles as $h => $uuid) {
            $tmpUsed[(string) $h] = true;
        }

        $generated = $this->exports->shopifyHandleForProduct($product, $tmpUsed);
        $generated = trim($generated);
        if ($generated === '') {
            return null;
        }

        // Persist the canonical handle so future exports do not regenerate.
        $product->handle = $generated;
        $this->products->save($product);

        return $generated;
    }

    /**
     * HLJ -> competitor -> Plamod -> empty
     */
    private function resolveBodyHtml(Product $product): string
    {
        $preferred = is_string($product->preferred_description_source) ? trim($product->preferred_description_source) : '';
        if ($preferred !== '') {
            if ($preferred === 'other') {
                $blankManual = $this->preferredOtherBodyHtml($product);
                if ($blankManual !== null) {
                    return $blankManual;
                }
            }
            // If user has a preference, use it when it has non-empty HTML.
            if ($preferred === 'hlj') {
                $hlj = $product->hljExternalContent?->description_html;
                if (is_string($hlj) && trim($hlj) !== '') {
                    return $hlj;
                }
            }
            if ($preferred === 'plamod') {
                $plamod = $product->plamodExternalContent?->description_html;
                if (is_string($plamod) && trim($plamod) !== '') {
                    return $plamod;
                }
            }

            /** @var array<int, ProductExternalContent> $contents */
            $contents = $product->externalContents?->all() ?? [];
            foreach ($contents as $c) {
                if (! $c instanceof ProductExternalContent) {
                    continue;
                }
                if ($c->source !== $preferred) {
                    continue;
                }
                if (! is_string($c->description_html) || trim($c->description_html) === '') {
                    continue;
                }

                return (string) $c->description_html;
            }
        }

        $hlj = $product->hljExternalContent?->description_html;
        if (is_string($hlj) && trim($hlj) !== '') {
            return $hlj;
        }

        /** @var array<int, ProductExternalContent> $contents */
        $contents = $product->externalContents?->all() ?? [];
        $best = null;
        foreach ($contents as $c) {
            if (! $c instanceof ProductExternalContent) {
                continue;
            }
            if (in_array($c->source, ['hlj', 'plamod'], true)) {
                continue;
            }
            if (! is_string($c->description_html) || trim($c->description_html) === '') {
                continue;
            }

            if ($best === null) {
                $best = $c;

                continue;
            }
            $bestAt = $best->updated_at?->getTimestamp() ?? 0;
            $cAt = $c->updated_at?->getTimestamp() ?? 0;
            if ($cAt >= $bestAt) {
                $best = $c;
            }
        }
        if ($best !== null && is_string($best->description_html) && trim($best->description_html) !== '') {
            return (string) $best->description_html;
        }

        $plamod = $product->plamodExternalContent?->description_html;
        if (is_string($plamod) && trim($plamod) !== '') {
            return $plamod;
        }

        return '';
    }

    /**
     * Exact source=other row, including an intentional blank Manual override.
     */
    private function preferredOtherBodyHtml(Product $product): ?string
    {
        $contents = $product->externalContents?->all() ?? [];
        foreach ($contents as $c) {
            if (! $c instanceof ProductExternalContent) {
                continue;
            }
            if (strtolower(trim((string) $c->source)) !== 'other') {
                continue;
            }

            return is_string($c->description_html) ? (string) $c->description_html : '';
        }

        return null;
    }

    private function normalizeBodyHtmlForShopify(string $html): string
    {
        return $this->bodySanitizer->sanitize($html);
    }

    /**
     * @return array<int, ProductExternalAsset>
     */
    private function imagesForProduct(Product $product): array
    {
        $imgs = $product->shopifyImageAssets?->all() ?? [];

        /** @var array<int, ProductExternalAsset> $out */
        $out = [];
        foreach ($imgs as $a) {
            if ($a instanceof ProductExternalAsset && $this->isServableImage($a)) {
                $out[] = $a;
            }
        }

        return $out;
    }

    private function isServableImage(ProductExternalAsset $asset): bool
    {
        $resolved = $this->imageServe->resolve((int) $asset->id);
        if ($resolved === null) {
            return false;
        }

        /** @var FilesystemAdapter $disk */
        $disk = Storage::disk('local');
        $path = $resolved['storage_path'];

        try {
            if (! $disk->exists($path)) {
                return false;
            }
        } catch (\Throwable) {
            return false;
        }

        try {
            $abs = $disk->path($path);

            return is_string($abs) && $abs !== '' && is_file($abs) && is_readable($abs);
        } catch (\Throwable) {
            return false;
        }
    }

    private function signedImageUrl(ProductExternalAsset $asset, string $tunnelBaseUrl): string
    {
        $tunnelBaseUrl = rtrim($tunnelBaseUrl, '/');
        $expires = now()->addHours(72)->getTimestamp();
        $signed = $this->signer->sign((int) $asset->id, $expires);
        $publicToken = $this->signer->publicTokenFor((int) $asset->id);

        // IMPORTANT: Do not use query-string signatures here.
        // Shopify CSV imports may strip query parameters from Image Src URLs.
        $filename = rawurlencode($this->publicImageFilename($asset));

        return $tunnelBaseUrl.'/shopify-images/public/'.$publicToken.'/'.$signed['expires'].'/'.$signed['signature'].'/'.$filename;
    }

    private function publicImageFilename(ProductExternalAsset $asset): string
    {
        $filename = is_string($asset->filename) && trim($asset->filename) !== ''
            ? basename($asset->filename)
            : 'image.png';
        $extension = pathinfo($filename, PATHINFO_EXTENSION);
        $stem = pathinfo($filename, PATHINFO_FILENAME);
        $internalIdSuffix = '-'.(int) $asset->id;
        if (str_ends_with($stem, $internalIdSuffix)) {
            $stem = substr($stem, 0, -strlen($internalIdSuffix));
        }
        if (trim($stem, " \t\n\r\0\x0B.-_") === '') {
            $stem = 'product-image';
        }

        return $stem.($extension !== '' ? '.'.$extension : '');
    }

    /**
     * True when every readable Shopify image is over Shopify's 20MB upload limit.
     */
    public function shopifyImagesBlockedOnlyBySize(Product $product): bool
    {
        $readable = $this->imagesForProduct($product);
        if ($readable === []) {
            return false;
        }

        foreach ($readable as $asset) {
            if (! $this->imageExceedsShopifyLimit($asset)) {
                return false;
            }
        }

        return true;
    }

    private function imageExceedsShopifyLimit(ProductExternalAsset $asset): bool
    {
        $bytes = $this->imageByteSize($asset);

        return $bytes !== null && $bytes > (20 * 1024 * 1024);
    }

    private function imageByteSize(ProductExternalAsset $asset): ?int
    {
        $resolved = $this->imageServe->resolve((int) $asset->id);
        if ($resolved === null) {
            return null;
        }

        try {
            $abs = Storage::disk('local')->path($resolved['storage_path']);
        } catch (\Throwable) {
            return null;
        }

        if (! is_string($abs) || $abs === '' || ! is_file($abs)) {
            return null;
        }

        $bytes = filesize($abs);

        return $bytes === false ? null : $bytes;
    }
}
