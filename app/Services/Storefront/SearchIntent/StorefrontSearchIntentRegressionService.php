<?php

declare(strict_types=1);

namespace App\Services\Storefront\SearchIntent;

use App\DAL\StorefrontSearchAliases\StorefrontSearchAliasRepository;
use App\Services\Storefront\SearchAliases\StorefrontSearchAliasPayloadBuilder;
use App\Support\Storefront\StorefrontSearchAliasKey;
use App\Support\Storefront\StorefrontSearchGradeKitQuery;
use App\Support\Storefront\StorefrontSearchIntentTier1Matrix;
use App\Support\Storefront\StorefrontSearchProductTitleGuard;
use App\Support\Storefront\StorefrontSearchProductTokenQuery;
use App\Support\Storefront\StorefrontSearchResolverMode;
use App\Support\Storefront\StorefrontSearchSublineKitQuery;
use Illuminate\Support\Facades\Http;

final class StorefrontSearchIntentRegressionService
{
    public function __construct(
        private readonly StorefrontSearchIntentResolveService $resolve,
        private readonly StorefrontSearchAliasPayloadBuilder $aliasPayloadBuilder,
        private readonly StorefrontSearchAliasRepository $aliasRepository,
        private readonly StorefrontSearchResolverSettingsService $resolverSettings,
    ) {}

    /**
     * @return array{
     *     passed: int,
     *     failed: int,
     *     resolver_avg_ms: float,
     *     results: list<array<string, mixed>>
     * }
     */
    public function runResolverRegression(
        ?StorefrontSearchResolverMode $mode = null,
        bool $outcomeOnly = false,
    ): array {
        $aliasEntries = $this->aliasPayloadBuilder
            ->buildPayload($this->aliasRepository->listEnabled())['aliases'];

        $mode ??= $this->resolverSettings->activeMode();

        $passed = 0;
        $failed = 0;
        $resolverMs = [];
        /** @var list<array<string, mixed>> $results */
        $results = [];

        foreach (StorefrontSearchIntentTier1Matrix::rows() as $row) {
            $started = hrtime(true);
            $resolved = $this->resolve->resolve($row['query'], $aliasEntries, $mode);
            $resolverMs[] = (hrtime(true) - $started) / 1_000_000;

            $errors = $outcomeOnly
                ? $this->resolverOutcomeErrors(
                    $row,
                    $resolved,
                    $mode === StorefrontSearchResolverMode::TaxonomyV3,
                )
                : $this->resolverErrors($row, $resolved, $mode);
            $ok = $errors === [];
            if ($ok) {
                $passed++;
            } else {
                $failed++;
            }

            $results[] = [
                'query' => $row['query'],
                'layer' => 'resolver',
                'resolver_mode' => $mode->value,
                'pass' => $ok,
                'errors' => $errors,
                'strategy' => $resolved['resolver_strategy'],
                'canonical_query' => $resolved['canonical_query'],
                'exact_destination' => $resolved['exact_destination'],
                'resolver_ms' => round($resolverMs[array_key_last($resolverMs)], 3),
            ];
        }

        return [
            'passed' => $passed,
            'failed' => $failed,
            'resolver_mode' => $mode->value,
            'resolver_avg_ms' => $this->average($resolverMs),
            'results' => $results,
        ];
    }

