<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shopify_order_line_items', function (Blueprint $table): void {
            $table->decimal('discounted_total_shop_amount', 12, 2)
                ->nullable()
                ->after('quantity');
        });
    }

    public function down(): void
    {
        Schema::table('shopify_order_line_items', function (Blueprint $table): void {
            $table->dropColumn('discounted_total_shop_amount');
        });
    }
};
