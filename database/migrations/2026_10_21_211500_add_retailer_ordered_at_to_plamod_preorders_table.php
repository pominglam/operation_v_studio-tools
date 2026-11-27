<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plamod_preorders', function (Blueprint $table): void {
            $table->timestamp('retailer_ordered_at')->nullable()->after('not_interested_at');
        });
    }

    public function down(): void
    {
        Schema::table('plamod_preorders', function (Blueprint $table): void {
            $table->dropColumn('retailer_ordered_at');
        });
    }
};
