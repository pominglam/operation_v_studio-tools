<?php

declare(strict_types=1);

use App\Contracts\Shopify\ShopifyAdminGraphQlClientInterface;

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$client = app(ShopifyAdminGraphQlClientInterface::class);

$query = <<<'GQL'
query InspectDiscounts {
  codeDiscountNodeByCode(code: "FREESHIPPING100") {
    id
    codeDiscount {
      __typename
      ... on DiscountCodeFreeShipping {
        title
        status
        startsAt
        endsAt
        usageLimit
        asyncUsageCount
        appliesOncePerCustomer
        minimumRequirement {
          __typename
          ... on DiscountMinimumSubtotal {
            greaterThanOrEqualToSubtotal {
              amount
              currencyCode
            }
          }
        }
        customerSelection {
          __typename
          ... on DiscountCustomerAll {
            allCustomers
          }
        }
        destinationSelection {
          __typename
          ... on DiscountCountries {
            countries {
              code
            }
            includeRestOfWorld
          }
        }
        maximumShippingPrice {
          amount
          currencyCode
        }
        combinesWith {
          orderDiscounts
          productDiscounts
          shippingDiscounts
        }
      }
    }
  }
  automaticDiscountNodes(first: 25, query: "title:free OR title:shipping OR title:100") {
    nodes {
      id
      automaticDiscount {
        __typename
        ... on DiscountAutomaticFreeShipping {
          title
          status
          startsAt
          endsAt
          minimumRequirement {
            __typename
            ... on DiscountMinimumSubtotal {
              greaterThanOrEqualToSubtotal {
                amount
                currencyCode
              }
            }
          }
          destinationSelection {
            __typename
            ... on DiscountCountries {
              countries {
                code
              }
              includeRestOfWorld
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
  }
}
GQL;

try {
    $response = $client->query($query, []);
    echo json_encode($response, JSON_PRETTY_PRINT).PHP_EOL;
} catch (Throwable $e) {
    echo $e->getMessage().PHP_EOL;
    $prev = $e->getPrevious();
    if ($prev !== null) {
        echo $prev->getMessage().PHP_EOL;
    }
    exit(1);
}
