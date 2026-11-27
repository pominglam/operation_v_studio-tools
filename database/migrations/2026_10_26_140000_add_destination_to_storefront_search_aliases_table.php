<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('storefront_search_aliases', function (Blueprint $table): void {
            $table->string('destination_type', 32)->nullable()->after('canonical_query');
            $table->string('destination_value', 255)->nullable()->after('destination_type');
        });
    }

    public function down(): void
    {
        Schema::table('storefront_search_aliases', function (Blueprint $table): void {
            $table->dropColumn(['destination_type', 'destination_value']);
        });
    }
};
