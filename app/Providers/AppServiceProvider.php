<?php

namespace App\Providers;

use App\Contracts\Inventory\InventorySkuShopifySyncContract;
use App\Contracts\ShipmentTracking\TrackingBrowser;
use App\Contracts\Storefront\StorefrontSearchAliasCollectionValidatorInterface;
use App\DAL\Customers\EloquentShopifyOrderIdentityRepository;
use App\DAL\Customers\ShopifyOrderIdentityRepository;
use App\DAL\EventRsvp\EloquentEventRsvpOpeningRepository;
use App\DAL\EventRsvp\EloquentEventRsvpReservationRepository;
use App\DAL\EventRsvp\EloquentEventRsvpWaitlistRepository;
use App\DAL\EventRsvp\EventRsvpOpeningRepository;
use App\DAL\EventRsvp\EventRsvpReservationRepository;
use App\DAL\EventRsvp\EventRsvpWaitlistRepository;
use App\DAL\Inventory\EloquentInventoryRepository;
use App\DAL\Inventory\InventoryRepository;
use App\DAL\InventoryChecks\EloquentInventoryCheckRepository;
use App\DAL\InventoryChecks\InventoryCheckRepository;
use App\DAL\InventoryPlacements\EloquentInventoryPlacementRepository;
use App\DAL\InventoryPlacements\InventoryPlacementRepository;
use App\DAL\InventorySites\EloquentInventorySiteRepository;
use App\DAL\InventorySites\InventorySiteRepository;
use App\DAL\Jobs\EloquentJobBatchItemRepository;
use App\DAL\Jobs\JobBatchItemRepository;
use App\DAL\Maintenance\DatabaseBackupRepository;
use App\DAL\Maintenance\EloquentDatabaseBackupRepository;
use App\DAL\Maintenance\EloquentMaintenanceNoteRepository;
use App\DAL\Maintenance\MaintenanceNoteRepository;
use App\DAL\PlamodStockWatches\EloquentPlamodStockWatchRepository;
use App\DAL\PlamodStockWatches\PlamodStockWatchRepository;
use App\DAL\PriceResearch\EloquentPriceResearchQuoteReportRepository;
use App\DAL\PriceResearch\EloquentPriceResearchRunLogRepository;
use App\DAL\PriceResearch\EloquentPriceResearchRunRepository;
use App\DAL\PriceResearch\EloquentProductLookupRepository;
use App\DAL\PriceResearch\EloquentProductPriceQuoteRepository;
use App\DAL\PriceResearch\PriceResearchQuoteReportRepository;
use App\DAL\PriceResearch\PriceResearchRunLogRepository;
use App\DAL\PriceResearch\PriceResearchRunRepository;
use App\DAL\PriceResearch\ProductLookupRepository;
use App\DAL\PriceResearch\ProductPriceQuoteRepository;
use App\DAL\Products\EloquentProductExternalAssetRepository;
use App\DAL\Products\EloquentProductExternalContentRepository;
use App\DAL\Products\EloquentProductRepository;
use App\DAL\Products\EloquentProductSavedViewRepository;
use App\DAL\Products\EloquentProductSellingPriceRepository;
use App\DAL\Products\EloquentProductTaxonomyRepository;
use App\DAL\Products\ProductExternalAssetRepository;
use App\DAL\Products\ProductExternalContentRepository;
use App\DAL\Products\ProductRepository;
use App\DAL\Products\ProductSavedViewRepository;
use App\DAL\Products\ProductSellingPriceRepository;
use App\DAL\Products\ProductTaxonomyRepository;
use App\DAL\PurchaseOrders\EloquentPurchaseOrderRepository;
use App\DAL\PurchaseOrders\PurchaseOrderRepository;
use App\DAL\RuntimeSettings\EloquentRuntimeSettingRepository;
use App\DAL\RuntimeSettings\RuntimeSettingRepository;
use App\DAL\ShipmentTracking\EloquentShipmentTrackingResolutionRepository;
use App\DAL\ShipmentTracking\ShipmentTrackingResolutionRepository;
use App\DAL\SpecialOrders\EloquentSpecialOrderRepository;
use App\DAL\SpecialOrders\SpecialOrderRepository;
use App\DAL\StoreEvents\EloquentStoreEventOrderRepository;
use App\DAL\StoreEvents\EloquentStoreEventRepository;
use App\DAL\StoreEvents\StoreEventOrderRepository;
use App\DAL\StoreEvents\StoreEventRepository;
use App\DAL\StorefrontSearchAliases\EloquentStorefrontSearchAliasRepository;
use App\DAL\StorefrontSearchAliases\StorefrontSearchAliasRepository;
use App\DAL\StoreMarketing\EloquentStoreMarketingNoteRepository;
use App\DAL\StoreMarketing\StoreMarketingNoteRepository;
use App\DAL\StorePreorders\EloquentStorePreorderRepository;
use App\DAL\StorePreorders\StorePreorderRepository;
use App\DAL\TcgEvents\EloquentTcgEventRepository;
use App\DAL\TcgEvents\TcgEventRepository;
use App\Services\Maintenance\CloudflareQuickTunnelVerifier as MaintenanceQuickTunnelVerifier;
use App\Services\Maintenance\DatabaseBackupManager;
use App\Services\Maintenance\DatabaseBackupManagerService;
use App\Services\Maintenance\DatabaseRestore;
use App\Services\Maintenance\DatabaseRestoreService;
use App\Services\Plamod\PlamodScraperHealthService;
use App\Services\PriceResearch\Http\AliExpressScraperClient;
use App\Services\PriceResearch\Http\ExternalHtmlClient;
use App\Services\PriceResearch\PriceResearchService;
use App\Services\PriceResearch\Providers\AliExpressProvider;
use App\Services\PriceResearch\Providers\ArgamaHobbyProvider;
use App\Services\PriceResearch\Providers\CanadaComputersProvider;
use App\Services\PriceResearch\Providers\CanadianGundamProvider;
use App\Services\PriceResearch\Providers\CompetitorPriceProvider;
use App\Services\PriceResearch\Providers\CoolDragonHobbyProvider;
use App\Services\PriceResearch\Providers\GundamHangarProvider;
use App\Services\PriceResearch\Providers\HobbyBeeProvider;
use App\Services\PriceResearch\Providers\HobbySenseProvider;
use App\Services\PriceResearch\Providers\HobbyWholesaleProvider;
use App\Services\PriceResearch\Providers\MeeplemartProvider;
use App\Services\PriceResearch\Providers\PandaHobbyProvider;
use App\Services\Products\Hlj\HljContentSync;
use App\Services\Products\Hlj\HljContentSyncService;
use App\Services\Products\Http\PlamodScraper;
use App\Services\Products\Http\PlamodScraperClient;
use App\Services\ShipmentTracking\HttpTrackingBrowserClient;
use App\Services\Shopify\CloudflaredTunnel;
use App\Services\Shopify\CloudflaredTunnelService;
use App\Services\Shopify\CloudflareQuickTunnelVerifier;
use App\Services\SpecialOrders\SpecialOrderCompetitorPriceLookupService;
use App\Services\Storefront\SearchAliases\StorefrontSearchAliasShopifyCollectionValidator;
use App\Services\StorePreorders\Listing\StorePreorderListingCrawlerRegistry;
use App\Services\StorePreorders\Listing\StorePreorderPlamodListingCrawler;
use App\Services\StorePreorders\Listing\StorePreorderShopifyListingCrawler;
use App\Services\TcgEvents\Providers\BandaiTcgPlusApi;
use App\Services\TcgEvents\Providers\HttpBandaiTcgPlusApi;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(MaintenanceNoteRepository::class, EloquentMaintenanceNoteRepository::class);
        $this->app->bind(DatabaseBackupRepository::class, EloquentDatabaseBackupRepository::class);
        $this->app->bind(DatabaseBackupManager::class, DatabaseBackupManagerService::class);
        $this->app->bind(DatabaseRestore::class, DatabaseRestoreService::class);

        $this->app->bind(ProductRepository::class, EloquentProductRepository::class);
        $this->app->bind(ProductSellingPriceRepository::class, EloquentProductSellingPriceRepository::class);
        $this->app->bind(ProductExternalContentRepository::class, EloquentProductExternalContentRepository::class);
        $this->app->bind(ProductExternalAssetRepository::class, EloquentProductExternalAssetRepository::class);
        $this->app->bind(ProductTaxonomyRepository::class, EloquentProductTaxonomyRepository::class);
        $this->app->bind(ProductSavedViewRepository::class, EloquentProductSavedViewRepository::class);
        $this->app->bind(JobBatchItemRepository::class, EloquentJobBatchItemRepository::class);
        $this->app->bind(RuntimeSettingRepository::class, EloquentRuntimeSettingRepository::class);
        $this->app->bind(InventoryCheckRepository::class, EloquentInventoryCheckRepository::class);
        $this->app->bind(
            InventorySkuShopifySyncContract::class,
            \App\Services\InventoryPlacements\InventoryPlacementSyncShopifyService::class,
        );
        $this->app->bind(InventoryPlacementRepository::class, EloquentInventoryPlacementRepository::class);
        $this->app->bind(InventorySiteRepository::class, EloquentInventorySiteRepository::class);
        $this->app->bind(PurchaseOrderRepository::class, EloquentPurchaseOrderRepository::class);
        $this->app->bind(InventoryRepository::class, EloquentInventoryRepository::class);
        $this->app->bind(TcgEventRepository::class, EloquentTcgEventRepository::class);
        $this->app->bind(SpecialOrderRepository::class, EloquentSpecialOrderRepository::class);
        $this->app->bind(StorePreorderRepository::class, EloquentStorePreorderRepository::class);
        $this->app->bind(PlamodStockWatchRepository::class, EloquentPlamodStockWatchRepository::class);
        $this->app->bind(EventRsvpOpeningRepository::class, EloquentEventRsvpOpeningRepository::class);
        $this->app->bind(EventRsvpReservationRepository::class, EloquentEventRsvpReservationRepository::class);
        $this->app->bind(EventRsvpWaitlistRepository::class, EloquentEventRsvpWaitlistRepository::class);
        $this->app->bind(StorefrontSearchAliasRepository::class, EloquentStorefrontSearchAliasRepository::class);
        $this->app->bind(
            StorefrontSearchAliasCollectionValidatorInterface::class,
            StorefrontSearchAliasShopifyCollectionValidator::class,
        );
        $this->app->singleton(StorePreorderListingCrawlerRegistry::class, function ($app): StorePreorderListingCrawlerRegistry {
            return new StorePreorderListingCrawlerRegistry([
                $app->make(StorePreorderShopifyListingCrawler::class),
                $app->make(StorePreorderPlamodListingCrawler::class),
            ]);
        });
        $this->app->bind(StoreEventRepository::class, EloquentStoreEventRepository::class);
        $this->app->bind(StoreEventOrderRepository::class, EloquentStoreEventOrderRepository::class);
        $this->app->bind(StoreMarketingNoteRepository::class, EloquentStoreMarketingNoteRepository::class);
        $this->app->bind(ShopifyOrderIdentityRepository::class, EloquentShopifyOrderIdentityRepository::class);
        $this->app->bind(
            ShipmentTrackingResolutionRepository::class,
            EloquentShipmentTrackingResolutionRepository::class,
        );

        $this->app->bind(ProductLookupRepository::class, EloquentProductLookupRepository::class);
        $this->app->bind(ProductPriceQuoteRepository::class, EloquentProductPriceQuoteRepository::class);
        $this->app->bind(PriceResearchRunRepository::class, EloquentPriceResearchRunRepository::class);
        $this->app->bind(PriceResearchRunLogRepository::class, EloquentPriceResearchRunLogRepository::class);
        $this->app->bind(PriceResearchQuoteReportRepository::class, EloquentPriceResearchQuoteReportRepository::class);
        $this->app->singleton(ExternalHtmlClient::class);
        $this->app->singleton(AliExpressScraperClient::class, function (): AliExpressScraperClient {
            $url = (string) env('ALIEXPRESS_SCRAPER_URL', 'http://aliexpress_scraper:3000');

            return new AliExpressScraperClient($url);
        });

        $this->app->singleton(PlamodScraperClient::class, function (): PlamodScraperClient {
            $url = (string) env('PLAMOD_SCRAPER_URL', 'http://plamod_scraper:3001');

            return new PlamodScraperClient($url);
        });
        $this->app->bind(PlamodScraper::class, PlamodScraperClient::class);
        $this->app->singleton(PlamodScraperHealthService::class, function (): PlamodScraperHealthService {
            $url = (string) env('PLAMOD_SCRAPER_URL', 'http://plamod_scraper:3001');

            return new PlamodScraperHealthService($url);
        });
        $this->app->bind(HljContentSync::class, HljContentSyncService::class);
        $this->app->singleton(CloudflareQuickTunnelVerifier::class);
        $this->app->singleton(MaintenanceQuickTunnelVerifier::class);
        $this->app->bind(CloudflaredTunnel::class, function ($app): CloudflaredTunnelService {
            return new CloudflaredTunnelService($app->make(CloudflareQuickTunnelVerifier::class));
        });
        $this->app->bind(BandaiTcgPlusApi::class, HttpBandaiTcgPlusApi::class);
        $this->app->singleton(TrackingBrowser::class, function (): TrackingBrowser {
            return new HttpTrackingBrowserClient(
                (string) config('services.tracking_browser.url', 'http://tracking_scraper:3002'),
            );
        });

        $this->app->tag([
            AliExpressProvider::class,
            GundamHangarProvider::class,
            PandaHobbyProvider::class,
            CanadaComputersProvider::class,
            CanadianGundamProvider::class,
            HobbyBeeProvider::class,
            HobbyWholesaleProvider::class,
            MeeplemartProvider::class,
            HobbySenseProvider::class,
            ArgamaHobbyProvider::class,
            CoolDragonHobbyProvider::class,
        ], CompetitorPriceProvider::class);

        $this->app->bind(PriceResearchService::class, function ($app): PriceResearchService {
            return new PriceResearchService(
                $app->make(ProductLookupRepository::class),
                $app->make(ProductPriceQuoteRepository::class),
                $app->make(PriceResearchRunRepository::class),
                $app->make(PriceResearchRunLogRepository::class),
                $app->tagged(CompetitorPriceProvider::class),
            );
        });

        $this->app->bind(SpecialOrderCompetitorPriceLookupService::class, function ($app): SpecialOrderCompetitorPriceLookupService {
            return new SpecialOrderCompetitorPriceLookupService(
                $app->tagged(CompetitorPriceProvider::class),
            );
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $listener = $this->app->make(\App\Listeners\RecordScheduledTaskLastRunListener::class);
        \Illuminate\Support\Facades\Event::listen(
            \Illuminate\Console\Events\ScheduledTaskFinished::class,
            [$listener, 'handleFinished'],
        );
        \Illuminate\Support\Facades\Event::listen(
            \Illuminate\Console\Events\ScheduledTaskFailed::class,
            [$listener, 'handleFailed'],
        );
    }
}
