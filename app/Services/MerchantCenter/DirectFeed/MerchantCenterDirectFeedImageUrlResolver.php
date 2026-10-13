<?php

declare(strict_types=1);

namespace App\Services\MerchantCenter\DirectFeed;

use Illuminate\Support\Facades\Http;

/**
 * Emits Shopify CDN resize query params for feed images that exceed Google Merchant limits
 * (64 MP, 16 MB) without altering Shopify product media or storefront URLs.
 */
final class MerchantCenterDirectFeedImageUrlResolver
{
    public function forGoogleMerchant(string $url, ?int $width, ?int $height): string
    {
        $url = trim($url);
        if ($url === '' || ! $this->isTransformableShopifyCdnUrl($url)) {
            return $url;
        }

        $imageWidth = max(0, $width ?? 0);
        $imageHeight = max(0, $height ?? 0);
        $maxEdge = max($imageWidth, $imageHeight);
        $pixels = $imageWidth * $imageHeight;

        $maxEdgeLimit = (int) config('merchant_center.direct_feed.image_max_edge_px', 4096);
        $maxMegapixels = (int) config('merchant_center.direct_feed.image_max_megapixels', 60_000_000);
        $resizeWidth = (int) config('merchant_center.direct_feed.image_resize_width', 3000);
        $headByteThreshold = (int) config('merchant_center.direct_feed.image_head_byte_threshold', 14_000_000);
        $pngPixelHeadThreshold = (int) config('merchant_center.direct_feed.image_png_pixel_head_threshold', 8_000_000);

        if ($maxEdge > $maxEdgeLimit || $pixels > $maxMegapixels) {
            return $this->withResizeWidth($url, $resizeWidth);
        }

        if ($this->shouldHeadCheckLargePng($url, $pixels, $pngPixelHeadThreshold)) {
            $bytes = $this->fetchContentLength($url);
            if ($bytes !== null && $bytes > $headByteThreshold) {
                return $this->withResizeWidth($url, $resizeWidth);
            }
        }

        return $url;
    }

    private function isTransformableShopifyCdnUrl(string $url): bool
    {
        $host = parse_url($url, PHP_URL_HOST);

        return is_string($host) && strtolower($host) === 'cdn.shopify.com';
    }

    private function shouldHeadCheckLargePng(string $url, int $pixels, int $pixelThreshold): bool
    {
        if ($pixels < $pixelThreshold) {
            return false;
        }

        $path = parse_url($url, PHP_URL_PATH);

        return is_string($path) && str_contains(strtolower($path), '.png');
    }

    private function withResizeWidth(string $url, int $maxWidth): string
    {
        if (preg_match('/([?&]width=)\d+/', $url) === 1) {
            $replaced = preg_replace('/([?&]width=)\d+/', '${1}'.$maxWidth, $url);

            return is_string($replaced) ? $replaced : $url;
        }

        $separator = str_contains($url, '?') ? '&' : '?';

        return $url.$separator.'width='.$maxWidth;
    }

    private function fetchContentLength(string $url): ?int
    {
        try {
            $response = Http::timeout(15)->head($url);
            if (! $response->successful()) {
                return null;
            }

            $contentLength = $response->header('Content-Length');
            if ($contentLength === null || $contentLength === '') {
                return null;
            }

            return is_numeric($contentLength) ? (int) $contentLength : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
