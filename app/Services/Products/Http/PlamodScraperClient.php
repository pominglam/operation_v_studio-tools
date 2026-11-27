<?php

declare(strict_types=1);

namespace App\Services\Products\Http;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

final class PlamodScraperClient implements PlamodScraper
{
    private const int LONG_TIMEOUT_SECONDS = 400;

    /** Watch PDP chunks are sequential Playwright navigations; allow headroom over scraper request budget. */
    private const int WATCH_PDP_TIMEOUT_SECONDS = 600;

    private const int PREORDER_HUB_TIMEOUT_SECONDS = 900;

    private const int INSTOCK_MERGED_TIMEOUT_SECONDS = 10800;

    private const int RESTOCK_CART_TIMEOUT_SECONDS = 7200;

    private const int RESTOCK_VERIFY_TIMEOUT_SECONDS = 180;

    private const int PO_RECONCILE_TIMEOUT_SECONDS = 900;

    public function __construct(
        private readonly string $baseUrl,
    ) {}

    /**
     * @return array{ok: bool, error_message?: string, sku?: string, pdp_url?: string, zip_storage_path?: string, metadata?: array<string, mixed>}
     */
    public function downloadZip(string $sku): array
    {
        return $this->decodeResponse(
            $this->post('/download-zip', ['sku' => $sku], self::LONG_TIMEOUT_SECONDS, 3),
            'Plamod scraper error',
        );
    }

    /**
     * @return array{ok: bool, error_message?: string, csv_storage_path?: string, bytes?: int, duration_ms?: int}
     */
    public function exportPreordersCsv(): array
    {
        $payload = $this->decodeResponse(
            $this->post('/export-preorders-csv', [], self::PREORDER_HUB_TIMEOUT_SECONDS, 2),
            'Plamod scraper error',
        );

        if (($payload['ok'] ?? false) === false && ! isset($payload['error_message'])) {
            $payload['error_message'] = 'Plamod preorders CSV export failed';
        }

        return $payload;
    }

    /**
     * @return array{ok: bool, error_message?: string, series?: array<int, array{name: string, preorder_count?: int|null, other_count?: int|null}>, category_lines?: array<int, array{name: string, preorder_count?: int|null, other_count?: int|null}>, duration_ms?: int}
     */
    public function listManufacturerPreorderFilters(int $manufacturerId = 1): array
    {
        return $this->decodeResponse(
            $this->post('/list-manufacturer-preorders-filters', ['manufacturer_id' => $manufacturerId], self::LONG_TIMEOUT_SECONDS, 3),
            'Plamod scraper list filters failed',
        );
    }

    /**
     * @return array{ok: bool, error_message?: string, csv_storage_path?: string, bytes?: int, row_count?: int, has_vigna_sku?: bool, has_vigna_name?: bool, duration_ms?: int, series?: string|null, category_line?: string|null}
     */
    public function exportManufacturerPreordersCsv(
        int $manufacturerId = 1,
        ?string $series = null,
        ?string $categoryLine = null,
        string $tab = 'Preorder',
    ): array {
        $body = ['manufacturer_id' => $manufacturerId, 'tab' => $tab];
        if ($series !== null && $series !== '') {
            $body['series'] = $series;
        }
        if ($categoryLine !== null && $categoryLine !== '') {
            $body['category_line'] = $categoryLine;
        }
        if ($series === null && $categoryLine === null) {
            $body['category'] = 'Plastic Model Kits';
        } else {
            $body['category'] = null;
        }

        $payload = $this->decodeResponse(
            $this->post('/export-manufacturer-preorders-csv', $body, self::LONG_TIMEOUT_SECONDS, 2),
            'Plamod scraper error',
            notFoundMessage: 'Plamod scraper endpoint not found. Restart the pricing-tool-plamod-scraper container after scraper code changes.',
        );

        if (($payload['ok'] ?? false) === false && ! isset($payload['error_message'])) {
            $payload['error_message'] = 'Plamod manufacturer preorders CSV export failed';
        }

        return $payload;
    }

    /**
     * @param  array<int, array{name: string, tab: string, category_id: string|null, expected: int}>  $onlyFilters
     * @return array{ok: bool, error_message?: string, csv_storage_path?: string, bytes?: int, row_count?: int, expected_row_count?: int, filter_mode?: string|null, filter_chunks?: array<int, array<string, mixed>>, duration_ms?: int}
     */
    public function exportManufacturerInstockMerged(int $manufacturerId = 1, array $onlyFilters = []): array
    {
        $body = ['manufacturer_id' => $manufacturerId];
        if ($onlyFilters !== []) {
            $body['only_filters'] = $onlyFilters;
        }

        $payload = $this->decodeResponse(
            $this->post('/export-manufacturer-instock-merged', $body, self::INSTOCK_MERGED_TIMEOUT_SECONDS, 1),
            'Plamod scraper error',
            notFoundMessage: 'Plamod scraper endpoint not found. Restart the pricing-tool-plamod-scraper container after scraper code changes.',
        );

        if (($payload['ok'] ?? false) === false && ! isset($payload['error_message'])) {
            $payload['error_message'] = 'Plamod in-stock merged export failed';
        }

        return $payload;
    }

