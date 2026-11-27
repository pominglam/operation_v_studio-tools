<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\DAL\StorefrontSearchAliases\StorefrontSearchAliasRepository;
use App\Http\Controllers\Controller;
use App\Services\Storefront\SearchAliases\StorefrontSearchAliasCrudService;
use Illuminate\Http\Response;

final class StorefrontSearchAliasDeleteController extends Controller
{
    public function __construct(
        private readonly StorefrontSearchAliasRepository $aliases,
        private readonly StorefrontSearchAliasCrudService $crud,
    ) {}

    public function __invoke(int $id): Response
    {
        $row = $this->aliases->findById($id);
        if ($row === null) {
            return response(['message' => 'Search alias not found.'], 404);
        }

        $this->crud->delete($row);

        return response()->noContent();
    }
}
