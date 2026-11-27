<?php

declare(strict_types=1);

use App\Services\Products\Http\PlamodScraper;
use App\Services\StorePreorders\Listing\StorePreorderListingEtaParser;
use App\Services\StorePreorders\Listing\StorePreorderPlamodListingCrawler;
use Illuminate\Support\Carbon;
use Tests\TestCase;

uses(TestCase::class);

it('prefills store closing from plamod preorder offer po due date', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-10-08 13:05:00', 'America/Toronto'));

    $scraper = Mockery::mock(PlamodScraper::class);
    $scraper->shouldReceive('enrichPreorderPdpFieldsInteractive')
        ->once()
        ->with(['KOTO-CX037'])
        ->andReturn([
            'ok' => true,
            'results' => [
                'KOTO-CX037' => [
                    'product_name' => 'SANA AKABISHI 【DRESS CODE】',
                    'price_preorder' => '85.09',
                    'eta_date' => 'JUN 1',
                    'preorder_offers' => [
                        [
                            'offer_id' => '6410',
                            'po_due_date' => 'Oct 28',
                            'eta_date' => 'JUN 1',
                            'price_preorder' => '85.09',
                        ],
                    ],
                ],
            ],
        ]);

    $crawler = new StorePreorderPlamodListingCrawler($scraper, new StorePreorderListingEtaParser);
    $result = $crawler->crawl('https://plamod.com/retailer/products/KOTO-CX037');

    expect($result->windowEndsOn)->toBe('2026-10-27');
});

it('collects all plamod gallery and description images for store preorder preview', function (): void {
    $scraper = Mockery::mock(PlamodScraper::class);
    $scraper->shouldReceive('enrichPreorderPdpFieldsInteractive')
        ->once()
        ->with(['BF24035'])
        ->andReturn([
            'ok' => true,
            'results' => [
                'BF24035' => [
                    'product_name' => 'TANKHEAD TYPE 33 HEIKEGANI',
                    'price_preorder' => '50.85',
                    'image_url' => 'https://images.plamod.com/a.jpg',
                    'image_urls' => [
                        'https://images.plamod.com/a.jpg',
                        'https://images.plamod.com/b.jpg',
                    ],
                    'description_html' => '<p>Kit photos</p><img src="https://images.plamod.com/c.jpg" />',
                ],
            ],
        ]);

    $crawler = new StorePreorderPlamodListingCrawler($scraper, new StorePreorderListingEtaParser);
    $result = $crawler->crawl('https://plamod.com/retailer/products/BF24035');

    expect($result->imageUrls)->toBe([
        'https://images.plamod.com/a.jpg',
        'https://images.plamod.com/b.jpg',
        'https://images.plamod.com/c.jpg',
    ]);
});

it('upgrades plamod -S thumbnails to full-size urls for staging', function (): void {
    $scraper = Mockery::mock(PlamodScraper::class);
    $scraper->shouldReceive('enrichPreorderPdpFieldsInteractive')
        ->once()
        ->with(['BF24035'])
        ->andReturn([
            'ok' => true,
            'results' => [
                'BF24035' => [
                    'product_name' => 'TANKHEAD',
                    'price_preorder' => '50.85',
                    'image_urls' => [
                        'https://images.plamod.com/x/hero.png',
                        'https://images.plamod.com/x/hero-S.png',
                    ],
                ],
            ],
        ]);

    $crawler = new StorePreorderPlamodListingCrawler($scraper, new StorePreorderListingEtaParser);
    $result = $crawler->crawl('https://plamod.com/retailer/products/BF24035');

    expect($result->imageUrls)->toBe(['https://images.plamod.com/x/hero.png']);
});

afterEach(function (): void {
    Carbon::setTestNow();
    Mockery::close();
});
