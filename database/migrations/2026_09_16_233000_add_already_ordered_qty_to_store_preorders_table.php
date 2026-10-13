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
            $table->unsignedInteger('already_ordered_qty')->default(0)->after('cap_qty');
        });
    }

    public function down(): void
    {
        Schema::table('store_preorders', function (Blueprint $table): void {
            $table->dropColumn('already_ordered_qty');
        });
    }
};
