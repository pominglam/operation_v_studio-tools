<?php

declare(strict_types=1);

use App\DTOs\Shopify\ShopifyProductPushOptionsDTO;

it('po workflow presets exclude inventory quantity', function (): void {
    expect(ShopifyProductPushOptionsDTO::contentExport()->quantities)->toBeFalse()
        ->and(ShopifyProductPushOptionsDTO::poWorkflowLatestArrivalsPush()->quantities)->toBeFalse()
        ->and(ShopifyProductPushOptionsDTO::storePreorderCloseListingPush()->quantities)->toBeFalse();
});
