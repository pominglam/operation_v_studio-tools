<?php

declare(strict_types=1);

namespace App\Services\Shopify\Admin\Orders;

use App\Contracts\Shopify\ShopifyAdminGraphQlClientInterface;
use App\Services\Shopify\Admin\GraphQl\ShopifyAdminGraphQlQueries;

/**
 * Re-pull Shopify orders so mirrored line items get discounted_total_shop_amount.
 */
final class ShopifyOrderLineAmountBackfillService
{
    public function __construct(
        private readonly ShopifyAdminGraphQlClientInterface $client,
        private readonly ShopifyOrderUpsertService $upsert,
        private readonly int $pageSize = 50,
    ) {}

    /**
     * @return array{pages: int, orders_upserted: int, lines_with_amount: int}
     */
    public function backfillAll(): array
    {
        $cursor = null;
        $pages = 0;
        $ordersUpserted = 0;

        while (true) {
            $resp = $this->client->query(ShopifyAdminGraphQlQueries::ORDERS_PAGE, [
                'first' => $this->pageSize,
                'after' => $cursor,
            ]);

            $page = $resp['data']['orders'] ?? null;
            if (! is_array($page)) {
                break;
            }

            $nodes = $page['nodes'] ?? [];
            if (! is_array($nodes) || $nodes === []) {
                break;
            }

            $pages++;
            foreach ($nodes as $node) {
                if (! is_array($node)) {
                    continue;
                }
                $this->upsert->upsertFromGraphQlNode($node);
                $ordersUpserted++;
            }

            $pageInfo = is_array($page['pageInfo'] ?? null) ? $page['pageInfo'] : [];
            $hasNext = (bool) ($pageInfo['hasNextPage'] ?? false);
            $cursor = isset($pageInfo['endCursor']) && is_string($pageInfo['endCursor'])
                ? $pageInfo['endCursor']
                : null;

            if (! $hasNext || $cursor === null || $cursor === '') {
                break;
            }
        }

        $linesWithAmount = (int) \App\Models\Shopify\ShopifyOrderLineItem::query()
            ->whereNotNull('discounted_total_shop_amount')
            ->count();

        return [
            'pages' => $pages,
            'orders_upserted' => $ordersUpserted,
            'lines_with_amount' => $linesWithAmount,
        ];
    }
}
