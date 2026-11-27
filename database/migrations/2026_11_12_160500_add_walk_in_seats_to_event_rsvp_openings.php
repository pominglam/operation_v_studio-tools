<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('event_rsvp_openings', function (Blueprint $table): void {
            $table->unsignedSmallInteger('walk_in_seats')->nullable()->after('seat_capacity');
        });
    }

    public function down(): void
    {
        Schema::table('event_rsvp_openings', function (Blueprint $table): void {
            $table->dropColumn('walk_in_seats');
        });
    }
};
