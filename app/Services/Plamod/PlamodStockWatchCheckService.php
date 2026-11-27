<?php

declare(strict_types=1);

namespace App\Services\Plamod;

use App\DAL\PlamodStockWatches\PlamodStockWatchRepository;
use App\DTOs\Plamod\PlamodStockWatchCheckResult;
use App\Models\PlamodStockWatch;
use App\Services\Products\Http\PlamodScraper;
use App\Support\Plamod\PlamodWatchStockState;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class PlamodStockWatchCheckService
{
    /** Keep each scraper call well under HTTP/scraper timeouts (~45–55s per PDP when healthy). */
    private const int SCRAPER_URL_CHUNK_SIZE = 4;

    /** Pause between chunks so Plamod is not hit in one continuous burst. */
    private const int CHUNK_PAUSE_SECONDS = 5;

    public function __construct(
        private readonly PlamodStockWatchRepository $watches,
        private readonly PlamodScraper $scraper,
        private readonly PlamodStockWatchNotifyService $notify,
        private readonly PlamodStockWatchCatalogNameService $catalogNames,
    ) {}

    public function runScheduledCheck(): PlamodStockWatchCheckResult
    {
        $enabled = $this->watches->listEnabled();
        if ($enabled->isEmpty()) {
            return new PlamodStockWatchCheckResult(0, 0, 0, []);
        }

        /** @var list<string> $urls */
        $urls = $enabled->pluck('pdp_url')->values()->all();
        $scraped = $this->scrapeWatchUrlsInChunks($urls);
        if ($scraped['fatal'] !== null) {
            return new PlamodStockWatchCheckResult(
                0,
                0,
                $enabled->count(),
                [['sku' => '', 'message' => $scraped['fatal']]],
            );
        }

        return $this->applyScrapedResults($enabled, $scraped['results']);
    }

    /**
     * @param  list<string>  $urls
     * @return array{results: array<string, array<string, mixed>>, fatal: string|null}
     */
    private function scrapeWatchUrlsInChunks(array $urls): array
    {
        /** @var array<string, array<string, mixed>> $results */
        $results = [];
        $chunks = array_chunk(array_values($urls), self::SCRAPER_URL_CHUNK_SIZE);
        foreach ($chunks as $index => $chunk) {
            $payload = $this->scraper->checkWatchPdps($chunk);
            if (($payload['ok'] ?? false) !== true) {
                return [
                    'results' => $results,
                    'fatal' => (string) ($payload['error_message'] ?? 'Plamod watch PDP check failed'),
                ];
            }

            $batch = is_array($payload['results'] ?? null) ? $payload['results'] : [];
            foreach ($batch as $url => $row) {
                if (is_string($url) && is_array($row)) {
                    $results[$url] = $row;
                }
            }

            if ($index < count($chunks) - 1) {
                sleep(self::CHUNK_PAUSE_SECONDS);
            }
        }

        return ['results' => $results, 'fatal' => null];
    }

    /**
     * @param  Collection<int, PlamodStockWatch>  $enabled
     * @param  array<string, array<string, mixed>>  $results
     */
    private function applyScrapedResults(Collection $enabled, array $results): PlamodStockWatchCheckResult
    {
        $checked = 0;
        $notified = 0;
        $skipped = 0;
        /** @var array<int, array{sku: string, message: string}> $errors */
        $errors = [];

        foreach ($enabled as $watch) {
            if (! $watch->enabled) {
                continue;
            }

            $row = $results[$watch->pdp_url] ?? null;
            if (! is_array($row)) {
                $skipped++;
                $errors[] = ['sku' => $watch->plamod_sku, 'message' => 'Missing scraper result for PDP'];

                continue;
            }

            if (($row['ok'] ?? false) !== true) {
                $skipped++;
                $errors[] = [
                    'sku' => $watch->plamod_sku,
                    'message' => (string) ($row['error_message'] ?? 'PDP scrape failed'),
                ];
                $this->touchChecked($watch, $watch->last_stock_state);

                continue;
            }

            $checked++;
            if ($this->applySuccessfulCheck($watch, $row)) {
                $notified++;
            }
        }

        return new PlamodStockWatchCheckResult($checked, $notified, $skipped, $errors);
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function applySuccessfulCheck(PlamodStockWatch $watch, array $row): bool
    {
        $state = PlamodWatchStockState::normalize((string) ($row['stock_state'] ?? ''));
        $scrapedName = trim((string) ($row['product_name'] ?? ''));
        $priceStock = trim((string) ($row['price_stock'] ?? ''));
        // ERP catalog title wins — scraper PDP DOM can leak the previous kit's name in a batch.
        $erpNames = $this->catalogNames->descriptionsByPlamodSkus([$watch->plamod_sku]);
        $erpName = trim((string) ($erpNames[$watch->plamod_sku] ?? ''));
        $productName = $erpName !== '' ? $erpName : $scrapedName;

        $updates = [
            'last_stock_state' => $state,
            'last_checked_at' => Carbon::now(),
        ];
        if ($productName !== '') {
            $updates['product_name'] = $productName;
        }

        /** @var array{watch: PlamodStockWatch, price_stock: ?string}|null $notifyContext */
        $notifyContext = DB::transaction(function () use ($watch, $updates, $state, $priceStock): ?array {
            /** @var PlamodStockWatch $locked */
            $locked = PlamodStockWatch::query()->whereKey($watch->id)->lockForUpdate()->firstOrFail();
            $previous = $locked->last_stock_state;
            $locked = $this->watches->update($locked, $updates);

            if (! PlamodWatchStockState::shouldNotifyTransition($previous, $state)) {
                return null;
            }

            return [
                'watch' => $locked,
                'price_stock' => $priceStock !== '' ? $priceStock : null,
            ];
        });

        if ($notifyContext === null) {
            return false;
        }

        if (! $this->notify->notifyInStock($notifyContext['watch'], $notifyContext['price_stock'])) {
            return false;
        }

        // One-shot alert: turn Watch off after a successful email so operators are not
        // re-notified until they explicitly re-enable the row.
        $this->watches->update($notifyContext['watch'], [
            'notified_at' => Carbon::now(),
            'enabled' => false,
        ]);

        return true;
    }

    private function touchChecked(PlamodStockWatch $watch, ?string $state): void
    {
        $this->watches->update($watch, [
            'last_checked_at' => Carbon::now(),
            'last_stock_state' => $state,
        ]);
    }
}
