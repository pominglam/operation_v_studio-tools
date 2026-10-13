<?php

declare(strict_types=1);

use App\Support\StorePreorders\StorePreorderFutureEta;
use Illuminate\Support\Carbon;

it('bumps a past month-day eta to the next calendar year', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-10-08 13:05:00', 'America/Toronto'));

    expect(StorePreorderFutureEta::normalize('2026-07-15'))->toBe('2027-07-15');
});

it('leaves a future eta unchanged', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-10-08 13:05:00', 'America/Toronto'));

    expect(StorePreorderFutureEta::normalize('2027-01-31'))->toBe('2027-01-31');
});

it('treats today as valid', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-10-08 13:05:00', 'America/Toronto'));

    expect(StorePreorderFutureEta::normalize('2026-10-08'))->toBe('2026-10-08');
});

afterEach(function (): void {
    Carbon::setTestNow();
});
