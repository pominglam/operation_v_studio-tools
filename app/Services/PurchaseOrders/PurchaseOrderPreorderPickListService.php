<?php

declare(strict_types=1);

namespace App\Services\PurchaseOrders;

use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Shopify\ShopifyCustomer;
use App\Models\Shopify\ShopifyOrder;
use App\Models\Shopify\ShopifyOrderLineItem;
use App\Models\StorePreorder;
use App\Services\StorePreorders\StorePreorderUnfulfilledDemandResolver;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/** Builds the printable store-preorder put-aside list for a purchase order. */
final class PurchaseOrderPreorderPickListService
{
    public function __construct(
        private readonly StorePreorderUnfulfilledDemandResolver $demand,
    ) {}

    /**
     * @return array{
     *     po_uuid: string,
     *     po_label: string,
     *     print_date: string,
     *     amounts_before_tax: true,
     *     products: list<array{
     *         sku: string,
     *         name: string,
     *         row_count: int,
     *         rows: list<array{
     *             order_name: string,
     *             first_name: string,
     *             last_name: string,
     *             email: string,
     *             phone: string,
     *             qty: int,
     *             price: string,
     *             deposit: string,
     *             balance: string,
     *             preorder_date: string,
     *             fulfillment: string
     *         }>
     *     }>
     * }
     */
    public function build(PurchaseOrder $po): array
    {
        $po->loadMissing('items.product');
        $this->demand->attachToPurchaseOrderItems($po->items);

        $demandItems = $po->items
            ->filter(static fn (PurchaseOrderItem $item): bool => (int) ($item->getAttribute('store_preorder_unfulfilled_qty') ?? 0) > 0)
            ->values();

        if ($demandItems->isEmpty()) {
            return $this->emptyPayload($po);
        }

        [$skus, $productIds] = $this->keysFromItems($demandItems);
        $lines = $this->demand->unfulfilledLinesForKeys($skus, $productIds);
        $offersByProductId = $this->offersByProductId($productIds);
        $customersByGid = $this->customersByGid($lines);

        $products = [];
        foreach ($demandItems as $item) {
            $table = $this->productTable($item, $lines, $offersByProductId, $customersByGid);
            if ($table !== null) {
                $products[] = $table;
            }
        }

        return [
            'po_uuid' => (string) $po->uuid,
            'po_label' => $this->poLabel($po),
            'print_date' => Carbon::now('America/Toronto')->toDateString(),
            'amounts_before_tax' => true,
            'products' => $products,
        ];
    }

    /**
     * @return array{
     *     po_uuid: string,
     *     po_label: string,
     *     print_date: string,
     *     amounts_before_tax: true,
     *     products: list<never>
     * }
     */
    private function emptyPayload(PurchaseOrder $po): array
    {
        return [
            'po_uuid' => (string) $po->uuid,
            'po_label' => $this->poLabel($po),
            'print_date' => Carbon::now('America/Toronto')->toDateString(),
            'amounts_before_tax' => true,
            'products' => [],
        ];
    }

    private function poLabel(PurchaseOrder $po): string
    {
        $supplierOrderId = trim((string) ($po->supplier_order_id ?? ''));
        if ($supplierOrderId !== '') {
            return $supplierOrderId;
        }

        return (string) $po->uuid;
    }

    /**
     * @param  Collection<int, PurchaseOrderItem>  $items
     * @return array{0: list<string>, 1: list<int>}
     */
    private function keysFromItems(Collection $items): array
    {
        $skus = [];
        $productIds = [];
        foreach ($items as $item) {
            foreach ([trim((string) $item->sku), trim((string) ($item->product?->sku ?? ''))] as $sku) {
                if ($sku !== '') {
                    $skus[] = $sku;
                }
            }
            $productId = (int) ($item->product_id ?? 0);
            if ($productId > 0) {
                $productIds[] = $productId;
            }
        }

        return [array_values(array_unique($skus)), array_values(array_unique($productIds))];
    }

    /**
     * @param  list<int>  $productIds
     * @return array<int, StorePreorder>
     */
    private function offersByProductId(array $productIds): array
    {
        if ($productIds === []) {
            return [];
        }

        /** @var Collection<int, StorePreorder> $offers */
        $offers = StorePreorder::query()
            ->whereIn('product_id', $productIds)
            ->orderByDesc('id')
            ->get();

        $byProductId = [];
        foreach ($offers as $offer) {
            $productId = (int) $offer->product_id;
            if ($productId > 0 && ! isset($byProductId[$productId])) {
                $byProductId[$productId] = $offer;
            }
        }

        return $byProductId;
    }

    /**
     * @param  Collection<int, ShopifyOrderLineItem>  $lines
     * @return array<string, ShopifyCustomer>
     */
    private function customersByGid(Collection $lines): array
    {
        $gids = [];
        foreach ($lines as $line) {
            $order = $line->order;
            if (! $order instanceof ShopifyOrder) {
                continue;
            }
            $gid = trim((string) ($order->customer_gid ?? ''));
            if ($gid === '') {
                $payload = is_array($order->payload_json) ? $order->payload_json : [];
                $customer = is_array($payload['customer'] ?? null) ? $payload['customer'] : [];
                $gid = trim((string) ($customer['id'] ?? ''));
            }
            if ($gid !== '') {
                $gids[] = $gid;
            }
        }

        $gids = array_values(array_unique($gids));
        if ($gids === []) {
            return [];
        }

        return ShopifyCustomer::query()
            ->whereIn('gid', $gids)
            ->get()
            ->keyBy(static fn (ShopifyCustomer $customer): string => (string) $customer->gid)
            ->all();
    }