    /**
     * @return array{
     *     legacy: array{passed: int, failed: int, results: list<array<string, mixed>>},
     *     taxonomy_v3: array{passed: int, failed: int, results: list<array<string, mixed>>},
     *     comparisons: list<array<string, mixed>>
     * }
     */
    public function runResolverCompareRegression(): array
    {
        $legacy = $this->runResolverRegression(StorefrontSearchResolverMode::LegacyV2, false);
        $v3 = $this->runResolverRegression(StorefrontSearchResolverMode::TaxonomyV3, true);

        $comparisons = [];
        $legacyByQuery = [];
        foreach ($legacy['results'] as $row) {
            $legacyByQuery[$row['query']] = $row;
        }
        foreach ($v3['results'] as $v3Row) {
            $query = $v3Row['query'];
            $legacyRow = $legacyByQuery[$query] ?? null;
            $comparisons[] = [
                'query' => $query,
                'legacy_pass' => $legacyRow['pass'] ?? false,
                'v3_pass' => $v3Row['pass'],
                'legacy_strategy' => $legacyRow['strategy'] ?? null,
                'v3_strategy' => $v3Row['strategy'],
                'legacy_destination' => $legacyRow['exact_destination'] ?? null,
                'v3_destination' => $v3Row['exact_destination'],
            ];
        }

        return [
            'legacy' => [
                'passed' => $legacy['passed'],
                'failed' => $legacy['failed'],
                'results' => $legacy['results'],
            ],
            'taxonomy_v3' => [
                'passed' => $v3['passed'],
                'failed' => $v3['failed'],
                'results' => $v3['results'],
            ],
            'comparisons' => $comparisons,
        ];
    }

