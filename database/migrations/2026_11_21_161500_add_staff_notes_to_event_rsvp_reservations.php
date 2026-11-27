<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('event_rsvp_reservations', function (Blueprint $table): void {
            $table->text('staff_notes')->nullable()->after('agreement_version');
        });
    }

    public function down(): void
    {
        Schema::table('event_rsvp_reservations', function (Blueprint $table): void {
            $table->dropColumn('staff_notes');
        });
    }
};
