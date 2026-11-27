<?php

declare(strict_types=1);

namespace App\Services\Shopify\Admin\Write;

use App\Contracts\Shopify\ShopifyAdminGraphQlClientInterface;
use App\Exceptions\Shopify\ShopifyGraphQlException;
use Illuminate\Support\Facades\Log;

/**
 * Staff BXGY tier codes BF2..BF11: code number = Bandai MK unit count in cart.
 * Buy 1 Get (N-1) @ 10% — same as blackfriday except Get qty.
 */
final class ShopifyPosBandaiMkBxgyTierCodesService
{
    public const string BASE_CODE = 'blackfriday';

    public const string TIER_PREFIX = 'BF';

    /** @deprecated Old BK prefix; deleted on ensure when present. */
    public const string LEGACY_TIER_PREFIX = 'BK';

    /** Minimum Bandai MK units in cart for a tier code (BF2). */
    public const int KIT_COUNT_MIN = 2;

    /** Maximum Bandai MK units covered (BF11 → Get 10). */
    public const int KIT_COUNT_MAX = 11;

    public function __construct(
        private readonly ShopifyAdminGraphQlClientInterface $client,
    ) {}

    /**
     * @return array{
     *   base: array<string, mixed>|null,
     *   deleted_legacy: list<array{code: string, gid: string, deleted: bool, error: string|null}>,
     *   created: list<array{code: string, kit_count: int, get_qty: int, gid: string}>,
     *   skipped: list<array{code: string, kit_count: int, get_qty: int, gid: string|null, reason: string}>,
     *   failed: list<array{code: string, kit_count: int, get_qty: int, error: string}>,
     *   audit: list<array{code: string, kit_count: int, get_qty: int, ok: bool, diffs: list<string>}>
     * }
     */
    public function ensureTierCodesAndAudit(): array
    {
        $base = $this->loadBaseDiscount();
        if ($base === null) {
            return [
                'base' => null,
                'deleted_legacy' => [],
                'created' => [],
                'skipped' => [],
                'failed' => [['code' => self::BASE_CODE, 'kit_count' => 0, 'get_qty' => 0, 'error' => 'base_not_found']],
                'audit' => [],
            ];
        }

        // Drop prior BF/BK tier schemes so BF{N} always means N kits in cart.
        $deletedLegacy = [
            ...$this->deleteLegacyBkTiers(),
            ...$this->deletePriorBfTiers(),
        ];

        $created = [];
        $skipped = [];
        $failed = [];

        for ($kitCount = self::KIT_COUNT_MIN; $kitCount <= self::KIT_COUNT_MAX; $kitCount++) {
            $code = $this->tierCode($kitCount);
            $getQty = $this->getQtyForKitCount($kitCount);
            $existing = $this->findBxgyByCode($code);
            if ($existing !== null) {
                $skipped[] = [
                    'code' => $code,
                    'kit_count' => $kitCount,
                    'get_qty' => $getQty,
                    'gid' => $existing['gid'],
                    'reason' => 'already_exists',
                ];

                continue;
            }

            try {
                $gid = $this->createTierFromBase($base, $kitCount);
                $created[] = [
                    'code' => $code,
                    'kit_count' => $kitCount,
                    'get_qty' => $getQty,
                    'gid' => $gid,
                ];
            } catch (ShopifyGraphQlException $e) {
                $failed[] = [
                    'code' => $code,
                    'kit_count' => $kitCount,
                    'get_qty' => $getQty,
                    'error' => $e->getMessage(),
                ];
                Log::channel('shopify')->warning('shopify.pos_bandai_mk.tier_code_create_failed', [
                    'code' => $code,
                    'kit_count' => $kitCount,
                    'get_qty' => $getQty,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return [
            'base' => $this->auditSnapshot($base),
            'deleted_legacy' => $deletedLegacy,
            'created' => $created,
            'skipped' => $skipped,
            'failed' => $failed,
            'audit' => $this->auditTiersAgainstBase($base),
        ];
    }

    /**
     * @return array{
     *   gid: string,
     *   title: string,
     *   code: string,
     *   status: string,
     *   starts_at: string,
     *   ends_at: string|null,
     *   uses_per_order_limit: int|null,
     *   applies_once_per_customer: bool,
     *   collection_gid: string,
     *   buy_qty: string,
     *   get_qty: string,
     *   percentage: float,
     *   combines_with: array{orderDiscounts: bool, productDiscounts: bool, shippingDiscounts: bool}
     * }|null
     */
    public function loadBaseDiscount(): ?array
    {
        $node = $this->findBxgyByCode(self::BASE_CODE);
        if ($node === null) {
            return null;
        }

        return $this->normalizeNode($node);
    }

    /**
     * @param  array{
     *   gid: string,
     *   title: string,
     *   code: string,
     *   status: string,
     *   starts_at: string,
     *   ends_at: string|null,
     *   uses_per_order_limit: int|null,
     *   applies_once_per_customer: bool,
     *   collection_gid: string,
     *   buy_qty: string,
     *   get_qty: string,
     *   percentage: float,
     *   combines_with: array{orderDiscounts: bool, productDiscounts: bool, shippingDiscounts: bool}
     * }  $base
     * @return list<array{code: string, kit_count: int, get_qty: int, ok: bool, diffs: list<string>}>
     */
    public function auditTiersAgainstBase(array $base): array
    {
        $rows = [];
        for ($kitCount = self::KIT_COUNT_MIN; $kitCount <= self::KIT_COUNT_MAX; $kitCount++) {
            $code = $this->tierCode($kitCount);
            $getQty = $this->getQtyForKitCount($kitCount);
            $node = $this->findBxgyByCode($code);
            if ($node === null) {
                $rows[] = [
                    'code' => $code,
                    'kit_count' => $kitCount,
                    'get_qty' => $getQty,
                    'ok' => false,
                    'diffs' => ['missing'],
                ];

                continue;
            }
            $tier = $this->normalizeNode($node);
            $diffs = $this->diffsAgainstBase($base, $tier, $kitCount);
            $rows[] = [
                'code' => $code,
                'kit_count' => $kitCount,
                'get_qty' => $getQty,
                'ok' => $diffs === [],
                'diffs' => $diffs,
            ];
        }

        return $rows;
    }

    /** Staff code for a cart with this many eligible Bandai MK units. */
    public function tierCode(int $kitCount): string
    {
        return self::TIER_PREFIX.$kitCount;
    }

    public function getQtyForKitCount(int $kitCount): int
    {
        return max(1, $kitCount - 1);
    }

    public function tierTitle(int $kitCount): string
    {
        $getQty = $this->getQtyForKitCount($kitCount);

        return sprintf(
            'POS: Bandai kits %s%d (%d kits, Buy 1 Get %d @ 10%%)',
            self::TIER_PREFIX,
            $kitCount,
            $kitCount,
            $getQty,
        );
    }

    public function legacyBkTierTitle(int $n): string
    {
        return sprintf(
            'POS: Bandai kits %s%d (Buy 1 Get %d @ 10%%)',
            self::LEGACY_TIER_PREFIX,
            $n,
            $n,
        );
    }

    /** Prior BF scheme where code number equaled Get qty (BF1..BF10). */
    public function legacyBfGetEqualsCodeTitle(int $getQty): string
    {
        return sprintf(
            'POS: Bandai kits %s%d (Buy 1 Get %d @ 10%%)',
            self::TIER_PREFIX,
            $getQty,
            $getQty,
        );
    }

    /**
     * @return list<array{code: string, gid: string, deleted: bool, error: string|null}>
     */
    public function deleteLegacyBkTiers(): array
    {
        $out = [];
        for ($n = 1; $n <= 10; $n++) {
            $node = $this->findBxgyByTitle($this->legacyBkTierTitle($n), 'title:POS: Bandai kits BK*');
            if ($node === null) {
                continue;
            }
            $out[] = $this->tryDeleteTierNode(self::LEGACY_TIER_PREFIX.$n, $node['gid']);
        }

        return $out;
    }

    /**
     * Remove old BF1..BF10 (Get=code) and any current BF2..BF11 before recreate.
     *
     * @return list<array{code: string, gid: string, deleted: bool, error: string|null}>
     */
    public function deletePriorBfTiers(): array
    {
        $out = [];
        $seen = [];

        for ($n = 1; $n <= 10; $n++) {
            $node = $this->findBxgyByTitle(
                $this->legacyBfGetEqualsCodeTitle($n),
                'title:POS: Bandai kits BF*',
            );
            if ($node === null || isset($seen[$node['gid']])) {
                continue;
            }
            $seen[$node['gid']] = true;
            $out[] = $this->tryDeleteTierNode(self::TIER_PREFIX.$n, $node['gid']);
        }

        for ($kitCount = self::KIT_COUNT_MIN; $kitCount <= self::KIT_COUNT_MAX; $kitCount++) {
            $node = $this->findBxgyByTitle(
                $this->tierTitle($kitCount),
                'title:POS: Bandai kits BF*',
            );
            if ($node === null || isset($seen[$node['gid']])) {
                continue;
            }
            $seen[$node['gid']] = true;
            $out[] = $this->tryDeleteTierNode($this->tierCode($kitCount), $node['gid']);
        }

        return $out;
    }

    /**
     * @return array{code: string, gid: string, deleted: bool, error: string|null}
     */
    private function tryDeleteTierNode(string $code, string $gid): array
    {
        try {
            $this->deleteDiscountNode($gid);
            Log::channel('shopify')->info('shopify.pos_bandai_mk.tier_deleted', [
                'code' => $code,
                'discount_gid' => $gid,
            ]);

            return ['code' => $code, 'gid' => $gid, 'deleted' => true, 'error' => null];
        } catch (ShopifyGraphQlException $e) {
            return [
                'code' => $code,
                'gid' => $gid,
                'deleted' => false,
                'error' => $e->getMessage(),
            ];
        }
    }

    private function deleteDiscountNode(string $gid): void
    {
        $mutation = <<<'GQL'
mutation DeletePosBandaiMkTier($id: ID!) {
  discountCodeDelete(id: $id) {
    deletedCodeDiscountId
    userErrors { field message }
  }
}
GQL;
        $response = $this->client->query($mutation, ['id' => $gid]);
        $payload = is_array($response['data']['discountCodeDelete'] ?? null)
            ? $response['data']['discountCodeDelete']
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
                $messages !== [] ? implode('; ', $messages) : 'discountCodeDelete userErrors',
            );
        }
    }

    /**
     * @param  array{
     *   gid: string,
     *   title: string,
     *   code: string,
     *   status: string,
     *   starts_at: string,
     *   ends_at: string|null,
     *   uses_per_order_limit: int|null,
     *   applies_once_per_customer: bool,
     *   collection_gid: string,
     *   buy_qty: string,
     *   get_qty: string,
     *   percentage: float,
     *   combines_with: array{orderDiscounts: bool, productDiscounts: bool, shippingDiscounts: bool}
     * }  $base
     */
    private function createTierFromBase(array $base, int $kitCount): string
    {
        $getQty = $this->getQtyForKitCount($kitCount);
        $mutation = <<<'GQL'
mutation CreatePosBandaiMkTierBxgy($bxgyCodeDiscount: DiscountCodeBxgyInput!) {
  discountCodeBxgyCreate(bxgyCodeDiscount: $bxgyCodeDiscount) {
    codeDiscountNode { id }
    userErrors { field code message }
  }
}
GQL;

        $input = [
            'code' => $this->tierCode($kitCount),
            'title' => $this->tierTitle($kitCount),
            'startsAt' => $base['starts_at'],
            'endsAt' => $base['ends_at'],
            'context' => [
                'all' => 'ALL',
            ],
            'customerBuys' => [
                'items' => [
                    'collections' => [
                        'add' => [$base['collection_gid']],
                    ],
                ],
                'value' => [
                    'quantity' => $base['buy_qty'],
                ],
            ],
            'customerGets' => [
                'items' => [
                    'collections' => [
                        'add' => [$base['collection_gid']],
                    ],
                ],
                'value' => [
                    'discountOnQuantity' => [
                        'quantity' => (string) $getQty,
                        'effect' => [
                            'percentage' => $base['percentage'],
                        ],
                    ],
                ],
            ],
            'usesPerOrderLimit' => $base['uses_per_order_limit'],
            'appliesOncePerCustomer' => $base['applies_once_per_customer'],
            'combinesWith' => $base['combines_with'],
        ];

        $response = $this->client->query($mutation, ['bxgyCodeDiscount' => $input]);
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
            : '';
        if ($gid === '') {
            throw new ShopifyGraphQlException('discountCodeBxgyCreate returned no id for '.$this->tierCode($kitCount));
        }

        Log::channel('shopify')->info('shopify.pos_bandai_mk.tier_code_created', [
            'code' => $this->tierCode($kitCount),
            'kit_count' => $kitCount,
            'get_qty' => $getQty,
            'discount_gid' => $gid,
        ]);

        return $gid;
    }

    /**
     * @return array{gid: string, codeDiscount: array<string, mixed>}|null
     */
    private function findBxgyByCode(string $code): ?array
    {
        if (strcasecmp($code, self::BASE_CODE) === 0) {
            $byTitle = $this->findBaseByKnownTitle();
            if ($byTitle !== null) {
                return $byTitle;
            }
        }

        if (preg_match('/^'.preg_quote(self::TIER_PREFIX, '/').'(\d+)$/i', $code, $m) === 1) {
            $n = (int) $m[1];
            $byTitle = $this->findBxgyByTitle(
                $this->tierTitle($n),
                'title:POS: Bandai kits '.self::TIER_PREFIX.'*',
            );
            if ($byTitle !== null) {
                return $byTitle;
            }
        }

        return $this->findBxgyNodeMatchingCode($code);
    }

    /**
     * @return array{gid: string, codeDiscount: array<string, mixed>}|null
     */
    private function findBxgyNodeMatchingCode(string $code): ?array
    {
        $query = <<<'GQL'
query FindBxgyNodes($query: String!) {
  codeDiscountNodes(first: 25, query: $query) {
    nodes {
      id
      codeDiscount {
        ... on DiscountCodeBxgy {
          title
          status
          startsAt
          endsAt
          usesPerOrderLimit
          appliesOncePerCustomer
          codes(first: 5) { nodes { code } }
          customerBuys {
            items {
              ... on DiscountCollections {
                collections(first: 3) { nodes { id handle } }
              }
            }
            value { ... on DiscountQuantity { quantity } }
          }
          customerGets {
            items {
              ... on DiscountCollections {
                collections(first: 3) { nodes { id handle } }
              }
            }
            value {
              ... on DiscountOnQuantity {
                quantity { quantity }
                effect { ... on DiscountPercentage { percentage } }
              }
            }
          }
          combinesWith { orderDiscounts productDiscounts shippingDiscounts }
        }
      }
    }
  }
}
GQL;

        $response = $this->client->query($query, ['query' => 'title:'.$code]);
        $nodes = is_array($response['data']['codeDiscountNodes']['nodes'] ?? null)
            ? $response['data']['codeDiscountNodes']['nodes']
            : [];

        foreach ($nodes as $node) {
            if (! is_array($node) || ! is_array($node['codeDiscount'] ?? null)) {
                continue;
            }
            foreach ($node['codeDiscount']['codes']['nodes'] ?? [] as $row) {
                if (is_array($row) && strcasecmp((string) ($row['code'] ?? ''), $code) === 0) {
                    return [
                        'gid' => (string) $node['id'],
                        'codeDiscount' => $node['codeDiscount'],
                    ];
                }
            }
        }

        return null;
    }

    /**
     * @return array{gid: string, codeDiscount: array<string, mixed>}|null
     */
    private function findBaseByKnownTitle(): ?array
    {
        // Colon/parentheses in the exact title break Shopify search; prefix + exact match.
        return $this->findBxgyByTitle(
            ShopifyPosBandaiMkDiscountService::DISCOUNT_TITLE,
            'title:POS: Bandai kits*',
        );
    }

    /**
     * @return array{gid: string, codeDiscount: array<string, mixed>}|null
     */
    private function findBxgyByTitle(string $title, ?string $searchQuery = null): ?array
    {
        $query = <<<'GQL'
query FindBxgyByTitle($query: String!) {
  codeDiscountNodes(first: 25, query: $query) {
    nodes {
      id
      codeDiscount {
        ... on DiscountCodeBxgy {
          title
          status
          startsAt
          endsAt
          usesPerOrderLimit
          appliesOncePerCustomer
          codes(first: 5) { nodes { code } }
          customerBuys {
            items {
              ... on DiscountCollections {
                collections(first: 3) { nodes { id handle } }
              }
            }
            value { ... on DiscountQuantity { quantity } }
          }
          customerGets {
            items {
              ... on DiscountCollections {
                collections(first: 3) { nodes { id handle } }
              }
            }
            value {
              ... on DiscountOnQuantity {
                quantity { quantity }
                effect { ... on DiscountPercentage { percentage } }
              }
            }
          }
          combinesWith { orderDiscounts productDiscounts shippingDiscounts }
        }
      }
    }
  }
}
GQL;

        $response = $this->client->query($query, [
            'query' => $searchQuery ?? ('title:'.$title),
        ]);
        $nodes = is_array($response['data']['codeDiscountNodes']['nodes'] ?? null)
            ? $response['data']['codeDiscountNodes']['nodes']
            : [];
        foreach ($nodes as $node) {
            if (! is_array($node) || ! is_array($node['codeDiscount'] ?? null)) {
                continue;
            }
            if (($node['codeDiscount']['title'] ?? null) !== $title) {
                continue;
            }

            return [
                'gid' => (string) $node['id'],
                'codeDiscount' => $node['codeDiscount'],
            ];
        }

        return null;
    }

    /**
     * @param  array{gid: string, codeDiscount: array<string, mixed>}  $node
     * @return array{
     *   gid: string,
     *   title: string,
     *   code: string,
     *   status: string,
     *   starts_at: string,
     *   ends_at: string|null,
     *   uses_per_order_limit: int|null,
     *   applies_once_per_customer: bool,
     *   collection_gid: string,
     *   buy_qty: string,
     *   get_qty: string,
     *   percentage: float,
     *   combines_with: array{orderDiscounts: bool, productDiscounts: bool, shippingDiscounts: bool}
     * }
     */
    private function normalizeNode(array $node): array
    {
        $d = $node['codeDiscount'];
        $code = (string) ($d['codes']['nodes'][0]['code'] ?? '');
        $buyCollection = (string) ($d['customerBuys']['items']['collections']['nodes'][0]['id'] ?? '');
        $getCollection = (string) ($d['customerGets']['items']['collections']['nodes'][0]['id'] ?? '');
        $combines = is_array($d['combinesWith'] ?? null) ? $d['combinesWith'] : [];

        return [
            'gid' => $node['gid'],
            'title' => (string) ($d['title'] ?? ''),
            'code' => $code,
            'status' => (string) ($d['status'] ?? ''),
            'starts_at' => (string) ($d['startsAt'] ?? ''),
            'ends_at' => isset($d['endsAt']) && is_string($d['endsAt']) ? $d['endsAt'] : null,
            'uses_per_order_limit' => isset($d['usesPerOrderLimit']) ? (int) $d['usesPerOrderLimit'] : null,
            'applies_once_per_customer' => (bool) ($d['appliesOncePerCustomer'] ?? false),
            'collection_gid' => $buyCollection !== '' ? $buyCollection : $getCollection,
            'buy_qty' => (string) ($d['customerBuys']['value']['quantity'] ?? ''),
            'get_qty' => (string) ($d['customerGets']['value']['quantity']['quantity'] ?? ''),
            'percentage' => (float) ($d['customerGets']['value']['effect']['percentage'] ?? 0),
            'combines_with' => [
                'orderDiscounts' => (bool) ($combines['orderDiscounts'] ?? false),
                'productDiscounts' => (bool) ($combines['productDiscounts'] ?? false),
                'shippingDiscounts' => (bool) ($combines['shippingDiscounts'] ?? false),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $base
     * @param  array<string, mixed>  $tier
     * @return list<string>
     */
    private function diffsAgainstBase(array $base, array $tier, int $kitCount): array
    {
        $expectedGetQty = $this->getQtyForKitCount($kitCount);
        $diffs = [];
        $sameKeys = [
            'collection_gid',
            'buy_qty',
            'percentage',
            'uses_per_order_limit',
            'applies_once_per_customer',
            'starts_at',
            'ends_at',
            'status',
        ];
        foreach ($sameKeys as $key) {
            if (($base[$key] ?? null) !== ($tier[$key] ?? null)) {
                $diffs[] = $key.': base='.json_encode($base[$key] ?? null).' tier='.json_encode($tier[$key] ?? null);
            }
        }
        $baseCombines = $base['combines_with'] ?? [];
        $tierCombines = $tier['combines_with'] ?? [];
        if ($baseCombines !== $tierCombines) {
            $diffs[] = 'combines_with';
        }
        if ((string) ($tier['get_qty'] ?? '') !== (string) $expectedGetQty) {
            $diffs[] = 'get_qty: expected='.$expectedGetQty.' actual='.json_encode($tier['get_qty'] ?? null);
        }
        if ((string) ($tier['code'] ?? '') !== $this->tierCode($kitCount)) {
            $diffs[] = 'code';
        }

        return $diffs;
    }

    /**
     * @param  array<string, mixed>  $base
     * @return array<string, mixed>
     */
    private function auditSnapshot(array $base): array
    {
        return [
            'code' => $base['code'],
            'title' => $base['title'],
            'get_qty' => $base['get_qty'],
            'buy_qty' => $base['buy_qty'],
            'percentage' => $base['percentage'],
            'collection_gid' => $base['collection_gid'],
            'starts_at' => $base['starts_at'],
            'ends_at' => $base['ends_at'],
            'uses_per_order_limit' => $base['uses_per_order_limit'],
            'combines_with' => $base['combines_with'],
            'status' => $base['status'],
        ];
    }
}
