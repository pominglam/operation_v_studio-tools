<?php

declare(strict_types=1);

/**
 * One-shot: create BXGY10OFF (buy 1 MK, get 1 MK 10% off — model-kits collection).
 *
 * Usage:
 *   php scripts/create-bxgy10off-discount.php --dry-run
 *   php scripts/create-bxgy10off-discount.php --apply
 */

use App\Contracts\Shopify\ShopifyAdminGraphQlClientInterface;

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$dryRun = in_array('--dry-run', $argv, true);
$apply = in_array('--apply', $argv, true);

if (! $dryRun && ! $apply) {
    fwrite(STDERR, "Pass --dry-run or --apply\n");
    exit(1);
}

$client = app(ShopifyAdminGraphQlClientInterface::class);

$inspect = <<<'GQL'
query InspectBxgy10Off {
  codeDiscountNodeByCode(code: "BXGY10OFF") {
    id
    codeDiscount {
      __typename
      ... on DiscountCodeBxgy {
        title
        status
        usesPerOrderLimit
        customerBuys {
          items {
            ... on DiscountCollections {
              collections(first: 5) {
                nodes { id handle title }
              }
            }
          }
        }
        customerGets {
          value {
            ... on DiscountOnQuantity {
              effect {
                ... on DiscountPercentage { percentage }
              }
              quantity { quantity }
            }
          }
        }
        combinesWith {
          orderDiscounts
          productDiscounts
          shippingDiscounts
        }
      }
    }
  }
  collectionByHandle(handle: "model-kits") {
    id
    title
    handle
  }
}
GQL;

try {
    $state = $client->query($inspect, []);
} catch (Throwable $e) {
    fwrite(STDERR, "Inspect failed: {$e->getMessage()}\n");
    fwrite(STDERR, "Ensure read_discounts,write_discounts on SHOPIFY_OAUTH_SCOPES and OAuth is current.\n");
    exit(1);
}

echo json_encode($state, JSON_PRETTY_PRINT).PHP_EOL;

$existingId = $state['data']['codeDiscountNodeByCode']['id'] ?? null;
$collectionId = $state['data']['collectionByHandle']['id'] ?? null;

if (! is_string($collectionId) || $collectionId === '') {
    fwrite(STDERR, "model-kits collection not found in Shopify.\n");
    exit(1);
}

if ($dryRun) {
    if (is_string($existingId) && $existingId !== '') {
        echo "BXGY10OFF already exists ({$existingId}). --apply will skip create.\n";
    } else {
        echo "Dry run OK. Would create BXGY10OFF on collection {$collectionId}.\n";
    }
    exit(0);
}

if (is_string($existingId) && $existingId !== '') {
    echo "BXGY10OFF already exists; no create needed.\n";
    exit(0);
}

$create = <<<'GQL'
mutation CreateBxgy10Off($bxgyCodeDiscount: DiscountCodeBxgyInput!) {
  discountCodeBxgyCreate(bxgyCodeDiscount: $bxgyCodeDiscount) {
    codeDiscountNode {
      id
      codeDiscount {
        ... on DiscountCodeBxgy {
          title
          status
          codes(first: 1) { nodes { code } }
          usesPerOrderLimit
          combinesWith {
            orderDiscounts
            productDiscounts
            shippingDiscounts
          }
        }
      }
    }
    userErrors { field code message }
  }
}
GQL;

$startsAt = (new DateTimeImmutable('now', new DateTimeZone('America/Toronto')))->format('c');

$input = [
    'code' => 'BXGY10OFF',
    'title' => 'Buy 1 model kit, get 2nd model kit 10% off',
    'startsAt' => $startsAt,
    'customerSelection' => [
        'all' => true,
    ],
    'customerBuys' => [
        'items' => [
            'collections' => [
                'add' => [$collectionId],
            ],
        ],
        'value' => [
            'quantity' => '1',
        ],
    ],
    'customerGets' => [
        'items' => [
            'collections' => [
                'add' => [$collectionId],
            ],
        ],
        'value' => [
            'discountOnQuantity' => [
                'quantity' => '1',
                'effect' => [
                    'percentage' => 0.1,
                ],
            ],
        ],
    ],
    'combinesWith' => [
        'orderDiscounts' => true,
        'productDiscounts' => true,
        'shippingDiscounts' => true,
    ],
    'usesPerOrderLimit' => null,
];

$created = $client->query($create, ['bxgyCodeDiscount' => $input]);
echo json_encode($created, JSON_PRETTY_PRINT).PHP_EOL;

$errors = $created['data']['discountCodeBxgyCreate']['userErrors'] ?? [];
if (is_array($errors) && $errors !== []) {
    exit(1);
}

echo "BXGY10OFF create complete.\n";
