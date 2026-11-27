<?php

declare(strict_types=1);

namespace App\Support\PurchaseOrders;

use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Services\PurchaseOrders\PurchaseOrderShipmentMethodService;

final class PurchaseOrderItemShipmentMethodResolver
{
    public function __construct(
        private readonly PurchaseOrderShipmentMethodService $shipmentMethods,
    ) {}

    public function resolve(PurchaseOrderItem $item, ?PurchaseOrder $purchaseOrder = null): ?string
    {
        $line = $this->shipmentMethods->normalize($item->shipment_method);
        if ($line !== null) {
            return $line;
        }

        $po = $purchaseOrder ?? $item->purchaseOrder;
        if ($po === null) {
            return null;
        }

        return $this->shipmentMethods->normalize($po->shipment_method);
    }

    public function exportLabel(?string $method): string
    {
        return match ($this->shipmentMethods->normalize($method)) {
            'air' => 'Air',
            'sea' => 'Sea',
            default => '',
        };
    }
}
