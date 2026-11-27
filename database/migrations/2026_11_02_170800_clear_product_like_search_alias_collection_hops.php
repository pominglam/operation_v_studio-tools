<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('storefront_search_aliases')
            ->whereIn('alias_key', ['gundam x', 'after war gundam x', 'x gundam'])
            ->update([
                'destination_type' => null,
                'destination_value' => null,
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        DB::table('storefront_search_aliases')
            ->where('alias_key', 'gundam x')
            ->update([
                'destination_type' => 'collection',
                'destination_value' => 'gundam-x',
                'updated_at' => now(),
            ]);

        DB::table('storefront_search_aliases')
            ->where('alias_key', 'after war gundam x')
            ->update([
                'destination_type' => 'collection',
                'destination_value' => 'gundam-x',
                'updated_at' => now(),
            ]);
    }
};
