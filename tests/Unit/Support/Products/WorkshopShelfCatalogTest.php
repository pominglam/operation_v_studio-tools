<?php

declare(strict_types=1);

use App\Support\Products\Storefront\StorefrontDepartment;
use App\Support\Products\WorkshopShelfCatalog;

it('maps reusable workshop storefront shelves to ERP tools and consumables to supplies', function (): void {
    expect(WorkshopShelfCatalog::canonicalDepartmentFor(StorefrontDepartment::SANDING))->toBe('tools')
        ->and(WorkshopShelfCatalog::canonicalDepartmentFor(StorefrontDepartment::CUTTING_MATS))->toBe('tools')
        ->and(WorkshopShelfCatalog::canonicalDepartmentFor(StorefrontDepartment::AIRBRUSH))->toBe('tools')
        ->and(WorkshopShelfCatalog::canonicalDepartmentFor(StorefrontDepartment::PANEL_LINERS))->toBe('tools')
        ->and(WorkshopShelfCatalog::canonicalDepartmentFor(StorefrontDepartment::MARKERS))->toBe('supplies')
        ->and(WorkshopShelfCatalog::canonicalDepartmentFor(StorefrontDepartment::ADHESIVES))->toBe('supplies');
});
