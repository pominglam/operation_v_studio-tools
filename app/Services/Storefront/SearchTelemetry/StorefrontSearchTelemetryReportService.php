<?php

declare(strict_types=1);

namespace App\Services\Storefront\SearchTelemetry;

use App\Models\StorefrontSearchTelemetryEvent;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class StorefrontSearchTelemetryReportService
{
    /**
     * @return array{
     *     since: string,
     *     totals: array{submit: int, results: int, click: int},
     *     zero_result_queries: list<array{raw_query: string, sessions: int, last_at: string|null}>,
     *     zero_click_queries: list<array{raw_query: string, sessions: int, last_at: string|null}>,
     * }
     */
    public function buildReport(CarbonInterface $since, int $limit = 30): array
    {
        $limit = max(1, min(100, $limit));

        return [
            'since' => $since->toIso8601String(),
            'totals' => $this->eventTotals($since),
            'zero_result_queries' => $this->zeroResultQueries($since, $limit),
            'zero_click_queries' => $this->zeroClickQueries($since, $limit),
        ];
    }

    /**
     * @return array{submit: int, results: int, click: int}
     */
    private function eventTotals(CarbonInterface $since): array
    {
        $rows = StorefrontSearchTelemetryEvent::query()
            ->select('event_type', DB::raw('COUNT(*) as cnt'))
            ->where('created_at', '>=', $since)
            ->whereIn('event_type', ['submit', 'results', 'click'])
            ->groupBy('event_type')
            ->pluck('cnt', 'event_type');

        return [
            'submit' => (int) ($rows['submit'] ?? 0),
            'results' => (int) ($rows['results'] ?? 0),
            'click' => (int) ($rows['click'] ?? 0),
        ];
    }

    /**
     * @return list<array{raw_query: string, sessions: int, last_at: string|null}>
     */
    private function zeroResultQueries(CarbonInterface $since, int $limit): array
    {
        return $this->mapGroupedQueryRows(
            StorefrontSearchTelemetryEvent::query()
                ->select('raw_query')
                ->selectRaw('COUNT(*) as sessions')
                ->selectRaw('MAX(created_at) as last_at')
                ->where('event_type', 'results')
                ->where('results_count', 0)
                ->where('created_at', '>=', $since)
                ->groupBy('raw_query')
                ->orderByDesc('sessions')
                ->limit($limit)
                ->get()
        );
    }

    /**
     * Sessions with at least one results row (count > 0) and no click in the same window.
     *
     * @return list<array{raw_query: string, sessions: int, last_at: string|null}>
     */
    private function zeroClickQueries(CarbonInterface $since, int $limit): array
    {
        $clickSessions = $this->clickSessionUuidsSubquery($since);

        return $this->mapGroupedQueryRows(
            StorefrontSearchTelemetryEvent::query()
                ->select('raw_query')
                ->selectRaw('COUNT(DISTINCT session_uuid) as sessions')
                ->selectRaw('MAX(created_at) as last_at')
                ->where('event_type', 'results')
                ->where('results_count', '>', 0)
                ->where('created_at', '>=', $since)
                ->whereNotIn('session_uuid', $clickSessions)
                ->groupBy('raw_query')
                ->orderByDesc('sessions')
                ->limit($limit)
                ->get()
        );
    }

    /**
     * @return Builder<StorefrontSearchTelemetryEvent>
     */
    private function clickSessionUuidsSubquery(CarbonInterface $since): Builder
    {
        return StorefrontSearchTelemetryEvent::query()
            ->select('session_uuid')
            ->where('event_type', 'click')
            ->where('created_at', '>=', $since);
    }

    /**
     * @param  \Illuminate\Support\Collection<int, object{raw_query: string, sessions: int|string, last_at: mixed}>  $rows
     * @return list<array{raw_query: string, sessions: int, last_at: string|null}>
     */
    private function mapGroupedQueryRows($rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            $lastAt = $row->last_at;
            $out[] = [
                'raw_query' => (string) $row->raw_query,
                'sessions' => (int) $row->sessions,
                'last_at' => $lastAt !== null ? (string) $lastAt : null,
            ];
        }

        return $out;
    }
}
