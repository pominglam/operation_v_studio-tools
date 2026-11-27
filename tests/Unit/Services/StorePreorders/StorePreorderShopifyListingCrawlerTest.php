<?php

declare(strict_types=1);

use App\Services\StorePreorders\Exceptions\StorePreorderListingCrawlException;
use App\Services\StorePreorders\Listing\StorePreorderListingEtaParser;
use App\Services\StorePreorders\Listing\StorePreorderShopifyListingCrawler;
use Tests\TestCase;

uses(TestCase::class);

it('crawls fuwafuwa shopify product js without long cloudflare retries', function (): void {
    $calls = 0;
    $fetcher = function (string $url) use (&$calls): array {
        $calls++;
        expect($url)->toEndWith('.js');

        return [
            'status' => 200,
            'body' => json_encode([
                'title' => "SNAA Knights of the Round Michael's Wings Geraint",
                'body_html' => '<p>Kit</p>',
                'price' => 3699,
                'featured_image' => '//cdn.shopify.com/s/files/test.jpg',
                'images' => [
                    ['src' => '//cdn.shopify.com/s/files/test.jpg'],
                ],
            ], JSON_THROW_ON_ERROR),
        ];
    };

    $crawler = new StorePreorderShopifyListingCrawler(new StorePreorderListingEtaParser, $fetcher);
    $result = $crawler->crawl(
        'https://fuwafuwaland.ca/products/snaa-knights-of-the-round-michaels-wings-geraint?_pos=1'
    );

    expect($result->title)->toBe("SNAA Knights of the Round Michael's Wings Geraint")
        ->and($result->retailPriceCad)->toBe('36.99')
        ->and($result->imageUrls)->toContain('https://cdn.shopify.com/s/files/test.jpg')
        ->and($calls)->toBe(1);
});

it('fails fast on non-success shopify product js response', function (): void {
    $calls = 0;
    $fetcher = function () use (&$calls): array {
        $calls++;

        return ['status' => 524, 'body' => 'timeout'];
    };

    $crawler = new StorePreorderShopifyListingCrawler(new StorePreorderListingEtaParser, $fetcher);

    expect(fn () => $crawler->crawl(
        'https://fuwafuwaland.ca/products/snaa-knights-of-the-round-michaels-wings-geraint'
    ))->toThrow(StorePreorderListingCrawlException::class);

    expect($calls)->toBe(1);
});

it('retries briefly on 429 then succeeds', function (): void {
    $calls = 0;
    $fetcher = function () use (&$calls): array {
        $calls++;
        if ($calls === 1) {
            return ['status' => 429, 'body' => 'slow down'];
        }

        return [
            'status' => 200,
            'body' => json_encode([
                'title' => 'Retry OK',
                'price' => 1000,
                'images' => [],
            ], JSON_THROW_ON_ERROR),
        ];
    };

    $crawler = new StorePreorderShopifyListingCrawler(new StorePreorderListingEtaParser, $fetcher);
    $result = $crawler->crawl('https://fuwafuwaland.ca/products/retry-ok');

    expect($result->title)->toBe('Retry OK')
        ->and($calls)->toBe(2);
});
