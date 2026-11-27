<?php

declare(strict_types=1);

namespace App\Services\Storefront;

final class ModelKitStorefrontIndexPurchaseState
{
    /**
     * @param  array{closed: bool, offer: bool}  $preorder
     * @return array{available: bool, preorderClosed: bool, openPreorder: bool}
     */
    public static function from(array $preorder, int $sellable): array
    {
        $offer = $preorder['offer'];
        $closed = $offer && $preorder['closed'];
        $open = $offer && ! $closed;

        return [
            'available' => $sellable > 0,
            // Graduated kits omit the offer (eligibility); never emit Preorder closed from a bare closed flag.
            'preorderClosed' => $closed,
            'openPreorder' => $open,
        ];
    }
}
