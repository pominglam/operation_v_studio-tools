<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plamod_future_arrival_skus', function (Blueprint $table): void {
            $table->id();
            $table->string('sku', 64);
            $table->string('batch_key', 191);
            $table->string('offer_id', 64)->nullable();
            $table->timestamp('last_seen_at');
            $table->timestamps();

            $table->unique(['sku', 'batch_key']);
            $table->index('sku');
            $table->index('batch_key');
            $table->index('last_seen_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plamod_future_arrival_skus');
    }
};
