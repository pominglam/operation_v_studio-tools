<?php

declare(strict_types=1);

namespace App\Support\EventRsvp;

use App\Models\Shopify\ShopifyCustomer;
use App\Models\Shopify\ShopifyOrder;

final class EventRsvpShopifyCustomerIdentityResolver
{
    /**
     * @return array{customer_email: ?string, customer_display_name: ?string}
     */
    public function resolve(string $shopifyCustomerGid, ?string $email, ?string $displayName): array
    {
        $email = self::normalizeEmail($email);
        $displayName = self::normalizeText($displayName);

        if ($email !== null && $displayName !== null) {
            return [
                'customer_email' => $email,
                'customer_display_name' => $displayName,
            ];
        }

        $customer = ShopifyCustomer::query()->where('gid', $shopifyCustomerGid)->first();
        if ($customer !== null) {
            if ($email === null) {
                $email = self::normalizeEmail(is_string($customer->email) ? $customer->email : null);
            }
            if ($displayName === null) {
                $displayName = self::normalizeText(
                    is_string($customer->display_name) ? $customer->display_name : null,
                );
            }
        }

        if ($email === null) {
            $orderEmail = ShopifyOrder::query()
                ->where('customer_gid', $shopifyCustomerGid)
                ->whereNotNull('customer_email')
                ->orderByDesc('ordered_at_shop_tz')
                ->value('customer_email');
            $email = self::normalizeEmail(is_string($orderEmail) ? $orderEmail : null);
        }

        return [
            'customer_email' => $email,
            'customer_display_name' => $displayName,
        ];
    }

    /**
     * @param  list<string>  $shopifyCustomerGids
     * @return array<string, array{customer_email: ?string, customer_display_name: ?string}>
     */
    public function resolveBatch(array $shopifyCustomerGids): array
    {
        $unique = array_values(array_unique(array_filter(array_map('strval', $shopifyCustomerGids))));
        $out = [];
        foreach ($unique as $gid) {
            $out[$gid] = $this->resolve($gid, null, null);
        }

        return $out;
    }

    private static function normalizeEmail(?string $email): ?string
    {
        if (! is_string($email)) {
            return null;
        }
        $trimmed = strtolower(trim($email));

        return $trimmed !== '' ? $trimmed : null;
    }

    private static function normalizeText(?string $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $trimmed = trim($value);

        return $trimmed !== '' ? $trimmed : null;
    }
}
