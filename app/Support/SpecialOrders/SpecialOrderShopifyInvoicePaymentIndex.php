<?php

declare(strict_types=1);

namespace App\Support\SpecialOrders;

use App\Models\Shopify\ShopifyOrder;
use Illuminate\Support\Collection;

/** Paid Shopify draft invoices (deposit / balance), grouped by customer GID. */
final class SpecialOrderShopifyInvoicePaymentIndex
{
    /** @param array<string, list<ShopifyOrder>> $byCustomerGid */
    private function __construct(private array $byCustomerGid) {}

    /**
     * @param  Collection<int, string|null>  $customerGids
     */
    public static function build(Collection $customerGids): self
    {
        $gids = $customerGids
            ->filter(static fn (?string $gid): bool => is_string($gid) && trim($gid) !== '')
            ->unique()
            ->values()
            ->all();

        if ($gids === []) {
            return new self([]);
        }

        $orders = ShopifyOrder::query()
            ->whereIn('customer_gid', $gids)
            ->whereNull('cancelled_at')
            ->whereIn('display_financial_status', ['PAID', 'PARTIALLY_REFUNDED'])
            ->where(function ($query): void {
                $query->where('source_name', 'shopify_draft_order')
                    ->orWhereRaw(
                        "LOWER(CAST(JSON_EXTRACT(COALESCE(payload_json, JSON_OBJECT()), '$.tags') AS CHAR)) LIKE ?",
                        ['%special-deposit%'],
                    )->orWhereRaw(
                        "LOWER(CAST(JSON_EXTRACT(COALESCE(payload_json, JSON_OBJECT()), '$.tags') AS CHAR)) LIKE ?",
                        ['%special-balance%'],
                    );
            })
            ->get()
            ->filter(static fn (ShopifyOrder $order): bool => self::isDepositInvoiceOrder($order)
                || self::isBalanceInvoiceOrder($order))
            ->values();

        /** @var array<string, list<ShopifyOrder>> $grouped */
        $grouped = [];
        foreach ($orders as $order) {
            assert($order instanceof ShopifyOrder);
            $customerGid = is_string($order->customer_gid) ? trim($order->customer_gid) : '';
            if ($customerGid === '') {
                continue;
            }

            $grouped[$customerGid][] = $order;
        }

        return new self($grouped);
    }

    /** @return list<ShopifyOrder> */
    public function forCustomer(?string $customerGid): array
    {
        if (! is_string($customerGid) || trim($customerGid) === '') {
            return [];
        }

        return $this->byCustomerGid[trim($customerGid)] ?? [];
    }

    public static function lineTitle(ShopifyOrder $order): string
    {
        $payload = $order->payload_json;
        if (! is_array($payload)) {
            return '';
        }

        $lineItems = $payload['lineItems'] ?? null;
        if (! is_array($lineItems)) {
            return '';
        }

        $nodes = $lineItems['nodes'] ?? null;
        if (! is_array($nodes) || $nodes === []) {
            return '';
        }

        $first = $nodes[0];
        if (! is_array($first)) {
            return '';
        }

        return is_string($first['title'] ?? null) ? trim($first['title']) : '';
    }

    public static function isDepositInvoiceOrder(ShopifyOrder $order): bool
    {
        if (self::hasTag($order, 'special-deposit')) {
            return true;
        }

        return SpecialOrderShopifyInvoiceLineTitle::isDepositLineTitle(self::lineTitle($order));
    }

    public static function isBalanceInvoiceOrder(ShopifyOrder $order): bool
    {
        if (self::hasTag($order, 'special-balance')) {
            return true;
        }

        if (strtolower(trim((string) $order->source_name)) !== 'shopify_draft_order') {
            return false;
        }

        $lineTitle = self::lineTitle($order);
        if ($lineTitle === '' || SpecialOrderShopifyInvoiceLineTitle::isDepositLineTitle($lineTitle)) {
            return false;
        }

        return true;
    }

    public static function hasTag(ShopifyOrder $order, string $needle): bool
    {
        $payload = $order->payload_json;
        if (! is_array($payload)) {
            return false;
        }

        $tags = $payload['tags'] ?? null;
        if (! is_array($tags)) {
            return false;
        }

        foreach ($tags as $tag) {
            if (is_string($tag) && strcasecmp(trim($tag), $needle) === 0) {
                return true;
            }
        }

        return false;
    }
}
