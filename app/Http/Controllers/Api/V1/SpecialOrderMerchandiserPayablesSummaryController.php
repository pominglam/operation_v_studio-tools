<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\SpecialOrders\SpecialOrderMerchandiserPayablesSummaryService;
use Illuminate\Http\JsonResponse;

final class SpecialOrderMerchandiserPayablesSummaryController extends Controller
{
    public function __construct(
        private readonly SpecialOrderMerchandiserPayablesSummaryService $summary,
    ) {}

    public function __invoke(): JsonResponse
    {
        return response()->json([
            'data' => $this->summary->summarizeCommittedOrdered(),
        ]);
    }
}
