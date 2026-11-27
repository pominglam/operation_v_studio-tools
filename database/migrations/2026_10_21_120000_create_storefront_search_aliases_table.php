<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('storefront_search_aliases', function (Blueprint $table): void {
            $table->id();
            $table->string('alias', 255);
            $table->string('alias_key', 255);
            $table->string('canonical_query', 255);
            $table->boolean('enabled')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique('alias_key');
        });

        Schema::create('storefront_search_alias_publications', function (Blueprint $table): void {
            $table->id();
            $table->json('published_payload');
            $table->string('published_payload_hash', 64);
            $table->timestamp('published_at')->nullable();
            $table->text('last_publish_error')->nullable();
            $table->timestamps();
        });

        $now = now();
        DB::table('storefront_search_aliases')->insert([
            'alias' => 'snaa',
            'alias_key' => 'snaa',
            'canonical_query' => 'SNAA',
            'enabled' => true,
            'notes' => 'V1 production alias — exact standalone query only.',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('storefront_search_alias_publications');
        Schema::dropIfExists('storefront_search_aliases');
    }
};
