<?php

declare(strict_types=1);

namespace App\Services\MerchantCenter\DirectFeed;

use App\Models\Product;
use App\Services\MerchantCenter\Exceptions\MerchantCenterDirectFeedGenerationException;
use App\Services\Products\ShopifyContentExportService;
use App\Support\MerchantCenter\MerchantCenterDirectFeedPublicPath;
use App\Support\MerchantCenter\MerchantCenterInitialBatchLoader;
use App\Support\MerchantCenter\MerchantCenterLaunchEligibility;
use Illuminate\Support\Facades\Log;

final class MerchantCenterDirectFeedService
{
    public function __construct(
        private readonly MerchantCenterInitialBatchLoader $batchLoader,
        private readonly MerchantCenterLaunchEligibility $eligibility,
        private readonly ShopifyContentExportService $contentExport,
        private readonly MerchantCenterDirectFeedShopifySnapshotService $shopifySnapshot,
        private readonly MerchantCenterDirectFeedXmlSerializer $xmlSerializer,
        private readonly MerchantCenterDirectFeedStorageService $storage,
        private readonly MerchantCenterDirectFeedImageUrlResolver $feedImageUrl,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function generateReport(bool $writeToDisk): array
    {
        $batchPath = base_path((string) config('merchant_center.initial_batch_csv'));
        $batch = $this->batchLoader->loadValidated($batchPath);
        $baseUrl = rtrim((string) config('storefront_classification.storefront_base_url', 'https://operationvstudio.com'), '/');

        $items = [];
        $errors = [];
        $availabilityCounts = ['in_stock' => 0, 'out_of_stock' => 0];

        foreach ($batch as $row) {
            $sku = $row['sku'];
            try {
                $item = $this->buildItem($row, $baseUrl);
                $items[] = $item;
                $availabilityCounts[$item['availability'] === 'in_stock' ? 'in_stock' : 'out_of_stock']++;
            } catch (MerchantCenterDirectFeedGenerationException $e) {
                $errors[] = ['sku' => $sku, 'reason' => $e->getMessage()];
            }
        }

        $ids = array_column($items, 'id');
        $report = [
            'approved_ids' => count($batch),
            'records_generated' => count($items),
            'duplicate_ids' => count($ids) - count(array_unique($ids)),
            'errors' => $errors,
            'availability' => $availabilityCounts,
            'public_url' => MerchantCenterDirectFeedPublicPath::publicUrl(),
            'xml_valid' => false,
            'written' => false,
        ];

        if ($errors !== [] || count($items) !== count($batch)) {
            Log::channel('shopify')->error('merchant_center.direct_feed.generation_failed', $report);

            return $report;
        }

        $xml = $this->xmlSerializer->serialize(
            $baseUrl,
            (string) config('merchant_center.direct_feed.channel_title'),
            $items,
        );
        $report['xml_valid'] = $this->isValidXml($xml);

        if (! $report['xml_valid']) {
            $errors[] = ['sku' => '*', 'reason' => 'invalid_xml_document'];

            return $report;
        }

        if ($writeToDisk && $report['xml_valid']) {
            $this->storage->writeAtomically($xml);
            $report['written'] = true;
        }

        $report['xml_bytes'] = strlen($xml);

        return $report;
    }

    /**
     * @param  array<string, string>  $row
     * @return array<string, string>
     */
    private function buildItem(array $row, string $baseUrl): array
    {
        $sku = $row['sku'];
        $product = Product::query()->where('sku', '=', $sku)->first();
        if (! $product instanceof Product) {
            throw new MerchantCenterDirectFeedGenerationException('missing_erp_product');
        }

        if ($this->eligibility->isOpenStorePreorder((int) $product->id)) {
            throw new MerchantCenterDirectFeedGenerationException('open_deposit_preorder_excluded');
        }

        $snapshot = $this->shopifySnapshot->snapshotForSku($sku);
        if ($snapshot === null) {
            throw new MerchantCenterDirectFeedGenerationException('missing_shopify_mirror');
        }

        if ($this->eligibility->isDepositPreorderListing($product, $snapshot['price'], $snapshot['tags'])) {
            throw new MerchantCenterDirectFeedGenerationException('deposit_preorder_price_excluded');
        }

        if (! $this->eligibility->descriptionSafe($product)) {
            throw new MerchantCenterDirectFeedGenerationException('description_not_safe');
        }

        $brand = $snapshot['vendor'] !== '' ? $snapshot['vendor'] : $row['proposed_shopify_vendor'];
        if (! in_array($brand, MerchantCenterLaunchEligibility::HIGH_CONFIDENCE_PUBLIC_BRANDS, true)) {
            throw new MerchantCenterDirectFeedGenerationException('brand_not_high_confidence');
        }

        $gtin = $snapshot['barcode'] !== '' ? $snapshot['barcode'] : $row['gtin'];
        if (! $this->eligibility->isValidGtin($gtin)) {
            throw new MerchantCenterDirectFeedGenerationException('invalid_gtin');
        }

        if ($snapshot['image_url'] === '' || ! str_starts_with($snapshot['image_url'], 'https://')) {
            throw new MerchantCenterDirectFeedGenerationException('missing_public_image');
        }

        if ($snapshot['price'] <= 0) {
            throw new MerchantCenterDirectFeedGenerationException('missing_price');
        }

        $handle = $snapshot['handle'] !== '' ? $snapshot['handle'] : $row['handle'];
        $title = $snapshot['title'] !== '' ? $snapshot['title'] : $row['title'];
        $html = $this->contentExport->bodyHtmlForProduct($product);
        $description = trim(preg_replace('/\s+/u', ' ', strip_tags($html)) ?? '');
        if ($description === '') {
            throw new MerchantCenterDirectFeedGenerationException('empty_description');
        }

        $qty = $snapshot['inventory_quantity'];

        return [
            'id' => $sku,
            'title' => $title,
            'description' => mb_substr($description, 0, 5000),
            'link' => $baseUrl.'/products/'.$handle,
            'image_link' => $this->feedImageUrl->forGoogleMerchant(
                $snapshot['image_url'],
                $snapshot['image_width'],
                $snapshot['image_height'],
            ),
            'availability' => $qty > 0 ? 'in_stock' : 'out_of_stock',
            'price' => number_format($snapshot['price'], 2, '.', '').' CAD',
            'condition' => 'new',
            'brand' => $brand,
            'gtin' => preg_replace('/\D+/', '', $gtin) ?? '',
        ];
    }

    private function isValidXml(string $xml): bool
    {
        if ($xml === '') {
            return false;
        }
        $previous = libxml_use_internal_errors(true);
        $doc = simplexml_load_string($xml);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return $doc !== false;
    }
}
