<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('special_orders', function (Blueprint $table): void {
            $table->decimal('shipping_cost_cad', 12, 2)->nullable()->after('shipping_weight_kg');
            $table->decimal('shipping_cost_per_kg_cny', 12, 4)->nullable()->after('shipping_cost_cad');
            $table->decimal('actual_shipping_cost_cad', 12, 2)->nullable()->after('actual_shipping_weight_kg');
            $table->decimal('actual_shipping_cost_per_kg_cny', 12, 4)->nullable()->after('actual_shipping_cost_cad');
        });

        // Backfill unit CAD from stamped FX when both sides already exist.
        DB::statement(
            'UPDATE special_orders
             SET shipping_cost_cad = ROUND(shipping_cost_amount * shipping_fx_rate_to_cad, 2)
             WHERE shipping_cost_amount IS NOT NULL
               AND shipping_fx_rate_to_cad IS NOT NULL
               AND shipping_cost_cad IS NULL',
        );

        DB::statement(
            'UPDATE special_orders
             SET actual_shipping_cost_cad = ROUND(actual_shipping_cost_amount * actual_shipping_fx_rate_to_cad, 2)
             WHERE actual_shipping_cost_amount IS NOT NULL
               AND actual_shipping_fx_rate_to_cad IS NOT NULL
               AND actual_shipping_cost_cad IS NULL',
        );
    }

    public function down(): void
    {
        Schema::table('special_orders', function (Blueprint $table): void {
            $table->dropColumn([
                'shipping_cost_cad',
                'shipping_cost_per_kg_cny',
                'actual_shipping_cost_cad',
                'actual_shipping_cost_per_kg_cny',
            ]);
        });
    }
};
