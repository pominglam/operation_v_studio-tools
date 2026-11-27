<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plamod_instock_items', function (Blueprint $table): void {
            $table->boolean('pdp_orderable')->nullable()->after('price_stock');
            $table->unsignedInteger('pdp_available_qty')->nullable()->after('pdp_orderable');
            $table->timestamp('pdp_checked_at')->nullable()->after('pdp_available_qty');

            $table->index(['pdp_orderable', 'last_seen_at']);
        });
    }

    public function down(): void
    {
        Schema::table('plamod_instock_items', function (Blueprint $table): void {
            $table->dropIndex(['pdp_orderable', 'last_seen_at']);
            $table->dropColumn(['pdp_orderable', 'pdp_available_qty', 'pdp_checked_at']);
        });
    }
};
