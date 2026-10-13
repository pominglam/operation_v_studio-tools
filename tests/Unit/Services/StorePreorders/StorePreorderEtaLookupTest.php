<?php

declare(strict_types=1);

use App\Models\PlamodPreorder;
use App\Services\StorePreorders\StorePreorderEtaLookup;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function (): void {
    Schema::create('plamod_preorders', function (Blueprint $table): void {
        $table->id();
        $table->string('sku')->unique();
        $table->string('product_name');
        $table->date('eta_date')->nullable();
        $table->string('image_download_status')->default('pending');
        $table->timestamps();
    });
});

it('returns a future-normalized plamod hub eta for store preorders', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-10-08 13:05:00', 'America/Toronto'));

    PlamodPreorder::query()->create([
        'sku' => 'BAS84357',
        'product_name' => 'Test kit',
        'eta_date' => '2026-07-15',
        'image_download_status' => 'pending',
    ]);

    expect(app(StorePreorderEtaLookup::class)->forSku('BAS84357'))->toBe('2027-07-15');
});

afterEach(function (): void {
    Carbon::setTestNow();
});
