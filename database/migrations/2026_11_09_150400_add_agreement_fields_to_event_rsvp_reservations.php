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
            $table->boolean('agreement_accepted')->default(false)->after('cancelled_at');
            $table->timestamp('agreement_accepted_at')->nullable()->after('agreement_accepted');
            $table->string('agreement_version', 64)->nullable()->after('agreement_accepted_at');
        });
    }

    public function down(): void
    {
        Schema::table('event_rsvp_reservations', function (Blueprint $table): void {
            $table->dropColumn(['agreement_accepted', 'agreement_accepted_at', 'agreement_version']);
        });
    }
};
