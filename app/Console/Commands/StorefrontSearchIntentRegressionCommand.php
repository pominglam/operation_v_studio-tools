<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Storefront\SearchIntent\StorefrontSearchIntentRegressionService;
use App\Support\Storefront\StorefrontSearchResolverMode;
use Illuminate\Console\Command;

final class StorefrontSearchIntentRegressionCommand extends Command
{
    protected $signature = 'storefront:search-intent-regression
                            {--live : HTTP GET live /search rows and report timings}
                            {--compare : Run legacy v2 vs taxonomy v3 resolver compare}
                            {--resolver= : Force resolver mode: legacy_v2, taxonomy_v3, shopify_native}
                            {--json : JSON output only}';

    protected $description = 'Tier 1 storefront search intent regression (resolver + optional live search latency)';

    public function handle(StorefrontSearchIntentRegressionService $regression): int
    {
        if ($this->option('compare')) {
            return $this->handleCompare($regression);
        }

        $mode = $this->resolverModeOption();
        $outcomeOnly = $mode === StorefrontSearchResolverMode::TaxonomyV3;
        $resolver = $regression->runResolverRegression($mode, $outcomeOnly);
        $payload = [
            'tier' => 1,
            'resolver' => [
                'passed' => $resolver['passed'],
                'failed' => $resolver['failed'],
                'total' => $resolver['passed'] + $resolver['failed'],
                'avg_ms' => $resolver['resolver_avg_ms'],
            ],
            'resolver_results' => $resolver['results'],
        ];

        if ($this->option('live')) {
            $baseUrl = (string) config('storefront_search.regression_base_url', env('STOREFRONT_BASE_URL', 'https://operationvstudio.com'));
            $live = $regression->runLiveSearchRegression($baseUrl);
            $payload['live_search'] = [
                'base_url' => $baseUrl,
                'passed' => $live['passed'],
                'failed' => $live['failed'],
                'total' => $live['passed'] + $live['failed'],
                'avg_ms' => $live['search_avg_ms'],
                'min_ms' => $live['search_min_ms'],
                'max_ms' => $live['search_max_ms'],
            ];
            $payload['live_search_results'] = $live['results'];
        }

        if ($this->option('json')) {
            $this->line(json_encode($payload, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

            return $this->exitCode($resolver, $payload['live_search'] ?? null);
        }

        $this->info('Storefront search intent regression (Tier 1)');
        $this->table(
            ['Layer', 'Passed', 'Failed', 'Avg ms'],
            [[
                'ERP resolver',
                (string) $resolver['passed'],
                (string) $resolver['failed'],
                (string) $resolver['resolver_avg_ms'],
            ]],
        );

        if (isset($payload['live_search'])) {
            $liveSummary = $payload['live_search'];
            $this->table(
                ['Layer', 'Passed', 'Failed', 'Avg ms', 'Min ms', 'Max ms'],
                [[
                    'Live /search',
                    (string) $liveSummary['passed'],
                    (string) $liveSummary['failed'],
                    (string) $liveSummary['avg_ms'],
                    (string) $liveSummary['min_ms'],
                    (string) $liveSummary['max_ms'],
                ]],
            );
        }

        foreach ($resolver['results'] as $row) {
            if ($row['pass'] === false) {
                $this->error('Resolver FAIL: '.$row['query'].' — '.implode('; ', $row['errors']));
            }
        }

        if (isset($payload['live_search_results'])) {
            foreach ($payload['live_search_results'] as $row) {
                if ($row['pass'] === false) {
                    $this->error('Live FAIL: '.$row['query'].' — '.implode('; ', $row['errors']));
                }
            }
        }

        if (! $this->option('live')) {
            $this->comment('Run with --live for average live search HTTP time (Shopify /search HTML).');
        }

        return $this->exitCode($resolver, $payload['live_search'] ?? null);
    }

    private function handleCompare(StorefrontSearchIntentRegressionService $regression): int
    {
        $compare = $regression->runResolverCompareRegression();

        if ($this->option('json')) {
            $this->line(json_encode($compare, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

            return ($compare['legacy']['failed'] > 0 || $compare['taxonomy_v3']['failed'] > 0) ? self::FAILURE : self::SUCCESS;
        }

        $this->info('Storefront search resolver compare (legacy v2 vs taxonomy v3)');
        $this->table(
            ['Resolver', 'Passed', 'Failed'],
            [
                ['legacy_v2', (string) $compare['legacy']['passed'], (string) $compare['legacy']['failed']],
                ['taxonomy_v3', (string) $compare['taxonomy_v3']['passed'], (string) $compare['taxonomy_v3']['failed']],
            ],
        );

        foreach ($compare['comparisons'] as $row) {
            if ($row['legacy_pass'] !== $row['v3_pass']) {
                $this->warn(sprintf(
                    'Diff %s — legacy %s, v3 %s',
                    $row['query'],
                    $row['legacy_pass'] ? 'pass' : 'fail',
                    $row['v3_pass'] ? 'pass' : 'fail',
                ));
            }
        }

        return ($compare['legacy']['failed'] > 0 || $compare['taxonomy_v3']['failed'] > 0) ? self::FAILURE : self::SUCCESS;
    }

    private function resolverModeOption(): ?StorefrontSearchResolverMode
    {
        $raw = $this->option('resolver');
        if (! is_string($raw) || trim($raw) === '') {
            return null;
        }

        return StorefrontSearchResolverMode::tryFromString(trim($raw));
    }

    /**
     * @param  array{passed: int, failed: int}  $resolver
     * @param  array{passed: int, failed: int}|null  $live
     */
    private function exitCode(array $resolver, ?array $live): int
    {
        if ($resolver['failed'] > 0) {
            return self::FAILURE;
        }
        if ($live !== null && $live['failed'] > 0) {
            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
