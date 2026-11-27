<?php

declare(strict_types=1);

namespace App\Services\Products\FuwaFuwa;

use App\DAL\Products\ProductExternalAssetRepository;
use App\DAL\Products\ProductExternalContentRepository;
use App\Models\Product;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

final class FuwaFuwaContentSyncService
{
    public const string SOURCE = 'fuwa_fuwa';

    private const float MIN_TITLE_SCORE = 0.35;

    public function __construct(
        private readonly FuwaFuwaShopifyClient $http,
        private readonly ProductExternalContentRepository $contents,
        private readonly ProductExternalAssetRepository $assets,
    ) {}

    /**
     * @param  callable(string):void|null  $trace
     */
    public function syncForProduct(Product $product, ?string $syncUuid = null, ?callable $trace = null): void
    {
        $name = is_string($product->description ?? null) ? trim((string) $product->description) : '';
        $sku = is_string($product->sku ?? null) ? trim((string) $product->sku) : '';
        $target = $name !== '' ? $name : $sku;
        $terms = $this->searchTerms($name, $sku);

        Log::info('fuwa_fuwa.sync.start', [
            'sync_uuid' => $syncUuid,
            'sku' => $sku !== '' ? $sku : null,
            'terms_count' => count($terms),
        ]);
        $this->trace($trace, 'plan', ['terms_count' => (string) count($terms)]);

        $best = $this->resolveBestPdp($terms, $target, $trace);
        if ($best === null) {
            $this->clearExternal($product);
            $this->trace($trace, 'summary', ['result' => 'pdp_not_found']);

            return;
        }

        $this->finishPdpSync($product, $best, $trace);
    }

    /**
     * @param  array{url: string, title: string}  $best
     * @param  callable(string):void|null  $trace
     */
    private function finishPdpSync(Product $product, array $best, ?callable $trace): void
    {
        $this->trace($trace, 'pdp_found', ['pdp' => $best['url'], 'title' => $best['title']]);

        try {
            $js = $this->http->get($this->productJsUrl($best['url']));
        } catch (Throwable $e) {
            $this->trace($trace, 'summary', ['result' => 'pdp_connect_failed', 'message' => $e->getMessage()]);

            return;
        }
        if ($js['status'] < 200 || $js['status'] >= 300) {
            $this->trace($trace, 'summary', ['result' => 'pdp_fetch_failed', 'http' => (string) $js['status']]);

            return;
        }

        /** @var array<string, mixed>|null $json */
        $json = json_decode($js['body'], true);
        if (! is_array($json)) {
            $this->trace($trace, 'summary', ['result' => 'pdp_json_invalid']);

            return;
        }

        $title = trim((string) ($json['title'] ?? $best['title']));
        $desc = $this->nullableHtml($json['body_html'] ?? null)
            ?? $this->nullableHtml($json['description'] ?? null);
        $imageUrls = $this->imageUrls($json);
        $this->trace($trace, 'images_extracted', ['count' => (string) count($imageUrls)]);

        $assetRows = $this->downloadImageAssets($product, $imageUrls, $best['url']);
        $this->assets->replaceForProduct((int) $product->id, self::SOURCE, $assetRows);
        $this->contents->upsertForProduct(
            productId: (int) $product->id,
            source: self::SOURCE,
            title: $title !== '' ? $title : $best['title'],
            descriptionHtml: $desc,
            attributes: null,
            sourceUrl: $best['url'],
        );
        $this->trace($trace, 'summary', [
            'result' => 'ok',
            'pdp' => $best['url'],
            'images_downloaded' => (string) count($assetRows),
        ]);
    }

    /**
     * @param  array<int, string>  $terms
     * @return array{url: string, title: string}|null
     */
    private function resolveBestPdp(array $terms, string $targetName, ?callable $trace): ?array
    {
        $best = null;
        $bestScore = -1.0;

        foreach ($terms as $term) {
            $q = trim($term);
            if ($q === '') {
                continue;
            }
            $picked = $this->searchSuggest($q, $trace);
            if ($picked === null) {
                continue;
            }
            $score = $this->titleScore($picked['title'], $targetName);
            $this->trace($trace, 'search_picked', [
                'q' => $q,
                'pdp' => $picked['url'],
                'score' => number_format($score, 3, '.', ''),
            ]);
            if ($score > $bestScore) {
                $bestScore = $score;
                $best = $picked;
            }
            if ($bestScore >= 0.8) {
                break;
            }
        }

        if ($best === null || $bestScore < self::MIN_TITLE_SCORE) {
            return null;
        }

        return $best;
    }

