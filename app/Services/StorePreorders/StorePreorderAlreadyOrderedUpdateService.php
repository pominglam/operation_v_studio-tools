<?php

declare(strict_types=1);

namespace App\Services\StorePreorders;

use App\DAL\StorePreorders\StorePreorderRepository;
use App\Models\StorePreorder;

final class StorePreorderAlreadyOrderedUpdateService
{
    public function __construct(
        private readonly StorePreorderRepository $offers,
    ) {}

    public function update(string $uuid, int $alreadyOrderedQty): StorePreorder
    {
        $offer = $this->offers->findByUuidOrFail($uuid);

        return $this->offers->update($offer, [
            'already_ordered_qty' => max(0, $alreadyOrderedQty),
        ]);
    }
}
