<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\MarkSpecialOrderMerchandiserOrderedRequest;
use App\Http\Resources\Api\V1\SpecialOrderResource;
use App\Services\SpecialOrders\SpecialOrderMilestoneService;

final class SpecialOrderMerchandiserOrderedController extends Controller
{
    public function __construct(
        private readonly SpecialOrderMilestoneService $milestones,
    ) {}

    public function __invoke(
        string $id,
        MarkSpecialOrderMerchandiserOrderedRequest $request,
    ): SpecialOrderResource {
        $orderedDate = $request->validated('ordered_date');

        return SpecialOrderResource::make(
            $this->milestones->markMerchandiserOrdered(
                $id,
                is_string($orderedDate) ? $orderedDate : null,
            ),
        );
    }
}
