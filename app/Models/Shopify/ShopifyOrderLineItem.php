<?php

declare(strict_types=1);

namespace App\Models\Shopify;

use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class ShopifyOrderLineItem extends Model
{
    /** @var array{key: string, value: string} */
    public const array STORE_PREORDER_ATTRIBUTE = [
        'key' => '(PO)',
        'value' => 'Pre-order',
    ];

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sold_on' => 'date',
            'discounted_total_shop_amount' => 'decimal:2',
            'payload_json' => 'array',
        ];
    }

    /** @return BelongsTo<Product, self> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsTo<ShopifyOrder, self> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(ShopifyOrder::class, 'order_gid', 'gid');
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeDemandEligible(Builder $query): Builder
    {
        return app(\App\Services\Shopify\Admin\Orders\ShopifyOrderDemandEligibility::class)
            ->scopeDemandEligibleLineItems($query);
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeStorePreorder(Builder $query): Builder
    {
        return $query->whereJsonContains(
            'payload_json->customAttributes',
            self::STORE_PREORDER_ATTRIBUTE,
        );
    }
}
