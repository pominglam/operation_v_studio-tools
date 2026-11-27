<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\DAL\StorefrontSearchAliases\StorefrontSearchAliasRepository;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StorefrontSearchAliasPreviewRequest;
use App\Services\Storefront\SearchAliases\StorefrontSearchAliasPayloadBuilder;
use App\Services\Storefront\SearchAliases\StorefrontSearchQueryNormalizeService;
use App\Services\Storefront\SearchIntent\StorefrontSearchIntentResolveService;
use Illuminate\Http\JsonResponse;

final class StorefrontSearchAliasPreviewController extends Controller
{
    public function __construct(
        private readonly StorefrontSearchAliasRepository $aliases,
        private readonly StorefrontSearchAliasPayloadBuilder $payloadBuilder,
        private readonly StorefrontSearchQueryNormalizeService $normalize,
        private readonly StorefrontSearchIntentResolveService $intent,
    ) {}

    public function __invoke(StorefrontSearchAliasPreviewRequest $request): JsonResponse
    {
        $payload = $this->payloadBuilder->buildPayload($this->aliases->listEnabled());
        $entries = $this->normalize->aliasEntriesFromPayload($payload);
        $resolved = $this->intent->resolve((string) $request->validated('query'), $entries);

        return response()->json([
            'data' => [
                'original' => $resolved['original_query'],
                'normalized' => $resolved['canonical_query'],
                'matched_alias' => $resolved['matched_alias'],
                'matched_canonical' => $resolved['matched_alias'] !== null ? $resolved['canonical_query'] : null,
                'exact_destination' => $resolved['exact_destination'],
                'phrase_shaped' => $resolved['phrase_shaped'],
                'resolver_strategy' => $resolved['resolver_strategy'],
                'resolver_payload' => $resolved['resolver_payload'],
            ],
        ]);
    }
}
