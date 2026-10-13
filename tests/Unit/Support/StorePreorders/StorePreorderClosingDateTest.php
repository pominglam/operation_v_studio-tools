<?php

declare(strict_types=1);

use App\Support\StorePreorders\StorePreorderClosingDate;
use Illuminate\Support\Carbon;

it('derives store closing as one day before plamod month-day due', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-10-08 13:05:00', 'America/Toronto'));

    expect(StorePreorderClosingDate::storeWindowFromPlamodDueText('Oct 28'))->toBe('2026-10-27');
});

afterEach(function (): void {
    Carbon::setTestNow();
});
