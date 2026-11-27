<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plamod_stock_watches', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('plamod_sku', 64);
            $table->string('pdp_url', 512);
            $table->string('product_name', 512)->nullable();
            $table->boolean('enabled')->default(true);
            $table->string('last_stock_state', 32)->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamp('notified_at')->nullable();
            $table->timestamps();

            $table->unique('plamod_sku');
            $table->index(['enabled', 'last_checked_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plamod_stock_watches');
    }
};
