<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_placements', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->uuid('uuid')->unique('unique_inventory_placements_uuid');
            $table->string('place');
            $table->timestamp('placed_at');
            $table->text('notes')->nullable();
            $table->string('status', 32)->default('open');
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'placed_at'], 'idx_inventory_placements_status_placed');
        });

        Schema::create('inventory_placement_lines', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->uuid('uuid')->unique('unique_inventory_placement_lines_uuid');
            $table->unsignedBigInteger('inventory_placement_id');
            $table->unsignedBigInteger('product_id');
            $table->string('sku');
            $table->string('product_name')->nullable();
            $table->unsignedInteger('quantity');
            $table->timestamps();

            $table->foreign('inventory_placement_id', 'fk_ipl_placement')
                ->references('id')
                ->on('inventory_placements')
                ->cascadeOnDelete();
            $table->foreign('product_id', 'fk_ipl_product')
                ->references('id')
                ->on('products')
                ->restrictOnDelete();
            $table->unique(['inventory_placement_id', 'product_id'], 'unique_ipl_placement_product');
            $table->index(['product_id', 'quantity'], 'idx_ipl_product_qty');
        });

        Schema::create('inventory_placement_applications', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->uuid('uuid')->unique('unique_inventory_placement_applications_uuid');
            $table->unsignedBigInteger('inventory_placement_id');
            $table->unsignedBigInteger('inventory_check_id');
            $table->string('mode', 32);
            $table->boolean('synced_to_shopify')->default(false);
            $table->json('result_json')->nullable();
            $table->timestamps();

            $table->foreign('inventory_placement_id', 'fk_ipa_placement')
                ->references('id')
                ->on('inventory_placements')
                ->cascadeOnDelete();
            $table->foreign('inventory_check_id', 'fk_ipa_check')
                ->references('id')
                ->on('inventory_check')
                ->restrictOnDelete();
            $table->unique('inventory_check_id', 'unique_ipa_inventory_check');
            $table->index(['inventory_placement_id', 'mode'], 'idx_ipa_placement_mode');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_placement_applications');
        Schema::dropIfExists('inventory_placement_lines');
        Schema::dropIfExists('inventory_placements');
    }
};
