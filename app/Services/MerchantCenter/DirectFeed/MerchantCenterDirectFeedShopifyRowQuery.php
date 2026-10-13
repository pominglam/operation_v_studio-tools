<?php

declare(strict_types=1);

namespace App\Services\MerchantCenter\DirectFeed;

final class MerchantCenterDirectFeedShopifyRowQuery
{
    public const string GRAPHQL = <<<'GQL'
query MerchantCenterDirectFeedRow($id: ID!) {
  product(id: $id) {
    id
    title
    handle
    vendor
    tags
    featuredMedia {
      preview {
        image {
          url
          width
          height
        }
      }
    }
    variants(first: 1) {
      nodes {
        sku
        price
        barcode
        inventoryQuantity
      }
    }
  }
}
GQL;
}
