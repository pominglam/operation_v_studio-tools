<?php

declare(strict_types=1);

namespace App\Services\PurchaseOrders;

use App\Models\StorePreorder;
use App\Services\StorePreorders\Exceptions\StorePreorderCloseException;
use App\Services\StorePreorders\StorePreorderCloseService;
use App\Support\StorePreorders\StorePreorderStatus;
use Illuminate\Support\Facades\Log;

/**
 * Open store-preorder offers on products linked to a PO (Apply received close-on-confirm).
 */
final class PurchaseOrderOpenStorePreorderOffersService
{
    public function __construct(
        private readonly PurchaseOrderProductScopeService $productScope,
        private readonly StorePreorderCloseService $close,
    ) {}

    /**
     * @return list<array{id: string, sku: string, name: string}>
     */
    public function listOpenForPurchaseOrder(string $purchaseOrderUuid): array
    {
        $productIds = $this->productScope->productIdsForPo($purchaseOrderUuid);
        if ($productIds === []) {
            return [];
        }

        $offers = StorePreorder::query()
            ->with(['product:id,sku,description'])
            ->whereIn('product_id', $productIds)
            ->where('status', StorePreorderStatus::OPEN)
            ->orderBy('plamod_sku')
            ->get();

        $rows = [];
        foreach ($offers as $offer) {
            if (! $offer instanceof StorePreorder) {
                continue;
            }
            $sku = trim((string) ($offer->product?->sku ?: $offer->plamod_sku));
            $name = trim((string) ($offer->product?->description ?? ''));
            $rows[] = [
                'id' => (string) $offer->uuid,
                'sku' => $sku !== '' ? $sku : (string) $offer->plamod_sku,
                'name' => $name !== '' ? $name : $sku,
            ];
        }

        return $rows;
    }

    /**
     * Close open offers without zeroing available qty (stock may have just been applied).
     *
     * @return array{closed: int, failed: int, failures: list<string>, skus: list<string>}
     */
    public function closeOpenPreservingQty(string $purchaseOrderUuid): array
    {
        $rows = $this->listOpenForPurchaseOrder($purchaseOrderUuid);
        $closed = 0;
        $failed = 0;
        $failures = [];
        $skus = [];

        foreach ($rows as $row) {
            try {
                $this->close->close($row['id'], false);
                $closed++;
                if ($row['sku'] !== '') {
                    $skus[] = $row['sku'];
                }
            } catch (StorePreorderCloseException $e) {
                $failed++;
                $failures[] = $row['sku'].': '.$e->getMessage();
            }
        }

        if ($closed > 0 || $failed > 0) {
            Log::channel('shopify')->info('store_preorder.close_on_po_apply_received', [
                'purchase_order_uuid' => $purchaseOrderUuid,
                'closed' => $closed,
                'failed' => $failed,
                'failures' => $failures,
            ]);
        }

        return [
            'closed' => $closed,
            'failed' => $failed,
            'failures' => $failures,
            'skus' => array_values(array_unique($skus)),
        ];
    }
}
