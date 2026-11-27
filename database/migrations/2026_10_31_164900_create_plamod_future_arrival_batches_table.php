<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plamod_future_arrival_batches', function (Blueprint $table): void {
            $table->id();
            $table->string('batch_key', 191)->unique();
            $table->string('offer_id', 64)->nullable()->index();
            $table->string('name', 512);
            $table->date('arrival_date')->nullable()->index();
            $table->unsignedInteger('product_count')->nullable();
            $table->boolean('is_bandai_hobby')->default(false)->index();
            $table->string('source_url', 512)->nullable();
            $table->timestamp('first_seen_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('notified_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plamod_future_arrival_batches');
    }
};
