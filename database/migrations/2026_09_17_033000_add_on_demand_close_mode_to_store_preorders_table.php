<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('store_preorders', function (Blueprint $table): void {
            $table->string('close_mode', 16)->default('window')->after('status');
            $table->unsignedTinyInteger('on_demand_missing_count')->default(0)->after('eta_date');
            $table->date('on_demand_checked_on')->nullable()->after('on_demand_missing_count');
            $table->index(['status', 'close_mode'], 'idx_store_preorders_status_close_mode');
        });
    }

    public function down(): void
    {
        Schema::table('store_preorders', function (Blueprint $table): void {
            $table->dropIndex('idx_store_preorders_status_close_mode');
            $table->dropColumn(['close_mode', 'on_demand_missing_count', 'on_demand_checked_on']);
        });
    }
};
