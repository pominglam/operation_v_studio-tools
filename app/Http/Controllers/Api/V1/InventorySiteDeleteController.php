<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\InventorySites\InventorySiteDeleteService;
use Illuminate\Http\Response;

final class InventorySiteDeleteController extends Controller
{
    public function __construct(
        private readonly InventorySiteDeleteService $delete,
    ) {}

    public function __invoke(string $id): Response
    {
        $this->delete->delete($id);

        return response()->noContent();
    }
}