    /**
     * @return array{url: string, title: string}|null
     */
    private function searchSuggest(string $q, ?callable $trace): ?array
    {
        $suggestUrl = FuwaFuwaShopifyClient::BASE_URL.'/search/suggest.json?'.http_build_query([
            'q' => $q,
            'resources' => [
                'type' => 'product',
                'limit' => 12,
                'options' => ['unavailable_products' => 'show'],
            ],
        ]);
        $this->trace($trace, 'suggest_try', ['q' => $q, 'url' => $suggestUrl]);

        try {
            $res = $this->http->get($suggestUrl);
        } catch (Throwable $e) {
            $this->trace($trace, 'suggest_error', ['q' => $q, 'message' => $e->getMessage()]);

            return null;
        }
        if ($res['status'] < 200 || $res['status'] >= 300) {
            $this->trace($trace, 'suggest_http_failed', ['q' => $q, 'http' => (string) $res['status']]);

            return null;
        }

        /** @var array<string, mixed>|null $json */
        $json = json_decode($res['body'], true);
        /** @var array<int, array<string, mixed>> $products */
        $products = Arr::get(is_array($json) ? $json : [], 'resources.results.products', []);
        if (! is_array($products) || $products === []) {
            return null;
        }

        return $this->pickBestCandidate($products, $q);
    }

    /**
     * @param  array<int, array<string, mixed>>  $products
     * @return array{url: string, title: string}|null
     */
    private function pickBestCandidate(array $products, string $q): ?array
    {
        $best = null;
        $bestScore = -1.0;
        foreach ($products as $product) {
            $title = trim((string) ($product['title'] ?? ''));
            $handle = trim((string) ($product['handle'] ?? ''));
            $rel = trim((string) ($product['url'] ?? ''));
            if ($title === '') {
                continue;
            }
            $url = $this->absoluteProductUrl($handle, $rel);
            if ($url === null) {
                continue;
            }
            $score = $this->titleScore($title, $q);
            if ($score > $bestScore) {
                $bestScore = $score;
                $best = ['url' => $url, 'title' => $title];
            }
        }

        return $best;
    }

    private function absoluteProductUrl(string $handle, string $rel): ?string
    {
        if ($handle !== '') {
            return FuwaFuwaShopifyClient::BASE_URL.'/products/'.$handle;
        }
        if ($rel === '') {
            return null;
        }
        $path = parse_url($rel, PHP_URL_PATH);
        $path = is_string($path) && $path !== '' ? $path : $rel;

        return FuwaFuwaShopifyClient::BASE_URL.'/'.ltrim($path, '/');
    }

    /**
     * @return array<int, string>
     */
    private function searchTerms(string $name, string $sku): array
    {
        $terms = [];
        if ($name !== '') {
            $terms[] = $name;
            $stripParens = trim(preg_replace('/\([^)]*\)/u', ' ', $name) ?? $name);
            $stripParens = trim(preg_replace('/\s+/u', ' ', $stripParens) ?? $stripParens);
            if ($stripParens !== '' && $stripParens !== $name) {
                $terms[] = $stripParens;
            }
            $withoutBrand = trim(preg_replace('/^SNAA\s+/i', '', $stripParens !== '' ? $stripParens : $name) ?? '');
            if ($withoutBrand !== '' && ! in_array($withoutBrand, $terms, true)) {
                $terms[] = $withoutBrand;
            }
        }
        foreach ($this->skuCodeTerms($sku) as $code) {
            $terms[] = $code;
        }
        if ($sku !== '') {
            $terms[] = $sku;
        }

        return array_values(array_unique(array_filter(
            array_map(static fn (string $v): string => trim($v), $terms),
            static fn (string $v): bool => $v !== '',
        )));
    }

    /**
     * @return array<int, string>
     */
    private function skuCodeTerms(string $sku): array
    {
        if ($sku === '') {
            return [];
        }
        $out = [];
        if (preg_match_all('/\b([a-z]{1,4}-\d{2,4})\b/i', $sku, $m) > 0) {
            foreach ($m[1] as $code) {
                $code = strtoupper(trim((string) $code));
                if ($code !== '') {
                    $out[] = $code;
                }
            }
        }

        return $out;
    }

    private function titleScore(string $title, string $target): float
    {
        $a = $this->tokens($title);
        $b = $this->tokens($target);
        if ($a === [] || $b === []) {
            return 0.0;
        }
        $hits = 0;
        foreach ($b as $token) {
            if (in_array($token, $a, true)) {
                $hits++;
            }
        }
        $base = $hits / max(1, count($b));

        return max(0.0, $base - $this->editionMismatchPenalty($a, $b));
    }

    /**
     * Penalize color/edition words present on the candidate but not on the ERP title
     * (e.g. Purple Version vs Revived / Soul Awakening).
     *
     * @param  array<int, string>  $candidateTokens
     * @param  array<int, string>  $targetTokens
     */
    private function editionMismatchPenalty(array $candidateTokens, array $targetTokens): float
    {
        $edition = [
            'purple', 'red', 'blue', 'green', 'gold', 'silver', 'chrome', 'clear',
            'special', 'metallic', 'limited', 'exclusive', 'phantom', 'flame',
        ];
        $penalty = 0.0;
        foreach ($edition as $token) {
            if (in_array($token, $candidateTokens, true) && ! in_array($token, $targetTokens, true)) {
                $penalty += 0.2;
            }
        }

        return $penalty;
    }

