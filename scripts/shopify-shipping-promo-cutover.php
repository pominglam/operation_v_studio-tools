<?php

declare(strict_types=1);

/**
 * Automatic $100+ free shipping promo cutover (Shopify Admin GraphQL).
 *
 * Requires SHOPIFY_OAUTH_SCOPES to include read_discounts,write_discounts and a fresh OAuth install.
 *
 * Usage:
 *   php scripts/shopify-shipping-promo-cutover.php --dry-run
 *   php scripts/shopify-shipping-promo-cutover.php --apply [--deactivate-code]
 */

use App\Contracts\Shopify\ShopifyAdminGraphQlClientInterface;

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$dryRun = in_array('--dry-run', $argv, true);
$apply = in_array('--apply', $argv, true);
$deactivateCode = in_array('--deactivate-code', $argv, true);

if (! $dryRun && ! $apply) {
    fwrite(STDERR, "Pass --dry-run or --apply\n");
    exit(1);
}

$client = app(ShopifyAdminGraphQlClientInterface::class);

$inspect = <<<'GQL'
query {
  codeDiscountNodeByCode(code: "FREESHIPPING100") {
    id
    codeDiscount {
      __typename
      ... on DiscountCodeFreeShipping {
        title
        status
        minimumRequirement {
          ... on DiscountMinimumSubtotal {
            greaterThanOrEqualToSubtotal { amount currencyCode }
          }
        }
        destinationSelection {
          ... on DiscountCountries { countries includeRestOfWorld }
        }
        combinesWith {
          orderDiscounts
          productDiscounts
          shippingDiscounts
        }
      }
    }
  }
  automaticDiscountNodes(first: 10, query: "title:Limited-time free shipping") {
    nodes {
      id
      automaticDiscount {
        __typename
        ... on DiscountAutomaticFreeShipping {
          title
          status
        }
      }
    }
  }
}
GQL;

try {
    $state = $client->query($inspect, []);
    echo json_encode($state, JSON_PRETTY_PRINT).PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR, "Inspect failed: {$e->getMessage()}\n");
    fwrite(STDERR, "Add read_discounts,write_discounts to SHOPIFY_OAUTH_SCOPES and re-run OAuth, or use Shopify Admin UI per docs/planning/automatic-100-shipping-promo-cutover.md\n");
    exit(1);
}

if ($dryRun) {
    echo "Dry run complete. Use --apply to create automatic discount.\n";
    exit(0);
}

$create = <<<'GQL'
mutation CreateAutoFreeShip($freeShippingAutomaticDiscount: DiscountAutomaticFreeShippingInput!) {
  discountAutomaticFreeShippingCreate(freeShippingAutomaticDiscount: $freeShippingAutomaticDiscount) {
    automaticDiscountNode { id }
    userErrors { field message }
  }
}
GQL;

$input = [
    'title' => 'Limited-time free shipping $100+ CA',
    'startsAt' => gmdate('c'),
    'minimumRequirement' => [
        'subtotal' => [
            'greaterThanOrEqualToSubtotal' => '100.00',
        ],
    ],
    'destination' => [
        'countries' => [
            'add' => ['CA'],
        ],
    ],
    'combinesWith' => [
        'orderDiscounts' => true,
        'productDiscounts' => true,
        'shippingDiscounts' => false,
    ],
];

$created = $client->query($create, ['freeShippingAutomaticDiscount' => $input]);
echo json_encode($created, JSON_PRETTY_PRINT).PHP_EOL;

if ($deactivateCode) {
    $codeNodeId = $state['data']['codeDiscountNodeByCode']['id'] ?? null;
    if (! is_string($codeNodeId) || $codeNodeId === '') {
        fwrite(STDERR, "FREESHIPPING100 node id not found; deactivate manually in Admin.\n");
        exit(1);
    }

    $deactivate = <<<'GQL'
mutation DeactivateCode($id: ID!) {
  discountCodeDeactivate(id: $id) {
    codeDiscountNode { id }
    userErrors { field message }
  }
}
GQL;

    $off = $client->query($deactivate, ['id' => $codeNodeId]);
    echo json_encode($off, JSON_PRETTY_PRINT).PHP_EOL;
}

echo "Apply complete. Run checkout matrix before announcing live.\n";
