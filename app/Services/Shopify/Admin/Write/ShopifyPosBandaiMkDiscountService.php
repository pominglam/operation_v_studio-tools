<?php

declare(strict_types=1);

namespace App\Services\Shopify\Admin\Write;

use App\Contracts\Shopify\ShopifyAdminGraphQlClientInterface;
use App\Exceptions\Shopify\ShopifyGraphQlException;
use App\Services\Shopify\Admin\GraphQl\ShopifyAdminGraphQlMutations;
use App\Support\Products\Storefront\StorefrontTag;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Bandai model-kit mix-and-match: most expensive unit full price; others 10% off.
 * Secret BXGY code (default blackfriday) against collection pos-bandai-model-kits.
 * Eligibility: Shopify tag pos:bandai-mk (ERP manufacturer Bandai Spirits + department model kits).
 * Does not combine with shipping / order / other product discounts.
 * Note: BXGY codes often fail on POS Lite; online checkout is the reliable test path.
 */
final class ShopifyPosBandaiMkDiscountService
{
    public const string COLLECTION_HANDLE = 'pos-bandai-model-kits';

    public const string COLLECTION_TITLE = 'POS Bandai model kits';

    public const string DISCOUNT_TITLE = 'POS: Bandai kits (1 full, rest 10% off)';

    public const string DEFAULT_DISCOUNT_CODE = 'blackfriday';

    public function __construct(
        private readonly ShopifyAdminGraphQlClientInterface $client,
    ) {}

    /**
     * @return array{
     *     tagged: int,
     *     tag_errors: int,
     *     collection_gid: string|null,
     *     collection_created: bool,
     *     discount_gid: string|null,
     *     discount_created: bool,
     *     discount_skipped: string|null,
     *     discount_code: string|null,
     *     starts_at: string,
     *     ends_at: string
     * }
     */
    public function apply(
        DateTimeImmutable $startsAt,
        DateTimeImmutable $endsAt,
        bool $tagProducts = true,
        bool $ensureCollection = true,
        bool $createDiscount = true,
    ): array {
        $result = [
            'tagged' => 0,
            'tag_errors' => 0,
            'collection_gid' => null,
            'collection_created' => false,
            'discount_gid' => null,
            'discount_created' => false,
            'discount_skipped' => null,
            'discount_code' => null,
            'starts_at' => $startsAt->format('c'),
            'ends_at' => $endsAt->format('c'),
        ];

        if ($tagProducts) {
            $tagStats = $this->tagBandaiModelKits();
            $result['tagged'] = $tagStats['tagged'];
            $result['tag_errors'] = $tagStats['errors'];
        }

        if ($ensureCollection) {
            $collection = $this->ensureEligibilityCollection();
            $result['collection_gid'] = $collection['gid'];
            $result['collection_created'] = $collection['created'];
        }

        if ($createDiscount) {
            $discount = $this->ensureCodeBxgyDiscount($startsAt, $endsAt, $result['collection_gid']);
            $result['discount_gid'] = $discount['gid'];
            $result['discount_created'] = $discount['created'];
            $result['discount_skipped'] = $discount['skipped'];
            $result['discount_code'] = $discount['code'];
        }

        return $result;
    }

