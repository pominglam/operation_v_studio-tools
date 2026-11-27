<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Plamod\PlamodRestockReorderOverrideService;
use Illuminate\Http\JsonResponse;

final class PlamodRestockReorderOverrideClearAllController extends Controller
{
    public function __invoke(PlamodRestockReorderOverrideService $overrides): JsonResponse
    {
        $result = $overrides->clearAll();

        return response()->json(['ok' => true, 'data' => $result]);
    }
}
