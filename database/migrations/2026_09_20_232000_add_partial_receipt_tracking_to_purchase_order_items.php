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
        Schema::table('purchase_order_items', function (Blueprint $table): void {
            $table->unsignedInteger('qty_applied_to_inventory')
                ->default(0)
                ->after('qty_damaged');
        });

        if (Schema::getConnection()->getDriverName() === 'sqlite') {
            DB::statement(
                'UPDATE purchase_order_items
                 SET qty_applied_to_inventory = MAX(
                     0,
                     COALESCE(qty_received, 0) - COALESCE(qty_damaged, 0)
                 )
                 WHERE purchase_order_id IN (
                     SELECT id FROM purchase_orders WHERE fully_on_shelves_date IS NOT NULL
                 )',
            );
        } else {
            DB::statement(
                'UPDATE purchase_order_items AS poi
                 INNER JOIN purchase_orders AS po ON po.id = poi.purchase_order_id
                 SET poi.qty_applied_to_inventory = GREATEST(
                     0,
                     COALESCE(poi.qty_received, 0) - COALESCE(poi.qty_damaged, 0)
                 )
                 WHERE po.fully_on_shelves_date IS NOT NULL',
            );
        }

        Schema::create('purchase_order_inventory_check_applications', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->foreignId('purchase_order_id');
            $table->foreignId('inventory_check_id');
            $table->unsignedInteger('total_received_added');
            $table->timestamps();

            $table->index(
                'purchase_order_id',
                'idx_po_inventory_check_applications_po',
            );
            $table->unique(
                'inventory_check_id',
                'unique_po_inventory_check_applications_check',
            );
            $table->foreign(
                'purchase_order_id',
                'fk_po_inventory_check_applications_po',
            )
                ->references('id')
                ->on('purchase_orders')
                ->restrictOnDelete()
                ->restrictOnUpdate();
            $table->foreign(
                'inventory_check_id',
                'fk_po_inventory_check_applications_check',
            )
                ->references('id')
                ->on('inventory_check')
                ->restrictOnDelete()
                ->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_order_inventory_check_applications');

        Schema::table('purchase_order_items', function (Blueprint $table): void {
            $table->dropColumn('qty_applied_to_inventory');
        });
    }
};
