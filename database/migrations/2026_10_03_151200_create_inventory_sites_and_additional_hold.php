<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_sites', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->uuid('uuid')->unique('unique_inventory_sites_uuid');
            $table->string('name');
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::table('inventory_placements', function (Blueprint $table): void {
            $table->unsignedBigInteger('inventory_site_id')->nullable()->after('uuid');
            $table->foreign('inventory_site_id', 'fk_inventory_placements_site')
                ->references('id')
                ->on('inventory_sites')
                ->restrictOnDelete();
            $table->index('inventory_site_id', 'idx_inventory_placements_site');
        });

        Schema::table('products', function (Blueprint $table): void {
            $table->unsignedInteger('additional_hold_qty')->default(0)->after('hold_qty');
        });

        $this->backfillSitesFromPlacements();
        $this->backfillAdditionalHold();
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->dropColumn('additional_hold_qty');
        });

        Schema::table('inventory_placements', function (Blueprint $table): void {
            $table->dropForeign('fk_inventory_placements_site');
            $table->dropIndex('idx_inventory_placements_site');
            $table->dropColumn('inventory_site_id');
        });

        Schema::dropIfExists('inventory_sites');
    }

    private function backfillSitesFromPlacements(): void
    {
        $rows = DB::table('inventory_placements')
            ->select(['id', 'place', 'notes'])
            ->orderBy('id')
            ->get();

        $siteIdByKey = [];
        foreach ($rows as $row) {
            $name = trim((string) $row->place);
            if ($name === '') {
                $name = 'Untitled site';
            }
            $key = mb_strtolower($name);
            if (! isset($siteIdByKey[$key])) {
                $siteId = DB::table('inventory_sites')->insertGetId([
                    'uuid' => (string) Str::uuid(),
                    'name' => $name,
                    'notes' => is_string($row->notes) && trim($row->notes) !== '' ? $row->notes : null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $siteIdByKey[$key] = $siteId;
            }

            DB::table('inventory_placements')
                ->where('id', '=', (int) $row->id)
                ->update(['inventory_site_id' => $siteIdByKey[$key]]);
        }
    }

    private function backfillAdditionalHold(): void
    {
        $siteQtyByProduct = DB::table('inventory_placement_lines')
            ->selectRaw('product_id, COALESCE(SUM(quantity), 0) as site_qty')
            ->groupBy('product_id')
            ->pluck('site_qty', 'product_id');

        $products = DB::table('products')->select(['id', 'hold_qty'])->get();
        foreach ($products as $product) {
            $hold = max(0, (int) ($product->hold_qty ?? 0));
            $siteQty = max(0, (int) ($siteQtyByProduct[(int) $product->id] ?? 0));
            $additional = max(0, $hold - $siteQty);
            if ($additional === 0) {
                continue;
            }
            DB::table('products')
                ->where('id', '=', (int) $product->id)
                ->update(['additional_hold_qty' => $additional]);
        }
    }
};
