<?php

declare(strict_types=1);

namespace App\Services\StorePreorders\Listing;

use App\Services\StorePreorders\Exceptions\StorePreorderListingCrawlException;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Process;

final class StorePreorderShopifyListingCrawler implements StorePreorderListingCrawler
{
    /** @var list<string> */
    private const HOSTS = [
        'fuwafuwaland.ca',
    ];

    /**
     * @param  (callable(string): array{status: int, body: string})|null  $productJsFetcher
     */
    public function __construct(
        private readonly StorePreorderListingEtaParser $etas,
        private readonly mixed $productJsFetcher = null,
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
        return 'shopify';
    }

    public function crawl(string $url): StorePreorderListingCrawlResult
    {
        $jsUrl = $this->productJsUrl($url);
        $host = StorePreorderListingCrawlerRegistry::hostFromUrl($url);
        $startedAt = microtime(true);

        try {
            $fetched = $this->fetchProductJs($jsUrl);
            for ($attempt = 1; $attempt <= 2 && $fetched['status'] === 429; $attempt++) {
                sleep(min(2 ** ($attempt - 1), 4));
                $fetched = $this->fetchProductJs($jsUrl);
            }
        } catch (\Throwable $exception) {
            Log::channel('external_api')->error('store_preorder_shopify_crawl_error', [
                'url' => $jsUrl,
                'host' => $host,
                'error' => $exception->getMessage(),
                'duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
            ]);
            throw StorePreorderListingCrawlException::failed(
                'Could not fetch the product page: '.$exception->getMessage(),
                $host,
            );
        }

        Log::channel('external_api')->info('store_preorder_shopify_crawl', [
            'url' => $jsUrl,
            'host' => $host,
            'status' => $fetched['status'],
            'duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
        ]);

        if ($fetched['status'] < 200 || $fetched['status'] >= 300) {
            $status = $fetched['status'];
            $message = $status === 429
                ? 'The store rate-limited the crawl (HTTP 429). Wait a minute and try Crawl again.'
                : 'Product page returned HTTP '.$status.'.';
            throw StorePreorderListingCrawlException::failed($message, $host);
        }

        $json = json_decode($fetched['body'], true);

        return $this->fromJson($url, $host, $json);
    }

    /**
     * Use CLI curl (not PHP libcurl): Cloudflare often rate-limits PHP's TLS
     * fingerprint while system curl still succeeds for the same origin.
     *
     * @return array{status: int, body: string}
     */
    /**
     * @return array{status: int, body: string}
     */
    private function fetchProductJs(string $jsUrl): array
    {
        if (is_callable($this->productJsFetcher)) {
            /** @var array{status: int, body: string} $fetched */
            $fetched = ($this->productJsFetcher)($jsUrl);

            return $fetched;
        }

        // Bare curl UA: Cloudflare often 429s browser-like UAs from this host while
        // default curl still returns 200 for the same Shopify .js endpoint.
        $process = new Process([
            'curl',
            '-sS',
            '-L',
            '-m',
            '15',
            '-H',
            'Accept: application/json',
            '-w',
            "\n__HTTP_STATUS__:%{http_code}",
            $jsUrl,
        ]);
        $process->setTimeout(20);
        $process->run();

        if (! $process->isSuccessful()) {
            throw new \RuntimeException(trim($process->getErrorOutput().' '.$process->getOutput()) ?: 'curl failed');
        }

        $output = $process->getOutput();
        if (! preg_match('/\n__HTTP_STATUS__:(\d+)\s*$/', $output, $matches)) {
            throw new \RuntimeException('curl response missing status.');
        }
        $status = (int) $matches[1];
        $body = (string) preg_replace('/\n__HTTP_STATUS__:\d+\s*$/', '', $output);

        return ['status' => $status, 'body' => $body];
    }

    private function productJsUrl(string $url): string
    {
        $parts = parse_url(trim($url));
        $scheme = is_string($parts['scheme'] ?? null) ? $parts['scheme'] : 'https';
        $host = is_string($parts['host'] ?? null) ? $parts['host'] : '';
        $path = is_string($parts['path'] ?? null) ? $parts['path'] : '';
        if ($host === '' || ! preg_match('#/products/[^/]+#', $path)) {
            throw StorePreorderListingCrawlException::failed(
                'URL must be a product page (/products/…).',
                StorePreorderListingCrawlerRegistry::normalizeHost($host),
            );
        }

        $path = preg_replace('#\.js$#', '', rtrim($path, '/')) ?? $path;

        return $scheme.'://'.$host.$path.'.js';
    }

    private function fromJson(string $url, string $host, mixed $json): StorePreorderListingCrawlResult
    {
        if (! is_array($json)) {
            throw StorePreorderListingCrawlException::failed('Product page was not Shopify JSON.', $host);
        }

        $title = trim((string) ($json['title'] ?? ''));
        if ($title === '') {
            throw StorePreorderListingCrawlException::failed('Product page has no title.', $host);
        }

        $body = $this->nullableHtml($json['body_html'] ?? null)
            ?? $this->nullableHtml($json['description'] ?? null);
        $eta = $this->etas->fromText($title.' '.strip_tags((string) ($body ?? '')));

        return new StorePreorderListingCrawlResult(
            title: $title,
            descriptionHtml: $body,
            etaDate: $eta,
            retailPriceCad: $this->priceCad($json),
            imageUrls: $this->imageUrls($json),
            sourceUrl: $url,
        );
    }

    private function nullableHtml(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $html = trim($value);

        return $html === '' ? null : $html;
    }

    /**
     * @param  array<string, mixed>  $json
     */
    private function priceCad(array $json): ?string
    {
        $cents = $json['price'] ?? null;
        if (! is_numeric($cents)) {
            return null;
        }
        $amount = ((int) $cents) / 100;
        if ($amount < 0.01) {
            return null;
        }

        return number_format($amount, 2, '.', '');
    }

    /**
     * @param  array<string, mixed>  $json
     * @return list<string>
     */
    private function imageUrls(array $json): array
    {
        $images = $json['images'] ?? [];
        if (! is_array($images)) {
            return [];
        }

        $urls = [];
        $featured = $json['featured_image'] ?? null;
        if (is_string($featured) && trim($featured) !== '') {
            $urls[] = str_starts_with(trim($featured), '//') ? 'https:'.trim($featured) : trim($featured);
        }
        foreach ($images as $image) {
            $src = is_array($image) ? ($image['src'] ?? null) : $image;
            if (! is_string($src) || trim($src) === '') {
                continue;
            }
            $src = trim($src);
            if (str_starts_with($src, '//')) {
                $src = 'https:'.$src;
            }
            $urls[] = $src;
        }

        return array_values(array_unique($urls));
    }
}