    /**
     * @return array{ok: bool, error_message?: string, csv_storage_path?: string, offers_storage_path?: string, bytes?: int, row_count?: int, expected_row_count?: int, filter_mode?: string|null, filter_chunks?: array<int, array<string, mixed>>, duration_ms?: int}
     */
    public function exportManufacturerPreorderMerged(int $manufacturerId = 1): array
    {
        $payload = $this->decodeResponse(
            $this->post('/export-manufacturer-preorder-merged', ['manufacturer_id' => $manufacturerId], self::INSTOCK_MERGED_TIMEOUT_SECONDS, 1),
            'Plamod scraper error',
            notFoundMessage: 'Plamod scraper endpoint not found. Restart the pricing-tool-plamod-scraper container after scraper code changes.',
        );

        if (($payload['ok'] ?? false) === false && ! isset($payload['error_message'])) {
            $payload['error_message'] = 'Plamod preorder merged export failed';
        }

        return $payload;
    }

    /**
     * @param  array<int, string>  $queries
     * @return array{ok: bool, error_message?: string, results?: array<string, array{sku: string, product_name: string, plamod_pdp_url: string, match_score?: int}|null>, duration_ms?: int}
     */
    public function searchRetailerPreorders(array $queries): array
    {
        return $this->decodeResponse(
            $this->post('/search-retailer-preorders', ['queries' => array_values($queries)], self::LONG_TIMEOUT_SECONDS, 2),
            'Plamod scraper search failed',
        );
    }

    /**
     * @return array{ok: bool, error_message?: string}
     */
    public function resetScraperSessions(): array
    {
        return $this->decodeResponse(
            $this->post('/reset-scraper-sessions', [], 15, 2),
            'Plamod scraper session reset failed',
        );
    }

    /**
     * @param  array<int, string>  $skus
     * @return array{ok: bool, error_message?: string, results?: array<string, array{image_url?: string, product_name?: string, price_preorder?: string, price_stock?: string, quantity_preorder?: string, description_html?: string, release_date?: string, eta_date?: string}|null>, enriched?: int, duration_ms?: int}
     */
    public function enrichPreorderPdpFields(array $skus): array
    {
        return $this->decodeResponse(
            $this->post('/enrich-preorder-pdp-fields', ['skus' => array_values($skus)], self::LONG_TIMEOUT_SECONDS, 2),
            'Plamod scraper PDP enrich failed',
        );
    }

    /**
     * @param  array<int, string>  $skus
     * @return array{ok: bool, error_message?: string, results?: array<string, array{image_url?: string, product_name?: string, price_preorder?: string, price_stock?: string, quantity_preorder?: string, description_html?: string, release_date?: string, eta_date?: string}|null>, enriched?: int, duration_ms?: int, bypass_queue?: bool}
     */
    public function enrichPreorderPdpFieldsInteractive(array $skus): array
    {
        return $this->decodeResponse(
            $this->post(
                '/enrich-preorder-pdp-fields',
                [
                    'skus' => array_values($skus),
                    'interactive' => true,
                ],
                120,
                1,
            ),
            'Plamod scraper PDP enrich failed',
        );
    }

    /**
     * @param  array<int, string>  $pdpUrls
     * @return array{ok: bool, error_message?: string, results?: array<string, array<string, mixed>|null>, checked?: int, duration_ms?: int}
     */
    public function checkWatchPdps(array $pdpUrls): array
    {
        return $this->decodeResponse(
            $this->post('/check-watch-pdps', ['pdp_urls' => array_values($pdpUrls)], self::WATCH_PDP_TIMEOUT_SECONDS, 1),
            'Plamod watch PDP check failed',
            notFoundMessage: 'Plamod scraper endpoint not found. Restart the pricing-tool-plamod-scraper container after scraper code changes.',
        );
    }

    /**
     * @return array{
     *   ok: bool,
     *   error_message?: string,
     *   batches?: array<int, array{
     *     offer_id: string|null,
     *     name: string,
     *     arrival_date: string|null,
     *     product_count: int|null,
     *     url: string|null,
     *     is_bandai_hobby: bool
     *   }>,
     *   duration_ms?: int
     * }
     */
    public function listFutureArrivals(): array
    {
        return $this->decodeResponse(
            $this->post('/list-future-arrivals', [], self::LONG_TIMEOUT_SECONDS, 2),
            'Plamod future arrivals list failed',
            notFoundMessage: 'Plamod scraper endpoint not found. Restart the pricing-tool-plamod-scraper container after scraper code changes.',
        );
    }

