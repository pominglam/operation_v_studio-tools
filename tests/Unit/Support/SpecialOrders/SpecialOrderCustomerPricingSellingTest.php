<?php

declare(strict_types=1);

use App\Support\SpecialOrders\SpecialOrderCustomerPricing;

it('computes formula selling price as spread plus capped OPV margin', function (): void {
    $selling = SpecialOrderCustomerPricing::formulaSellingPriceCad(
        '3779.15',
        null,
        null,
        '1.00',
        '1.40',
        null,
        '150.00',
        '50.00',
    );

    expect($selling)->toBe('3929.15');
});
