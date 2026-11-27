<?php

declare(strict_types=1);

namespace App\Services\StorePreorders;

use App\DAL\StorePreorders\StorePreorderRepository;
use App\Models\StorePreorder;
use App\Services\StorePreorders\Exceptions\StorePreorderUpdateException;
use App\Support\StorePreorders\StorePreorderClosingDate;
use App\Support\StorePreorders\StorePreorderFutureEta;

final class StorePreorderEtaUpdateService
{
    public function __construct(
        private readonly StorePreorderRepository $offers,
        private readonly StorePreorderShopifyOfferSyncService $shopify,
    ) {}

    public function update(string $uuid, ?string $etaDate): StorePreorder
    {
        $offer = $this->offers->findByUuidOrFail($uuid);
        if (! $offer->isOpen()) {
            throw new StorePreorderUpdateException('ETA can only be changed on an open store preorder.');
        }

        $day = null;
        if ($etaDate !== null && trim($etaDate) !== '') {
            $parsed = StorePreorderClosingDate::parseDay($etaDate);
            if ($parsed === null) {
                throw new StorePreorderUpdateException('ETA is invalid.');
            }
            $day = StorePreorderFutureEta::normalizeCarbon($parsed);
        }

        $updated = $this->offers->update($offer, [
            'eta_date' => $day,
        ]);
        $updated->loadMissing('product');
        $this->shopify->syncIfMirrored($updated);

        return $updated;
    }
}