    /**
     * @param  array<int, string>  $probeOrderIds
     * @return array<string, mixed>
     */
    public function reconcileRetailerPurchaseOrders(array $probeOrderIds): array
    {
        $payload = $this->decodeResponse(
            $this->post(
                '/reconcile-retailer-purchase-orders',
                ['probe_order_ids' => array_values(array_map(static fn (string $id): string => trim($id), $probeOrderIds))],
                self::PO_RECONCILE_TIMEOUT_SECONDS,
                1,
            ),
            'Plamod retailer purchase order reconcile failed',
            notFoundMessage: 'Plamod scraper endpoint not found. Restart the pricing-tool-plamod-scraper container after scraper code changes.',
        );

        if (($payload['ok'] ?? false) === false && ! isset($payload['error_message'])) {
            $payload['error_message'] = 'Plamod retailer purchase order reconcile failed';
        }

        return $payload;
    }

    /**
     * @param  array<int, array{sku: string, qty: int, product_name?: string, source?: string}>  $items
     * @return array{ok: bool, error_message?: string, duration_ms?: int, report?: array<string, mixed>, lines?: array<int, array<string, mixed>>}
     */
    public function restockAddToCart(array $items): array
    {
        $payload = $this->decodeResponse(
            $this->post('/restock-add-to-cart', ['items' => array_values($items)], self::RESTOCK_CART_TIMEOUT_SECONDS, 1),
            'Plamod restock cart automation failed',
            notFoundMessage: 'Plamod scraper endpoint not found. Restart the pricing-tool-plamod-scraper container after scraper code changes.',
        );

        if (($payload['ok'] ?? false) === false && ! isset($payload['error_message'])) {
            $payload['error_message'] = 'Plamod restock cart automation failed';
        }

        return $payload;
    }

    /**
     * @param  array{cart_before?: array<string, int>, lines?: array<int, array<string, mixed>>}  $payload
     * @return array{ok: bool, error_message?: string, duration_ms?: int, report?: array<string, mixed>}
     */
    public function restockVerifyCart(array $payload): array
    {
        $response = $this->decodeResponse(
            $this->post('/restock-verify-cart', $payload, self::RESTOCK_VERIFY_TIMEOUT_SECONDS, 1),
            'Plamod restock cart verification failed',
            notFoundMessage: 'Plamod scraper endpoint not found. Restart the pricing-tool-plamod-scraper container after scraper code changes.',
        );

        if (($response['ok'] ?? false) === false && ! isset($response['error_message'])) {
            $response['error_message'] = 'Plamod restock cart verification failed';
        }

        return $response;
    }

    /**
     * @return array{ok: bool, active?: bool, phase?: string, items_total?: int, items_processed?: int, current_sku?: string, report?: array<string, mixed>, error_message?: string}
     */
    public function restockCartProgress(): array
    {
        return $this->decodeResponse(
            $this->get('/restock-cart-progress', 5, 1),
            'Plamod restock cart progress failed',
        );
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function post(string $path, array $body, int $timeoutSeconds, int $retries): ?Response
    {
        try {
            return Http::timeout($timeoutSeconds)
                ->connectTimeout(10)
                ->retry($retries, 500, function (\Throwable $exception): bool {
                    return $exception instanceof ConnectionException;
                }, throw: false)
                ->post(rtrim($this->baseUrl, '/').$path, $body);
        } catch (\Throwable $exception) {
            return null;
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeResponse(?Response $response, string $fallbackMessage, ?string $notFoundMessage = null): array
    {
        if ($response === null) {
            return [
                'ok' => false,
                'error_message' => $fallbackMessage,
            ];
        }

        /** @var array<string, mixed> $json */
        $json = $response->json() ?? [];

        if (! $response->successful()) {
            $msg = (string) ($json['error_message'] ?? $json['message'] ?? $fallbackMessage);
            if ($response->status() === 404 && $notFoundMessage !== null) {
                $msg = $notFoundMessage;
            }

            return [
                'ok' => false,
                'error_message' => $msg,
            ];
        }

        $payload = $json + ['ok' => (bool) ($json['ok'] ?? true)];
        if (($payload['ok'] ?? false) === false && ! isset($payload['error_message'])) {
            $payload['error_message'] = $fallbackMessage;
        }

        return $payload;
    }

    /**
     * @return array{ok: bool, active: bool, phase?: string, filters_total?: int, filters_processed?: int, current_filter?: string, error_message?: string}
     */
    public function instockExportProgress(): array
    {
        return $this->decodeResponse(
            $this->get('/instock-export-progress', 5, 1),
            'Plamod scraper in-stock export progress failed',
        );
    }

    /**
     * @return array{ok: bool, active: bool, phase?: string, filters_total?: int, filters_processed?: int, current_filter?: string, error_message?: string}
     */
    public function preorderExportProgress(): array
    {
        return $this->decodeResponse(
            $this->get('/preorder-export-progress', 5, 1),
            'Plamod scraper preorder export progress failed',
        );
    }

    private function get(string $path, int $timeoutSeconds, int $retries): ?Response
    {
        try {
            return Http::timeout($timeoutSeconds)
                ->connectTimeout(5)
                ->retry($retries, 200, function (\Throwable $exception): bool {
                    return $exception instanceof ConnectionException;
                }, throw: false)
                ->get(rtrim($this->baseUrl, '/').$path);
        } catch (\Throwable $exception) {
            return null;
        }
    }
}
