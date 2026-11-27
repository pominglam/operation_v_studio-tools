<?php

declare(strict_types=1);

use App\DAL\RuntimeSettings\RuntimeSettingRepository;
use App\Mail\PlamodStockWatchInstockMail;
use App\Models\PlamodStockWatch;
use App\Models\Product;
use App\Services\Plamod\PlamodStockWatchCheckService;
use App\Services\Plamod\PlamodWatchInstockNotifySettingsService;
use App\Services\Products\Http\PlamodScraper;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

it('checks only enabled watches and does not touch disabled rows', function (): void {
    Carbon::setTestNow('2026-11-04 12:00:00');

    $enabledUrl = 'https://plamod.com/retailer/products/5060425';
    $disabledUrl = 'https://plamod.com/retailer/products/5057593';
    $disabledCheckedAt = Carbon::parse('2026-10-14 15:05:33');

    PlamodStockWatch::query()->create([
        'uuid' => (string) Str::uuid(),
        'plamod_sku' => '5060425',
        'pdp_url' => $enabledUrl,
        'enabled' => true,
    ]);
    PlamodStockWatch::query()->create([
        'uuid' => (string) Str::uuid(),
        'plamod_sku' => '5057593',
        'pdp_url' => $disabledUrl,
        'enabled' => false,
        'last_checked_at' => $disabledCheckedAt,
        'last_stock_state' => 'in_stock',
    ]);

    $scraper = Mockery::mock(PlamodScraper::class);
    $scraper->shouldReceive('checkWatchPdps')
        ->once()
        ->with([$enabledUrl])
        ->andReturn([
            'ok' => true,
            'results' => [
                $enabledUrl => [
                    'ok' => true,
                    'stock_state' => 'out_of_stock',
                    'product_name' => 'Enabled kit',
                ],
            ],
        ]);

    $this->app->instance(PlamodScraper::class, $scraper);

    $result = app(PlamodStockWatchCheckService::class)->runScheduledCheck();

    expect($result->checked)->toBe(1);

    $disabled = PlamodStockWatch::query()->where('plamod_sku', '5057593')->firstOrFail();
    expect($disabled->last_checked_at?->toDateTimeString())->toBe($disabledCheckedAt->toDateTimeString());

    $enabled = PlamodStockWatch::query()->where('plamod_sku', '5060425')->firstOrFail();
    expect($enabled->last_checked_at?->toDateTimeString())->toBe('2026-11-04 12:00:00');
});

it('sends one in-stock alert per transition and not again while still in stock', function (): void {
    Carbon::setTestNow('2026-11-04 14:00:00');
    Mail::fake();

    $settings = app(RuntimeSettingRepository::class);
    $settings->putString(PlamodWatchInstockNotifySettingsService::ENABLED_KEY, 'true');
    $settings->putString(
        PlamodWatchInstockNotifySettingsService::EMAILS_KEY,
        json_encode(['ops@example.test', 'alex@example.test'], JSON_THROW_ON_ERROR),
    );

    $url = 'https://plamod.com/retailer/products/5066733';
    PlamodStockWatch::query()->create([
        'uuid' => (string) Str::uuid(),
        'plamod_sku' => '5066733',
        'pdp_url' => $url,
        'enabled' => true,
        'last_stock_state' => 'out_of_stock',
    ]);

    $payload = [
        'ok' => true,
        'results' => [
            $url => [
                'ok' => true,
                'stock_state' => 'in_stock',
                'product_name' => 'RE 1/100 Gundam GP04 Gerbera',
                'price_stock' => '$37.03',
            ],
        ],
    ];

    $scraper = Mockery::mock(PlamodScraper::class);
    $scraper->shouldReceive('checkWatchPdps')
        ->once()
        ->with([$url])
        ->andReturn($payload);

    $this->app->instance(PlamodScraper::class, $scraper);

    $service = app(PlamodStockWatchCheckService::class);

    $first = $service->runScheduledCheck();
    expect($first->notified)->toBe(1);

    Mail::assertSent(PlamodStockWatchInstockMail::class, 1);

    $watchAfterNotify = PlamodStockWatch::query()->where('plamod_sku', '5066733')->firstOrFail();
    expect($watchAfterNotify->enabled)->toBeFalse();
    expect($watchAfterNotify->notified_at?->toDateTimeString())->toBe('2026-11-04 14:00:00');
    expect($watchAfterNotify->last_stock_state)->toBe('in_stock');

    // Disabled after notify — scheduled check must not scrape or re-mail this row.
    $second = $service->runScheduledCheck();
    expect($second->checked)->toBe(0);
    expect($second->notified)->toBe(0);

    Mail::assertSent(PlamodStockWatchInstockMail::class, 1);
});

it('persists erp catalog title over a mismatched scraper product_name', function (): void {
    Carbon::setTestNow('2026-11-04 15:00:00');

    Product::query()->create([
        'sku' => '5067155',
        'description' => 'RG 1/144 #40 RX-78-2 GUNDAM Ver.2.0',
        'vendor' => 'Plamod',
    ]);

    $url = 'https://plamod.com/retailer/products/5067155';
    PlamodStockWatch::query()->create([
        'uuid' => (string) Str::uuid(),
        'plamod_sku' => '5067155',
        'pdp_url' => $url,
        'enabled' => true,
        'product_name' => 'RE 1/100 Gundam GP04 Gerbera',
    ]);

    $scraper = Mockery::mock(PlamodScraper::class);
    $scraper->shouldReceive('checkWatchPdps')
        ->once()
        ->andReturn([
            'ok' => true,
            'results' => [
                $url => [
                    'ok' => true,
                    'stock_state' => 'out_of_stock',
                    'product_name' => 'RE 1/100 Gundam GP04 Gerbera',
                ],
            ],
        ]);

    $this->app->instance(PlamodScraper::class, $scraper);

    app(PlamodStockWatchCheckService::class)->runScheduledCheck();

    $watch = PlamodStockWatch::query()->where('plamod_sku', '5067155')->firstOrFail();
    expect($watch->product_name)->toBe('RG 1/144 #40 RX-78-2 GUNDAM Ver.2.0');
});
