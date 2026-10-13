<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $purchase_order_id
 * @property int $inventory_check_id
 * @property int $total_received_added
 */
final class PurchaseOrderInventoryCheckApplication extends Model
{
    /** @var array<int, string> */
    protected $fillable = [
        'purchase_order_id',
        'inventory_check_id',
        'total_received_added',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'total_received_added' => 'integer',
    ];

    /** @return BelongsTo<PurchaseOrder, self> */
    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    /** @return BelongsTo<InventoryCheck, self> */
    public function inventoryCheck(): BelongsTo
    {
        return $this->belongsTo(InventoryCheck::class);
    }
}