    /**
     * @return array{
     *     passed: int,
     *     failed: int,
     *     search_avg_ms: float,
     *     search_min_ms: float,
     *     search_max_ms: float,
     *     results: list<array<string, mixed>>
     * }
     */
    public function runLiveSearchRegression(string $baseUrl): array
    {
        $baseUrl = rtrim($baseUrl, '/');
        $passed = 0;
        $failed = 0;
        $searchMs = [];
        /** @var list<array<string, mixed>> $results */
        $results = [];

        foreach (StorefrontSearchIntentTier1Matrix::rows() as $row) {
            $live = $row['live'] ?? null;
            if (! is_array($live) || ($live['type'] ?? '') !== 'search') {
                continue;
            }

            $shopifyQ = (string) ($live['shopify_q'] ?? $row['query']);
            $url = $baseUrl.'/search?q='.rawurlencode($shopifyQ).'&options%5Bprefix%5D=last';

            $started = hrtime(true);
            $html = $this->fetchSearchHtml($url);
            $elapsed = (hrtime(true) - $started) / 1_000_000;
            $searchMs[] = $elapsed;

            if ($html === null) {
                $failed++;
                $results[] = [
                    'query' => $row['query'],
                    'layer' => 'live_search',
                    'pass' => false,
                    'errors' => ['HTTP failed: '.$url],
                    'search_ms' => round($elapsed, 2),
                    'url' => $url,
                ];

                continue;
            }

            $rows = $this->extractProductRowsFromHtml($html);
            $titles = array_map(static fn (array $row): string => $row['title'], $rows);
            $errors = $this->liveSearchErrors($live, $rows);
            $ok = $errors === [];
            if ($ok) {
                $passed++;
            } else {
                $failed++;
            }

            $results[] = [
                'query' => $row['query'],
                'layer' => 'live_search',
                'pass' => $ok,
                'errors' => $errors,
                'search_ms' => round($elapsed, 2),
                'url' => $url,
                'title_count' => count($titles),
                'sample_titles' => array_slice($titles, 0, 5),
            ];
        }

        return [
            'passed' => $passed,
            'failed' => $failed,
            'search_avg_ms' => $this->average($searchMs),
            'search_min_ms' => $searchMs === [] ? 0.0 : min($searchMs),
            'search_max_ms' => $searchMs === [] ? 0.0 : max($searchMs),
            'results' => $results,
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, mixed>  $resolved
     * @return list<string>
     */
    private function resolverOutcomeErrors(array $row, array $resolved, bool $useV3Expectations = false): array
    {
        $errors = [];

        $expectDest = $useV3Expectations && array_key_exists('expect_exact_destination_v3', $row)
            ? $row['expect_exact_destination_v3']
            : ($row['expect_exact_destination'] ?? null);
        $actualDest = $resolved['exact_destination'] ?? null;
        if ($expectDest !== $actualDest) {
            $errors[] = 'destination expected '.($expectDest ?? 'null').', got '.($actualDest ?? 'null');
        }

        $expectCanonical = $useV3Expectations && array_key_exists('expect_canonical_query_v3', $row)
            ? $row['expect_canonical_query_v3']
            : ($row['expect_canonical_query'] ?? null);
        if ($expectCanonical !== null && ($resolved['canonical_query'] ?? '') !== $expectCanonical) {
            $errors[] = 'canonical_query expected '.$expectCanonical.', got '.($resolved['canonical_query'] ?? '');
        }

        return $errors;
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, mixed>  $resolved
     * @return list<string>
     */
    private function resolverErrors(array $row, array $resolved, StorefrontSearchResolverMode $mode): array
    {
        $errors = [];
        $expectedStrategy = $row['expect_strategy'] ?? '';
        if ($mode === StorefrontSearchResolverMode::TaxonomyV3 && isset($row['expect_strategy_v3'])) {
            $expectedStrategy = $row['expect_strategy_v3'];
        }
        if (($resolved['resolver_strategy'] ?? '') !== $expectedStrategy) {
            $errors[] = 'strategy expected '.$expectedStrategy.', got '.($resolved['resolver_strategy'] ?? '');
        }

        $expectDest = $row['expect_exact_destination'] ?? null;
        $actualDest = $resolved['exact_destination'] ?? null;
        if ($expectDest !== $actualDest) {
            $errors[] = 'destination expected '.($expectDest ?? 'null').', got '.($actualDest ?? 'null');
        }

        $expectCanonical = $row['expect_canonical_query'] ?? null;
        if ($expectCanonical !== null && ($resolved['canonical_query'] ?? '') !== $expectCanonical) {
            $errors[] = 'canonical_query expected '.$expectCanonical.', got '.($resolved['canonical_query'] ?? '');
        }

        return $errors;
    }

    /**
     * @param  array<string, mixed>  $live
     * @param  list<array{title: string, mk_grade: string|null, mk_sublines: string|null}>  $rows
     * @return list<string>
     */
    private function liveSearchErrors(array $live, array $rows): array
    {
        $errors = [];
        if ($rows === []) {
            return ['No product titles parsed from search HTML'];
        }

        $matchMode = (string) ($live['title_match'] ?? 'any_results');
        $displayQuery = (string) ($live['display_query'] ?? '');
        $displayPhraseKey = StorefrontSearchAliasKey::fromAlias($displayQuery);
        $phraseKey = match ($matchMode) {
            'grade_kit' => isset($live['filter_phrase_key'])
                ? StorefrontSearchAliasKey::fromAlias((string) $live['filter_phrase_key'])
                : StorefrontSearchGradeKitQuery::filterPhraseKey($displayPhraseKey),
            'subline_kit' => isset($live['filter_phrase_key'])
                ? StorefrontSearchAliasKey::fromAlias((string) $live['filter_phrase_key'])
                : StorefrontSearchSublineKitQuery::filterPhraseKey($displayPhraseKey),
            'product_token' => isset($live['filter_phrase_key'])
                ? StorefrontSearchAliasKey::fromAlias((string) $live['filter_phrase_key'])
                : StorefrontSearchProductTokenQuery::filterPhraseKey($displayPhraseKey),
            default => $displayPhraseKey,
        };

        /** @var list<string> $matching */
        $matching = $this->filterLiveRows($rows, $matchMode, $phraseKey);

        $min = (int) ($live['min_matching_titles'] ?? 1);
        if (count($matching) < $min && $matchMode === 'grade_kit') {
            $fallbackGuard = StorefrontSearchGradeKitQuery::productGuardPhraseFromGradeKitFilterKey($phraseKey);
            if ($fallbackGuard !== null) {
                $matching = $this->filterLiveRows($rows, 'product_guard', $fallbackGuard);
            }
        }

        if (count($matching) < $min) {
            $errors[] = 'Matching titles '.count($matching).' < min '.$min;
        }

        if (($live['require_all_titles_match'] ?? false) === true && $matchMode !== 'any_results') {
            foreach ($matching as $title) {
                $row = null;
                foreach ($rows as $candidate) {
                    if ($candidate['title'] === $title) {
                        $row = $candidate;
                        break;
                    }
                }
                $keep = match ($matchMode) {
                    'grade_kit' => StorefrontSearchGradeKitQuery::titleMatches(
                        $title,
                        $phraseKey,
                        $row['mk_grade'] ?? null,
                    ),
                    'product_guard' => StorefrontSearchProductTitleGuard::titleMatches($title, $phraseKey),
                    'product_token' => StorefrontSearchGradeKitQuery::titleContainsTokenPublic(
                        StorefrontSearchGradeKitQuery::normalizePhraseKey($title),
                        $phraseKey,
                    ),
                    default => true,
                };
                if (! $keep) {
                    $errors[] = 'Filtered title failed re-check: '.$title;
                    break;
                }
            }
        }

        return $errors;
    }

    /**
     * @param  list<array{title: string, mk_grade: string|null, mk_sublines: string|null}>  $rows
     * @return list<string>
     */
    private function filterLiveRows(array $rows, string $matchMode, string $phraseKey): array
    {
        /** @var list<string> $matching */
        $matching = [];
        foreach ($rows as $row) {
            $title = $row['title'];
            $keep = match ($matchMode) {
                'grade_kit' => StorefrontSearchGradeKitQuery::titleMatches($title, $phraseKey, $row['mk_grade']),
                'subline_kit' => StorefrontSearchSublineKitQuery::titleMatches($title, $phraseKey, $row['mk_sublines']),
                'product_guard' => StorefrontSearchProductTitleGuard::titleMatches($title, $phraseKey),
                'product_token' => StorefrontSearchGradeKitQuery::titleContainsTokenPublic(
                    StorefrontSearchGradeKitQuery::normalizePhraseKey($title),
                    $phraseKey,
                ),
                default => true,
            };
            if ($keep) {
                $matching[] = $title;
            }
        }

        return $matching;
    }

    private function fetchSearchHtml(string $url): ?string
    {
        try {
            $response = Http::timeout(45)
                ->withHeaders(['User-Agent' => 'OVS-Search-Regression/1.0'])
                ->get($url);

            return $response->successful() ? $response->body() : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @return list<string>
     */
    /**
     * @return list<array{title: string, mk_grade: string|null, mk_sublines: string|null}>
     */
    private function extractProductRowsFromHtml(string $html): array
    {
        $rows = [];
        if (preg_match_all(
            '/<li[^>]*class="[^"]*grid__item[^"]*"([^>]*)>.*?class="[^"]*card__heading[^"]*"[^>]*>.*?<a[^>]*>([^<]+)<\/a>/is',
            $html,
            $matches,
            PREG_SET_ORDER,
        )) {
            foreach ($matches as $match) {
                $liAttrs = (string) ($match[1] ?? '');
                $title = html_entity_decode(trim(strip_tags((string) ($match[2] ?? ''))), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                if ($title === '') {
                    continue;
                }
                $mkGrade = null;
                if (preg_match('/data-ovs-mk-grade="([^"]*)"/i', $liAttrs, $gradeMatch) === 1) {
                    $slug = trim(html_entity_decode($gradeMatch[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                    $mkGrade = $slug !== '' ? $slug : null;
                }
                $mkSublines = null;
                if (preg_match('/data-ovs-mk-sublines="([^"]*)"/i', $liAttrs, $sublineMatch) === 1) {
                    $csv = trim(html_entity_decode($sublineMatch[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                    $mkSublines = $csv !== '' ? $csv : null;
                }
                $rows[] = ['title' => $title, 'mk_grade' => $mkGrade, 'mk_sublines' => $mkSublines];
            }
        }

        return $rows;
    }

    /**
     * @return list<string>
     */
    private function extractProductTitlesFromHtml(string $html): array
    {
        $titles = [];
        foreach ($this->extractProductRowsFromHtml($html) as $row) {
            $titles[] = $row['title'];
        }

        return array_values(array_unique($titles));
    }

    /**
     * @param  list<float>  $samples
     */
    private function average(array $samples): float
    {
        if ($samples === []) {
            return 0.0;
        }

        return round(array_sum($samples) / count($samples), 3);
    }
}