    /**
     * @param  Collection<int, ShopifyOrderLineItem>  $lines
     * @param  array<int, StorePreorder>  $offersByProductId
     * @param  array<string, ShopifyCustomer>  $customersByGid
     * @return array{
     *     sku: string,
     *     name: string,
     *     row_count: int,
     *     rows: list<array{
     *         order_name: string,
     *         first_name: string,
     *         last_name: string,
     *         email: string,
     *         phone: string,
     *         qty: int,
     *         price: string,
     *         deposit: string,
     *         balance: string,
     *         preorder_date: string,
     *         fulfillment: string
     *     }>
     * }|null
     */
    private function productTable(
        PurchaseOrderItem $item,
        Collection $lines,
        array $offersByProductId,
        array $customersByGid,
    ): ?array {
        $sku = trim((string) ($item->product?->sku ?? $item->sku));
        $productId = (int) ($item->product_id ?? 0);
        $matched = $lines->filter(function (ShopifyOrderLineItem $line) use ($sku, $productId): bool {
            if ($productId > 0 && (int) $line->product_id === $productId) {
                return true;
            }

            return $sku !== '' && trim((string) $line->sku) === $sku;
        })->values();

        if ($matched->isEmpty()) {
            return null;
        }

        $offer = $productId > 0 ? ($offersByProductId[$productId] ?? null) : null;
        $rows = [];
        foreach ($matched as $line) {
            $rows[] = $this->mapRow($line, $offer, $customersByGid);
        }

        $name = trim((string) ($item->product?->description ?? ''));
        if ($name === '') {
            $name = $sku !== '' ? $sku : 'Product';
        }

        return [
            'sku' => $sku,
            'name' => $name,
            'row_count' => count($rows),
            'rows' => $rows,
        ];
    }

    /**
     * @param  array<string, ShopifyCustomer>  $customersByGid
     * @return array{
     *     order_name: string,
     *     first_name: string,
     *     last_name: string,
     *     email: string,
     *     phone: string,
     *     qty: int,
     *     price: string,
     *     deposit: string,
     *     balance: string,
     *     preorder_date: string,
     *     fulfillment: string
     * }
     */
    private function mapRow(
        ShopifyOrderLineItem $line,
        ?StorePreorder $offer,
        array $customersByGid,
    ): array {
        $order = $line->order;
        $payload = $order instanceof ShopifyOrder && is_array($order->payload_json)
            ? $order->payload_json
            : [];
        $customerPayload = is_array($payload['customer'] ?? null) ? $payload['customer'] : [];
        $customerGid = trim((string) ($order?->customer_gid ?? $customerPayload['id'] ?? ''));
        $customer = $customerGid !== '' ? ($customersByGid[$customerGid] ?? null) : null;
        [$firstName, $lastName] = $this->splitDisplayName(
            trim((string) ($customer?->display_name ?? '')),
        );

        $email = trim((string) (
            $order?->customer_email
            ?? $customer?->email
            ?? ($customerPayload['defaultEmailAddress']['emailAddress'] ?? null)
            ?? ($payload['email'] ?? '')
        ));
        $phone = trim((string) (
            $order?->customer_phone
            ?? $customer?->phone
            ?? ($customerPayload['defaultPhoneNumber']['phoneNumber'] ?? null)
            ?? ($payload['phone'] ?? '')
        ));

        $qty = max(0, (int) $line->quantity);
        $deposit = round((float) ($line->discounted_total_shop_amount ?? 0), 2);
        $sellUnit = $offer !== null && $offer->selling_price_cad !== null
            ? (float) $offer->selling_price_cad
            : null;
        $price = $sellUnit !== null ? round($sellUnit * $qty, 2) : $deposit;
        $balance = round(max(0, $price - $deposit), 2);
        $preorderDate = $line->sold_on !== null
            ? Carbon::parse($line->sold_on)->toDateString()
            : '';

        return [
            'order_name' => trim((string) ($order?->name ?? '')),
            'first_name' => $firstName,
            'last_name' => $lastName,
            'email' => $email,
            'phone' => $phone,
            'qty' => $qty,
            'price' => number_format($price, 2, '.', ''),
            'deposit' => number_format($deposit, 2, '.', ''),
            'balance' => number_format($balance, 2, '.', ''),
            'preorder_date' => $preorderDate,
            'fulfillment' => $this->fulfillmentLabel($payload),
        ];
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function splitDisplayName(string $displayName): array
    {
        if ($displayName === '') {
            return ['', ''];
        }

        $parts = preg_split('/\s+/', $displayName, 2);
        if ($parts === false || $parts === []) {
            return ['', ''];
        }

        return [$parts[0], $parts[1] ?? ''];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function fulfillmentLabel(array $payload): string
    {
        $shipping = $payload['shippingAddress'] ?? $payload['shipping_address'] ?? null;
        if (! is_array($shipping)) {
            return 'Pickup';
        }

        $parts = [];
        foreach (['address1', 'address2', 'city', 'provinceCode', 'province', 'zip', 'countryCode', 'country'] as $key) {
            $value = trim((string) ($shipping[$key] ?? ''));
            if ($value !== '') {
                $parts[] = $value;
            }
        }

        if ($parts === []) {
            return 'Ship';
        }

        return 'Ship: '.implode(', ', $parts);
    }
}