    /**
     * @return array{tagged: int, errors: int}
     */
    public function tagBandaiModelKits(): array
    {
        $tagged = 0;
        $errors = 0;

        $gids = $this->bandaiModelKitShopifyProductGids();
        foreach ($gids as $gid) {
            try {
                $this->tagsAdd($gid, [
                    StorefrontTag::POS_BANDAI_MODEL_KIT,
                    StorefrontTag::MK_MFR_BANDAI_SPIRITS,
                ]);
                $tagged++;
            } catch (Throwable $e) {
                $errors++;
                Log::channel('shopify')->warning('shopify.pos_bandai_mk.tag_failed', [
                    'product_gid' => $gid,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return ['tagged' => $tagged, 'errors' => $errors];
    }

    /**
     * @return array{gid: string, created: bool}
     */
    public function ensureEligibilityCollection(): array
    {
        $existing = $this->collectionByHandle(self::COLLECTION_HANDLE);
        $input = [
            'title' => self::COLLECTION_TITLE,
            'handle' => self::COLLECTION_HANDLE,
            'ruleSet' => [
                'appliedDisjunctively' => false,
                'rules' => [
                    [
                        'column' => 'TAG',
                        'relation' => 'EQUALS',
                        'condition' => StorefrontTag::POS_BANDAI_MODEL_KIT,
                    ],
                ],
            ],
        ];

        if ($existing !== null) {
            $input['id'] = $existing;
            $gid = $this->mutateCollection(ShopifyAdminGraphQlMutations::COLLECTION_UPDATE, $input, 'collectionUpdate');

            return ['gid' => $gid, 'created' => false];
        }

        $gid = $this->mutateCollection(ShopifyAdminGraphQlMutations::COLLECTION_CREATE, $input, 'collectionCreate');

        return ['gid' => $gid, 'created' => true];
    }

    /**
     * Buy 1 (most expensive) → get 1 other eligible unit at 10% off, unlimited times per order.
     * (Buy 1 / Get 99 was rejected by Shopify on real carts; it effectively needed 100 units.)
     *
     * @return array{gid: string|null, created: bool, skipped: string|null, code: string|null}
     */
    public function ensureCodeBxgyDiscount(
        DateTimeImmutable $startsAt,
        DateTimeImmutable $endsAt,
        ?string $collectionGid,
    ): array {
        if ($collectionGid === null || $collectionGid === '') {
            return ['gid' => null, 'created' => false, 'skipped' => 'missing_collection', 'code' => null];
        }

        $existing = $this->findCodeDiscountByTitle(self::DISCOUNT_TITLE);
        if ($existing !== null) {
            return [
                'gid' => $existing['gid'],
                'created' => false,
                'skipped' => 'already_exists',
                'code' => $existing['code'],
            ];
        }

        $code = self::DEFAULT_DISCOUNT_CODE;

        $mutation = <<<'GQL'
mutation CreatePosBandaiMkCodeBxgy($bxgyCodeDiscount: DiscountCodeBxgyInput!) {
  discountCodeBxgyCreate(bxgyCodeDiscount: $bxgyCodeDiscount) {
    codeDiscountNode {
      id
      codeDiscount {
        ... on DiscountCodeBxgy {
          title
          status
          startsAt
          endsAt
          codes(first: 1) { nodes { code } }
          combinesWith { shippingDiscounts }
        }
      }
    }
    userErrors { field code message }
  }
}
GQL;

        $input = [
            'code' => $code,
            'title' => self::DISCOUNT_TITLE,
            'startsAt' => $startsAt->format('c'),
            'endsAt' => $endsAt->format('c'),
            'context' => [
                'all' => 'ALL',
            ],
            'customerBuys' => [
                'items' => [
                    'collections' => [
                        'add' => [$collectionGid],
                    ],
                ],
                'value' => [
                    'quantity' => '1',
                ],
            ],
            'customerGets' => [
                'items' => [
                    'collections' => [
                        'add' => [$collectionGid],
                    ],
                ],
                'value' => [
                    'discountOnQuantity' => [
                        // Buy 1 get 2 @ 10% once/order. Shopify keeps the most
                        // expensive eligible unit full and discounts the next 2.
                        // Get 20/99 fails checkout ("isn't valid for the items").
                        'quantity' => '2',
                        'effect' => [
                            'percentage' => 0.1,
                        ],
                    ],
                ],
            ],
            'usesPerOrderLimit' => 1,
            'combinesWith' => [
                'orderDiscounts' => false,
                'productDiscounts' => false,
                'shippingDiscounts' => false,
            ],
        ];

        try {
            $response = $this->client->query($mutation, ['bxgyCodeDiscount' => $input]);
        } catch (ShopifyGraphQlException $e) {
            Log::channel('shopify')->warning('shopify.pos_bandai_mk.discount_create_denied', [
                'error' => $e->getMessage(),
            ]);

            return [
                'gid' => null,
                'created' => false,
                'skipped' => 'access_denied_reoauth_write_discounts',
                'code' => null,
            ];
        }

        $payload = is_array($response['data']['discountCodeBxgyCreate'] ?? null)
            ? $response['data']['discountCodeBxgyCreate']
            : null;
        $errors = is_array($payload['userErrors'] ?? null) ? $payload['userErrors'] : [];
        if ($errors !== []) {
            $messages = [];
            foreach ($errors as $error) {
                if (is_array($error) && is_string($error['message'] ?? null)) {
                    $messages[] = $error['message'];
                }
            }

            throw new ShopifyGraphQlException(
                $messages !== [] ? implode('; ', $messages) : 'discountCodeBxgyCreate userErrors',
            );
        }

        $gid = is_string($payload['codeDiscountNode']['id'] ?? null)
            ? $payload['codeDiscountNode']['id']
            : null;
        $liveCode = is_string($payload['codeDiscountNode']['codeDiscount']['codes']['nodes'][0]['code'] ?? null)
            ? $payload['codeDiscountNode']['codeDiscount']['codes']['nodes'][0]['code']
            : $code;

        Log::channel('shopify')->info('shopify.pos_bandai_mk.code_discount_created', [
            'discount_gid' => $gid,
            'starts_at' => $startsAt->format('c'),
            'ends_at' => $endsAt->format('c'),
            'collection_gid' => $collectionGid,
        ]);

        return ['gid' => $gid, 'created' => true, 'skipped' => null, 'code' => $liveCode];
    }

    /**
     * @return list<string>
     */
    private function bandaiModelKitShopifyProductGids(): array
    {
        $rows = DB::table('products as p')
            ->join('shopify_product_variants as v', 'v.sku', '=', 'p.sku')
            ->whereNull('p.archived_at')
            ->where('p.manufacturer', 'Bandai Spirits')
            ->whereRaw("LOWER(COALESCE(p.department, '')) = 'model kits'")
            ->whereNotNull('v.product_gid')
            ->where('v.product_gid', '!=', '')
            ->distinct()
            ->orderBy('v.product_gid')
            ->pluck('v.product_gid');

        $gids = [];
        foreach ($rows as $gid) {
            if (is_string($gid) && $gid !== '') {
                $gids[] = $gid;
            }
        }

        return array_values(array_unique($gids));
    }

    /**
     * @param  list<string>  $tags
     */
    private function tagsAdd(string $productGid, array $tags): void
    {
        $response = $this->client->query(ShopifyAdminGraphQlMutations::TAGS_ADD, [
            'id' => $productGid,
            'tags' => $tags,
        ]);
        $payload = is_array($response['data']['tagsAdd'] ?? null) ? $response['data']['tagsAdd'] : null;
        $errors = is_array($payload['userErrors'] ?? null) ? $payload['userErrors'] : [];
        if ($errors !== []) {
            throw new ShopifyGraphQlException('tagsAdd userErrors for '.$productGid);
        }
    }

    private function collectionByHandle(string $handle): ?string
    {
        $response = $this->client->query(
            'query ($handle: String!) { collectionByHandle(handle: $handle) { id } }',
            ['handle' => $handle],
        );
        $gid = $response['data']['collectionByHandle']['id'] ?? null;

        return is_string($gid) && $gid !== '' ? $gid : null;
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function mutateCollection(string $mutation, array $input, string $root): string
    {
        $response = $this->client->query($mutation, ['input' => $input]);
        $payload = is_array($response['data'][$root] ?? null) ? $response['data'][$root] : null;
        $errors = is_array($payload['userErrors'] ?? null) ? $payload['userErrors'] : [];
        if ($errors !== []) {
            $messages = [];
            foreach ($errors as $error) {
                if (is_array($error) && is_string($error['message'] ?? null)) {
                    $messages[] = $error['message'];
                }
            }
            throw new ShopifyGraphQlException($messages !== [] ? implode('; ', $messages) : $root.' userErrors');
        }
        $gid = is_string($payload['collection']['id'] ?? null) ? $payload['collection']['id'] : '';
        if ($gid === '') {
            throw new ShopifyGraphQlException($root.' returned no collection id');
        }

        return $gid;
    }

    /**
     * @return array{gid: string, code: string|null}|null
     */
    private function findCodeDiscountByTitle(string $title): ?array
    {
        $query = <<<'GQL'
query FindCodeDiscount($query: String!) {
  codeDiscountNodes(first: 10, query: $query) {
    nodes {
      id
      codeDiscount {
        ... on DiscountCodeBasic {
          title
          status
          codes(first: 1) { nodes { code } }
        }
        ... on DiscountCodeBxgy {
          title
          status
          codes(first: 1) { nodes { code } }
        }
      }
    }
  }
}
GQL;

        try {
            $response = $this->client->query($query, ['query' => 'title:'.$title]);
        } catch (ShopifyGraphQlException) {
            return null;
        }

        $nodes = is_array($response['data']['codeDiscountNodes']['nodes'] ?? null)
            ? $response['data']['codeDiscountNodes']['nodes']
            : [];
        foreach ($nodes as $node) {
            if (! is_array($node)) {
                continue;
            }
            $discount = is_array($node['codeDiscount'] ?? null) ? $node['codeDiscount'] : [];
            $nodeTitle = $discount['title'] ?? null;
            $status = $discount['status'] ?? null;
            if ($nodeTitle !== $title || ! is_string($node['id'] ?? null)) {
                continue;
            }
            if (is_string($status) && ! in_array($status, ['ACTIVE', 'SCHEDULED'], true)) {
                continue;
            }
            $code = $discount['codes']['nodes'][0]['code'] ?? null;

            return [
                'gid' => $node['id'],
                'code' => is_string($code) ? $code : null,
            ];
        }

        return null;
    }
}
