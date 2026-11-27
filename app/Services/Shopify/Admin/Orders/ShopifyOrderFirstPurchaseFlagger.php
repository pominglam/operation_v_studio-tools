<?php

declare(strict_types=1);

namespace App\Services\Shopify\Admin\Orders;

use App\Models\Shopify\ShopifyOrder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Marks mirrored orders that are the customer's earliest eligible purchase
 * (same identity key: Shopify customer GID, else email, else phone).
 */
final class ShopifyOrderFirstPurchaseFlagger
{
    private const IDENTITY_COLUMNS = ['customer_gid', 'customer_email', 'customer_phone'];

    public function __construct(
        private readonly ShopifyOrderDemandEligibility $eligibility,
    ) {}

    /**
     * @param  Collection<int, ShopifyOrder>  $orders
     * @return array<int, bool> keyed by shopify_orders.id
     */
    public function flagsByOrderId(Collection $orders): array
    {
        if ($orders->isEmpty()) {
            return [];
        }

        $flags = [];
        foreach ($orders as $order) {
            $flags[(int) $order->id] = false;
        }

        $firstByGid = $this->earliestIdsByKey(
            'customer_gid',
            $this->uniqueKeys($orders->pluck('customer_gid'), caseSensitive: true),
            caseSensitive: true,
        );
        $firstByEmail = $this->earliestIdsByKey(
            'customer_email',
            $this->uniqueKeys($orders->pluck('customer_email'), caseSensitive: false),
            caseSensitive: false,
        );
        $firstByPhone = $this->earliestIdsByKey(
            'customer_phone',
            $this->uniqueKeys($orders->pluck('customer_phone'), caseSensitive: false),
            caseSensitive: false,
        );

        foreach ($orders as $order) {
            $id = (int) $order->id;
            $gid = $this->normalizeKey($order->customer_gid ?? null, caseSensitive: true);
            if ($gid !== null) {
                $flags[$id] = ($firstByGid[$gid] ?? null) === $id;

                continue;
            }

            $email = $this->normalizeKey($order->customer_email ?? null, caseSensitive: false);
            if ($email !== null) {
                $flags[$id] = ($firstByEmail[$email] ?? null) === $id;

                continue;
            }

            $phone = $this->normalizeKey($order->customer_phone ?? null, caseSensitive: false);
            if ($phone !== null) {
                $flags[$id] = ($firstByPhone[$phone] ?? null) === $id;
            }
        }

        return $flags;
    }

    /**
     * @param  Collection<int, mixed>  $values
     * @return list<string>
     */
    private function uniqueKeys(Collection $values, bool $caseSensitive): array
    {
        $out = [];
        foreach ($values as $value) {
            $key = $this->normalizeKey(is_string($value) ? $value : null, $caseSensitive);
            if ($key === null) {
                continue;
            }
            $out[$key] = $key;
        }

        return array_values($out);
    }

    private function normalizeKey(?string $value, bool $caseSensitive): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);
        if ($trimmed === '') {
            return null;
        }

        return $caseSensitive ? $trimmed : strtolower($trimmed);
    }

    /**
     * @param  list<string>  $keys
     * @return array<string, int> identity key → earliest eligible order id
     */
    private function earliestIdsByKey(string $column, array $keys, bool $caseSensitive): array
    {
        if ($keys === [] || ! in_array($column, self::IDENTITY_COLUMNS, true)) {
            if ($keys !== [] && ! in_array($column, self::IDENTITY_COLUMNS, true)) {
                throw new InvalidArgumentException("Unsupported identity column [{$column}].");
            }

            return [];
        }

        $expr = $caseSensitive ? $column : "LOWER(TRIM({$column}))";

        $base = ShopifyOrder::query();
        $this->eligibility->scopeDemandEligibleOrders($base);

        $placeholders = implode(',', array_fill(0, count($keys), '?'));
        $ranked = $base
            ->select([
                'id',
                DB::raw("{$expr} as identity_key"),
                DB::raw(
                    'ROW_NUMBER() OVER (PARTITION BY '.$expr.' ORDER BY ordered_at_shop_tz ASC, id ASC) as rn',
                ),
            ])
            ->whereNotNull($column)
            ->where($column, '!=', '')
            ->whereRaw("{$expr} IN ({$placeholders})", $keys);

        $rows = DB::query()
            ->fromSub($ranked->toBase(), 'ranked')
            ->where('rn', 1)
            ->get(['id', 'identity_key']);

        $out = [];
        foreach ($rows as $row) {
            $key = $this->normalizeKey(
                isset($row->identity_key) ? (string) $row->identity_key : null,
                $caseSensitive,
            );
            if ($key === null) {
                continue;
            }
            $out[$key] = (int) $row->id;
        }

        return $out;
    }
}
