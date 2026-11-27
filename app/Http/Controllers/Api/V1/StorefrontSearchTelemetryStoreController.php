<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StorefrontSearchTelemetryStoreRequest;
use App\Services\Storefront\SearchTelemetry\StorefrontSearchTelemetryIngestService;
use App\Support\Storefront\StorefrontSearchTelemetryGate;
use Illuminate\Http\JsonResponse;

final class StorefrontSearchTelemetryStoreController extends Controller
{
    public function __construct(
        private readonly StorefrontSearchTelemetryIngestService $ingest,
    ) {}

    public function __invoke(StorefrontSearchTelemetryStoreRequest $request): JsonResponse
    {
        if (! StorefrontSearchTelemetryGate::isAuthorized($request)) {
            return response()->json(['ok' => false, 'error' => 'unauthorized'], 401);
        }

        /** @var list<array<string, mixed>> $events */
        $events = $request->validated('events');
        $result = $this->ingest->ingest($events);

        return response()->json(['ok' => true, 'data' => $result]);
    }
}