    /**
     * @return array<int, string>
     */
    private function tokens(string $s): array
    {
        $s = mb_strtolower($s);
        $s = trim(preg_replace('/[^a-z0-9]+/u', ' ', $s) ?? $s);
        $s = trim(preg_replace('/\s+/u', ' ', $s) ?? $s);
        if ($s === '') {
            return [];
        }
        $stop = ['model', 'kit', 'the', 'and', 'ver', 'version', 'snaa'];

        return array_values(array_filter(
            explode(' ', $s),
            static fn (string $t): bool => $t !== '' && ! in_array($t, $stop, true),
        ));
    }

    /**
     * @param  array<int, string>  $imageUrls
     * @return array<int, array{kind: string, storage_path: string, filename: string, mime_type?: string|null, size_bytes?: int|null, origin_url?: string|null, checksum_sha256?: string|null}>
     */
    private function downloadImageAssets(Product $product, array $imageUrls, string $pdpUrl): array
    {
        $disk = Storage::disk('local');
        $safeSku = preg_replace('/[^a-zA-Z0-9_-]/', '_', (string) $product->sku) ?: 'unknown';
        $rows = [];
        $index = 0;
        foreach (array_slice($imageUrls, 0, 40) as $url) {
            $row = $this->downloadOneImage($url, $pdpUrl, $safeSku, ++$index, $disk);
            if ($row !== null) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    /**
     * @return array{kind: string, storage_path: string, filename: string, mime_type?: string|null, size_bytes?: int|null, origin_url?: string|null, checksum_sha256?: string|null}|null
     */
    private function downloadOneImage(string $url, string $pdpUrl, string $safeSku, int $index, mixed $disk): ?array
    {
        $url = trim($url);
        if ($url === '') {
            return null;
        }
        try {
            $res = $this->http->getBinary($url, $pdpUrl);
        } catch (Throwable) {
            return null;
        }
        if ($res['status'] < 200 || $res['status'] >= 300 || $res['body'] === '') {
            return null;
        }
        $mime = is_string($res['content_type'] ?? null) ? trim(explode(';', (string) $res['content_type'])[0]) : null;
        if (! is_string($mime) || ! str_starts_with($mime, 'image/')) {
            return null;
        }
        $ext = match ($mime) {
            'image/jpeg', 'image/jpg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'image/gif' => 'gif',
            default => 'jpg',
        };
        $filename = "fuwa-fuwa-{$safeSku}-{$index}.{$ext}";
        $storagePath = "fuwa_fuwa/images/{$safeSku}/{$filename}";
        $disk->put($storagePath, $res['body']);

        return [
            'kind' => 'image',
            'storage_path' => $storagePath,
            'filename' => $filename,
            'mime_type' => $mime,
            'size_bytes' => strlen($res['body']),
            'origin_url' => $url,
            'checksum_sha256' => hash('sha256', $res['body']),
        ];
    }

    /**
     * @param  array<string, mixed>  $json
     * @return array<int, string>
     */
    private function imageUrls(array $json): array
    {
        $images = $json['images'] ?? [];
        if (! is_array($images)) {
            return [];
        }
        $urls = [];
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

    private function productJsUrl(string $url): string
    {
        $parts = parse_url(trim($url));
        $path = is_string($parts['path'] ?? null) ? (string) $parts['path'] : '';
        $path = preg_replace('#\.js$#', '', rtrim($path, '/')) ?? $path;

        return FuwaFuwaShopifyClient::BASE_URL.$path.'.js';
    }

    private function nullableHtml(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $html = trim($value);

        return $html === '' ? null : $html;
    }

    private function clearExternal(Product $product): void
    {
        $this->contents->upsertForProduct((int) $product->id, self::SOURCE, null, null, null, null);
        $this->assets->replaceForProduct((int) $product->id, self::SOURCE, []);
    }

    /**
     * @param  callable(string):void|null  $trace
     * @param  array<string, mixed>  $data
     */
    private function trace(?callable $trace, string $event, array $data): void
    {
        if ($trace === null) {
            return;
        }
        $parts = [];
        foreach ($data as $k => $v) {
            $s = is_string($v) ? $v : (is_numeric($v) ? (string) $v : null);
            if ($s === null || trim($s) === '') {
                continue;
            }
            $parts[] = "{$k}=".str_replace(["\r", "\n"], ' ', trim($s));
        }
        $trace('[fuwa_fuwa]['.$event.']'.($parts !== [] ? ' '.implode(' ', $parts) : ''));
    }
}
