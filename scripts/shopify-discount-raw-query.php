<?php

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$provider = app(App\Contracts\Shopify\ShopifyAdminAccessTokenProviderInterface::class);
$domain = (string) config('shopify.store_domain');
$version = (string) config('shopify.api_version');
$token = trim($provider->currentAccessToken());
$url = sprintf('https://%s/admin/api/%s/graphql.json', $domain, $version);

$query = <<<'GQL'
{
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
            greaterThanOrEqualToSubtotal { amount currencyCode }
          }
        }
        destinationSelection {
          __typename
          ... on DiscountCountries {
            countries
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
}
GQL;

$resp = Illuminate\Support\Facades\Http::timeout(30)
    ->withHeaders([
        'Content-Type' => 'application/json',
        'X-Shopify-Access-Token' => $token,
    ])
    ->post($url, ['query' => $query]);

echo 'HTTP '.$resp->status().PHP_EOL;
echo $resp->body().PHP_EOL;
