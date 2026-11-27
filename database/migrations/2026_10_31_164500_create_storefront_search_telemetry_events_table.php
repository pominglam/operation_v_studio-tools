<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('storefront_search_telemetry_events', function (Blueprint $table): void {
            $table->id();
            $table->uuid('event_uuid');
            $table->uuid('session_uuid');
            $table->string('event_type', 32);
            $table->string('raw_query', 512);
            $table->string('shopify_q', 512)->nullable();
            $table->unsignedInteger('results_count')->nullable();
            $table->string('resolver_strategy', 64)->nullable();
            $table->json('resolver_payload')->nullable();
            $table->string('destination_path', 512)->nullable();
            $table->string('product_handle', 255)->nullable();
            $table->unsignedSmallInteger('click_position')->nullable();
            $table->string('source', 64)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->unique('event_uuid');
            $table->index(['session_uuid', 'event_type']);
            $table->index(['created_at', 'event_type']);
            $table->index(['raw_query']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('storefront_search_telemetry_events');
    }
};
