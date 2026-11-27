<?php

declare(strict_types=1);

namespace App\Services\StorePreorders\Listing;

use App\Services\Products\Http\PlamodScraper;
use App\Services\StorePreorders\Exceptions\StorePreorderListingCrawlException;
use App\Support\Plamod\PlamodProductImageUrl;
use App\Support\StorePreorders\StorePreorderClosingDate;
use Throwable;

final class StorePreorderPlamodListingCrawler implements StorePreorderListingCrawler
{
    /** @var list<string> */
    private const HOSTS = [
        'plamod.com',
    ];

    public function __construct(
        private readonly PlamodScraper $scraper,
        private readonly StorePreorderListingEtaParser $etas,
    ) {}

    /**
     * @return list<string>
     */
    public function hosts(): array
    {
        return self::HOSTS;
    }

    public function driver(): string
    {
        return 'plamod';
    }

    public function crawl(string $url): StorePreorderListingCrawlResult
    {
        $host = StorePreorderListingCrawlerRegistry::hostFromUrl($url);
        $sku = $this->skuFromUrl($url, $host);
        set_time_limit(180);
        try {
            $payload = $this->scraper->enrichPreorderPdpFieldsInteractive([$sku]);
        } catch (Throwable $exception) {
            throw StorePreorderListingCrawlException::failed(
                'Could not fetch the Plamod page: '.$exception->getMessage(),
                $host,
            );
        }

        return $this->fromEnrich($url, $host, $sku, $payload);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function fromEnrich(string $url, string $host, string $sku, array $payload): StorePreorderListingCrawlResult
    {
        if (($payload['ok'] ?? false) !== true) {
            $message = trim((string) ($payload['error_message'] ?? ''));
            throw StorePreorderListingCrawlException::failed(
                $message !== '' ? $message : 'Plamod scraper could not open that PDP.',
                $host,
            );
        }

        $rows = is_array($payload['results'] ?? null) ? $payload['results'] : [];
        $row = $rows[$sku] ?? null;
        if (! is_array($row)) {
            throw StorePreorderListingCrawlException::failed(
                'Plamod did not return product details for SKU '.$sku.'.',
                $host,
            );
        }

        $title = trim((string) ($row['product_name'] ?? ''));
        if ($title === '') {
            throw StorePreorderListingCrawlException::failed('Plamod page has no product name.', $host);
        }

        $html = $this->nullableHtml($row['description_html'] ?? null);
        $etaHaystack = $title.' '.strip_tags((string) ($html ?? ''))
            .' ETA: '.trim((string) ($row['eta_date'] ?? ''))
            .' release '.trim((string) ($row['release_date'] ?? ''));

        return new StorePreorderListingCrawlResult(
            title: $title,
            descriptionHtml: $html,
            etaDate: $this->etas->fromText($etaHaystack),
            retailPriceCad: $this->priceCad($row),
            imageUrls: $this->imageUrls($row),
            sourceUrl: $url,
            suggestedSku: $sku,
            windowEndsOn: $this->windowEndsOnFromRow($row),
        );
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function windowEndsOnFromRow(array $row): ?string
    {
        $dueRaw = $this->plamodPoDueRaw($row);
        if ($dueRaw === '') {
            return null;
        }

        return StorePreorderClosingDate::storeWindowFromPlamodDueText($dueRaw);
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function plamodPoDueRaw(array $row): string
    {
        $due = trim((string) ($row['po_due_date'] ?? ''));
        if ($due !== '') {
            return $due;
        }

        $offers = is_array($row['preorder_offers'] ?? null) ? $row['preorder_offers'] : [];
        foreach ($offers as $offer) {
            if (! is_array($offer)) {
                continue;
            }
            $candidate = trim((string) ($offer['po_due_date'] ?? ''));
            if ($candidate !== '') {
                return $candidate;
            }
        }

        return '';
    }

    private function skuFromUrl(string $url, string $host): string
    {
        $path = (string) (parse_url(trim($url), PHP_URL_PATH) ?? '');
        if (preg_match('#/retailer/products/([^/]+)/?$#', $path, $match) !== 1) {
            throw StorePreorderListingCrawlException::failed(
                'URL must be a Plamod retailer product page (/retailer/products/{sku}).',
                $host,
            );
        }
        $sku = rawurldecode($match[1]);
        $sku = trim($sku);
        if ($sku === '' || strlen($sku) > 64) {
            throw StorePreorderListingCrawlException::failed('Plamod URL has no SKU.', $host);
        }

        return $sku;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function priceCad(array $row): ?string
    {
        foreach (['price_preorder', 'price_stock'] as $key) {
            $raw = trim((string) ($row[$key] ?? ''));
            $raw = preg_replace('/[^0-9.]/', '', $raw) ?? $raw;
            if ($raw === '' || ! is_numeric($raw)) {
                continue;
            }
            $amount = (float) $raw;
            if ($amount < 0.01) {
                continue;
            }

            return number_format($amount, 2, '.', '');
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return list<string>
     */
    private function imageUrls(array $row): array
    {
        $urls = [];
        $rawList = $row['image_urls'] ?? null;
        if (is_array($rawList)) {
            foreach ($rawList as $raw) {
                $normalized = $this->normalizeImageUrl(is_string($raw) ? $raw : null);
                if ($normalized !== null) {
                    $urls[] = $normalized;
                }
            }
        }

        if ($urls === []) {
            $single = $this->normalizeImageUrl(
                is_string($row['image_url'] ?? null) ? $row['image_url'] : null,
            );
            if ($single !== null) {
                $urls[] = $single;
            }
        }

        foreach ($this->imageUrlsFromDescriptionHtml($row['description_html'] ?? null) as $fromHtml) {
            $urls[] = $fromHtml;
        }

        return PlamodProductImageUrl::uniqueFullSizeUrls($urls);
    }

    private function normalizeImageUrl(?string $url): ?string
    {
        $full = PlamodProductImageUrl::toFullSize($url);

        return $full !== null && PlamodProductImageUrl::isProductImage($full) ? $full : null;
    }

    /**
     * @return list<string>
     */
    private function imageUrlsFromDescriptionHtml(mixed $html): array
    {
        if (! is_string($html) || trim($html) === '') {
            return [];
        }

        $urls = [];
        if (preg_match_all('/<img[^>]+src=["\']([^"\']+)["\']/i', $html, $matches) > 0) {
            foreach ($matches[1] as $src) {
                $normalized = $this->normalizeImageUrl(is_string($src) ? $src : null);
                if ($normalized !== null) {
                    $urls[] = $normalized;
                }
            }
        }

        return $urls;
    }

    private function nullableHtml(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $html = trim($value);

        return $html === '' ? null : $html;
    }
}
