<?php

declare(strict_types=1);

namespace App\Services\StorePreorders\Listing;

use App\DTOs\StorePreorders\StorePreorderListingPreview;
use App\Services\StorePreorders\Exceptions\StorePreorderListingCrawlException;
use App\Services\StorePreorders\StorePreorderSuggestedSellService;
use App\Support\StorePreorders\StorePreorderManualSku;
use Illuminate\Support\Facades\Http;

final class StorePreorderListingPreviewService
{
    public function __construct(
        private readonly StorePreorderListingCrawlerRegistry $crawlers,
        private readonly StorePreorderListingPhotoStagingService $photos,
        private readonly StorePreorderSuggestedSellService $suggestedSell,
    ) {}

    public function preview(string $url): StorePreorderListingPreview
    {
        $url = trim($url);
        $host = StorePreorderListingCrawlerRegistry::hostFromUrl($url);
        if ($host === '') {
            throw StorePreorderListingCrawlException::failed('Enter a valid product URL.');
        }

        $crawler = $this->crawlers->forUrl($url);
        if ($crawler === null) {
            throw StorePreorderListingCrawlException::noCrawler($host);
        }

        $crawl = $crawler->crawl($url);
        $images = $this->stageImages($crawl->imageUrls);
        $price = $crawl->retailPriceCad;
        $suggestedSku = trim((string) ($crawl->suggestedSku ?? ''));
        if ($suggestedSku === '') {
            $suggestedSku = StorePreorderManualSku::fromName($crawl->title);
        }
        $driver = $crawler->driver();
        $catalog = $this->catalogSuggest($driver, $price);

        return new StorePreorderListingPreview(
            host: $host,
            crawler: $driver,
            title: $crawl->title,
            suggestedSku: $suggestedSku,
            descriptionHtml: $crawl->descriptionHtml,
            etaDate: $crawl->etaDate,
            windowEndsOn: $crawl->windowEndsOn,
            retailPriceCad: $price,
            retailPriceNote: $price !== null ? $host.' $'.$price : null,
            images: $images,
            sourceUrl: $crawl->sourceUrl,
            suggestedSellingPriceCad: $catalog['sell'],
            estimatedLandedCad: $catalog['landed'],
            shippingPercent: $catalog['shipping_percent'],
            poCostCad: $driver === 'plamod' ? $price : null,
        );
    }

    /**
     * Plamod PDP $ is PO/preorder cost. Same catalog snap as PO set-prices
     * (`OpvStandardCatalogPrice`) via estimated landed + OPV margin.
     *
     * @return array{sell: ?string, landed: ?string, shipping_percent: ?float}
     */
    private function catalogSuggest(string $driver, ?string $poCost): array
    {
        if ($driver !== 'plamod') {
            return ['sell' => null, 'landed' => null, 'shipping_percent' => null];
        }

        return [
            'sell' => $this->suggestedSell->fromPoCost($poCost),
            'landed' => $this->suggestedSell->estimatedLanded($poCost),
            'shipping_percent' => $this->suggestedSell->shippingPercent(),
        ];
    }

    /**
     * @param  list<string>  $urls
     * @return list<array{id: string, preview_url: string}>
     */
    private function stageImages(array $urls): array
    {
        $urls = array_values(array_slice(array_values(array_unique($urls)), 0, 8));
        if ($urls === []) {
            return [];
        }

        $headers = [
            'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/123.0.0.0 Safari/537.36',
            'Accept' => 'image/avif,image/webp,image/apng,image/*,*/*;q=0.8',
        ];

        try {
            /** @var array<string, \Illuminate\Http\Client\Response|\Throwable> $responses */
            $responses = Http::connectTimeout(3)
                ->timeout(8)
                ->pool(function (\Illuminate\Http\Client\Pool $pool) use ($urls, $headers): void {
                    foreach ($urls as $index => $url) {
                        $pool->as((string) $index)
                            ->withHeaders($headers)
                            ->get($url);
                    }
                });
        } catch (\Throwable) {
            return [];
        }

        $staged = [];
        foreach ($urls as $index => $url) {
            $response = $responses[(string) $index] ?? null;
            $image = $this->imageFromResponse($url, $response);
            if ($image === null) {
                continue;
            }
            $staged[] = $this->photos->storeBytes($image['bytes'], $image['mime'], $image['filename']);
        }

        return $staged;
    }

    /**
     * @return array{bytes: string, mime: string, filename: string}|null
     */
    private function imageFromResponse(string $url, mixed $response): ?array
    {
        if (! $response instanceof \Illuminate\Http\Client\Response || ! $response->successful()) {
            return null;
        }
        $bytes = $response->body();
        if (strlen($bytes) < 80 || strlen($bytes) > 8_000_000) {
            return null;
        }
        $mime = $response->header('Content-Type') ?? 'image/jpeg';
        $mime = strtolower(trim(explode(';', $mime)[0] ?? 'image/jpeg'));
        if (! str_starts_with($mime, 'image/')) {
            $mime = 'image/jpeg';
        }

        return [
            'bytes' => $bytes,
            'mime' => $mime,
            'filename' => basename((string) parse_url($url, PHP_URL_PATH)) ?: 'image.jpg',
        ];
    }
}
