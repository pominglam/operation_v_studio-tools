<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('special_orders', function (Blueprint $table): void {
            $table->timestamp('merchandiser_paid_at')->nullable()->after('merchandiser_ordered_at');
            $table->index('merchandiser_paid_at', 'idx_special_orders_merchandiser_paid_at');
        });
    }

    public function down(): void
    {
        Schema::table('special_orders', function (Blueprint $table): void {
            $table->dropIndex('idx_special_orders_merchandiser_paid_at');
            $table->dropColumn('merchandiser_paid_at');
        });
    }
};
