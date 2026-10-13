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
        Schema::table('store_preorders', function (Blueprint $table): void {
            $table->dropUnique('unique_store_preorders_plamod_sku');
            $table->index('plamod_sku', 'idx_store_preorders_plamod_sku');
        });

        if (Schema::getConnection()->getDriverName() === 'sqlite') {
            DB::statement(
                "ALTER TABLE store_preorders
                 ADD COLUMN open_plamod_sku VARCHAR(64)
                 GENERATED ALWAYS AS (
                     CASE WHEN status = 'open' THEN plamod_sku ELSE NULL END
                 ) STORED",
            );
        } else {
            DB::statement(
                "ALTER TABLE store_preorders
                 ADD COLUMN open_plamod_sku VARCHAR(64)
                 GENERATED ALWAYS AS (
                     CASE WHEN status = 'open' THEN plamod_sku ELSE NULL END
                 ) STORED AFTER plamod_sku",
            );
        }

        Schema::table('store_preorders', function (Blueprint $table): void {
            $table->unique('open_plamod_sku', 'unique_store_preorders_open_plamod_sku');
        });
    }

    public function down(): void
    {
        $duplicateSkus = DB::table('store_preorders')
            ->select('plamod_sku')
            ->groupBy('plamod_sku')
            ->havingRaw('COUNT(*) > 1')
            ->count();
        if ($duplicateSkus > 0) {
            throw new RuntimeException(
                'Cannot restore one-row-per-SKU constraint while store preorder history exists.',
            );
        }

        Schema::table('store_preorders', function (Blueprint $table): void {
            $table->dropUnique('unique_store_preorders_open_plamod_sku');
            $table->dropColumn('open_plamod_sku');
            $table->dropIndex('idx_store_preorders_plamod_sku');
            $table->unique('plamod_sku', 'unique_store_preorders_plamod_sku');
        });
    }
};
