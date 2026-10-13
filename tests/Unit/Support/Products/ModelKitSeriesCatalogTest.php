<?php

declare(strict_types=1);

use App\Support\Products\ModelKitSeriesCatalog;

it('detects Super Robot Wars OG mecha without Gundam in the title', function (): void {
    expect(ModelKitSeriesCatalog::textLooksLikeSuperRobotWars('HG ASHSAVIOUR'))
        ->toBeTrue()
        ->and(ModelKitSeriesCatalog::textLooksLikeSuperRobotWars('HG 1/144 RX-78-2 GUNDAM'))
        ->toBeFalse();
});
