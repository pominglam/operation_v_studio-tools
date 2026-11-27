<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('event_rsvp_settings', function (Blueprint $table): void {
            $table->id();
            $table->unsignedSmallInteger('default_seat_capacity')->default(40);
            $table->unsignedSmallInteger('default_hold_buffer_minutes')->default(15);
            $table->unsignedTinyInteger('default_max_party_size')->default(4);
            $table->unsignedSmallInteger('default_max_duration_minutes')->nullable();
            $table->unsignedSmallInteger('default_max_reservations_per_customer')->nullable();
            $table->string('storefront_page_slug', 120)->default('builder-table-rsvp');
            $table->json('waitlist_admin_emails')->nullable();
            $table->timestamps();
        });

        Schema::create('event_rsvp_openings', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('store_event_id')->nullable()->constrained('store_events')->nullOnDelete();
            $table->string('title', 255);
            $table->date('event_date');
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->unsignedSmallInteger('seat_capacity');
            $table->unsignedSmallInteger('hold_buffer_minutes');
            $table->unsignedTinyInteger('max_party_size');
            $table->unsignedSmallInteger('max_duration_minutes')->nullable();
            $table->unsignedSmallInteger('max_reservations_per_customer')->nullable();
            $table->string('booking_mode', 32)->default('draft');
            $table->boolean('accept_new_bookings')->default(true);
            $table->text('staff_notes')->nullable();
            $table->timestamps();

            $table->index(['event_date', 'booking_mode'], 'evt_rsvp_open_date_mode_idx');
        });

        Schema::create('event_rsvp_reservations', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('event_rsvp_opening_id')->constrained('event_rsvp_openings')->cascadeOnDelete();
            $table->string('shopify_customer_gid', 64);
            $table->string('customer_email', 255)->nullable();
            $table->string('customer_display_name', 255)->nullable();
            $table->unsignedTinyInteger('party_size');
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->string('status', 32)->default('confirmed');
            $table->dateTime('cancelled_at')->nullable();
            $table->timestamps();

            $table->index(['event_rsvp_opening_id', 'status', 'starts_at'], 'evt_rsvp_res_open_stat_start_idx');
            $table->index(['shopify_customer_gid', 'status'], 'evt_rsvp_res_customer_stat_idx');
        });

        Schema::create('event_rsvp_waitlist_entries', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('event_rsvp_opening_id')->constrained('event_rsvp_openings')->cascadeOnDelete();
            $table->string('shopify_customer_gid', 64);
            $table->string('customer_email', 255);
            $table->string('customer_display_name', 255)->nullable();
            $table->unsignedTinyInteger('party_size');
            $table->dateTime('preferred_starts_at')->nullable();
            $table->dateTime('preferred_ends_at')->nullable();
            $table->text('customer_notes')->nullable();
            $table->string('status', 32)->default('pending');
            $table->foreignId('approved_reservation_id')->nullable()->constrained('event_rsvp_reservations')->nullOnDelete();
            $table->dateTime('reviewed_at')->nullable();
            $table->string('reviewed_by', 255)->nullable();
            $table->timestamps();

            $table->index(['event_rsvp_opening_id', 'status'], 'evt_rsvp_wl_open_stat_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_rsvp_waitlist_entries');
        Schema::dropIfExists('event_rsvp_reservations');
        Schema::dropIfExists('event_rsvp_openings');
        Schema::dropIfExists('event_rsvp_settings');
    }
};
