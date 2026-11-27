<?php

declare(strict_types=1);

namespace App\Support\Shopify;

use App\Support\Products\ProductManufacturerNormalizer;
use InvalidArgumentException;

final class ShopifyProductPublicationContract
{
    /**
     * Shopify Vendor and SEO are intentionally absent until their migrations are approved.
     *
     * @var list<string>
     */
    public const PRODUCT_SET_KEYS = [
        'id',
        'handle',
        'title',
        'descriptionHtml',
        'vendor',
        'productType',
        'tags',
        'metafields',
        'status',
        'files',
        'productOptions',
        'variants',
    ];

    /** @var list<string> */
    public const VARIANT_KEYS = [
        'id',
        'optionValues',
        'price',
        'sku',
        'barcode',
        'inventoryItem',
        'inventoryQuantities',
        'inventoryPolicy',
        'file',
    ];

    /**
     * Raw values from these ERP fields must never be copied into a public payload.
     *
     * @var list<string>
     */
    public const NEVER_PUBLISH_SOURCE_FIELDS = [
        'vendor',
        'brand',
        'cost',
        'unit_cost',
        'vendor_unit_cost',
        'landed_cost',
        'latest_unit_cost',
        'latest_landed_unit_cost',
        'purchase_price',
        'po_cost_cad',
        'wholesale_price',
        'margin',
        'gross_margin',
        'markup',
        'notes',
        'internal_notes',
        'supplier_id',
        'supplier_account',
        'supplier_reference',
        'supplier_sku',
        'order_qty',
        'filled_qty',
        'hold_qty',
        'maintain_qty',
        'already_ordered_qty',
        'purchase_order_id',
        'purchase_order_item_id',
        'purchase_order_number',
        'customer_id',
        'customer_email',
        'customer_name',
        'order_id',
        'order_number',
        'access_token',
        'api_token',
        'api_key',
        'client_secret',
        'password',
        'id',
        'uuid',
        'payload_json',
        'raw_json',
        'attributes_json',
        'external_payload',
        'source_url',
    ];

    /**
     * Explicit metafield destination and type contract.
     *
     * @var array<string, string>
     */
    public const METAFIELDS = [
        'ovs_taxonomy.department' => 'single_line_text_field',
        'ovs_taxonomy.manufacturer' => 'single_line_text_field',
        'ovs_taxonomy.franchise' => 'single_line_text_field',
        'ovs_taxonomy.product_line' => 'single_line_text_field',
        'ovs_taxonomy.subline' => 'single_line_text_field',
        'ovs_taxonomy.grade' => 'single_line_text_field',
        'ovs_taxonomy.series' => 'single_line_text_field',
        'ovs_taxonomy.scale' => 'single_line_text_field',
        'ovs_taxonomy.workshop_shelf' => 'single_line_text_field',
        'ovs_taxonomy.workshop_facets' => 'json',
        'ovs_taxonomy.accessory_kind' => 'single_line_text_field',
        'ovs_catalog.latest_po_received_date' => 'date',
        'ovs_store_preorder.price' => 'single_line_text_field',
        'ovs_store_preorder.deposit' => 'single_line_text_field',
        'ovs_store_preorder.remaining' => 'single_line_text_field',
        'ovs_store_preorder.deposit_percent' => 'single_line_text_field',
        'ovs_store_preorder.closes_on' => 'date',
        'ovs_store_preorder.eta_on' => 'date',
        'ovs_store_preorder.status' => 'single_line_text_field',
        'ovs_store_preorder.close_mode' => 'single_line_text_field',
    ];

    /** @var list<string> */
    private const OPTION_VALUE_KEYS = ['optionName', 'name'];

    /** @var list<string> */
    private const PRODUCT_OPTION_KEYS = ['name', 'values'];

    /** @var list<string> */
    private const PRODUCT_OPTION_VALUE_KEYS = ['name'];

    /** @var list<string> */
    private const INVENTORY_ITEM_KEYS = ['tracked'];

    /** @var list<string> */
    private const INVENTORY_QUANTITY_KEYS = ['locationId', 'name', 'quantity'];

    /** @var list<string> */
    private const FILE_KEYS = ['originalSource', 'alt', 'filename', 'contentType'];

    /** @var list<string> */
    private const METAFIELD_KEYS = ['namespace', 'key', 'type', 'value'];

    /** @var list<string> */
    private const METAFIELD_SET_KEYS = ['ownerId', 'namespace', 'key', 'type', 'value'];

    /** @var list<string> */
    private const EXACT_TAGS = ['latest arrival', 'sp:store-preorder', 'pos:bandai-mk'];

    /**
     * @param  array<string, mixed>  $productSet
     */
    public static function assertProductSet(array $productSet): void
    {
        self::assertOnlyKeys($productSet, self::PRODUCT_SET_KEYS, 'productSet');
        self::assertOptionalShopifyGid($productSet, 'id', 'productSet.id', 'Product');
        if (array_key_exists('vendor', $productSet)) {
            self::assertPublicVendor($productSet['vendor'], 'productSet.vendor');
        }
        self::assertObjectList($productSet, 'variants', 'productSet.variants', self::assertVariant(...));
        self::assertObjectList($productSet, 'productOptions', 'productSet.productOptions', self::assertProductOption(...));
        self::assertObjectList($productSet, 'files', 'productSet.files', self::assertFile(...));
        self::assertMetafieldList($productSet, 'metafields', 'productSet.metafields', false);
        self::assertTags($productSet);
    }

    /**
     * @param  list<array<string, mixed>>  $metafields
     */
    public static function assertMetafieldSet(array $metafields): void
    {
        foreach ($metafields as $index => $metafield) {
            if (! is_array($metafield)) {
                throw new InvalidArgumentException("Shopify public metafield at metafields.{$index} must be an object.");
            }

            self::assertMetafield($metafield, "metafields.{$index}", true);
        }
    }

    public static function assertTag(string $tag, string $path = 'tag'): void
    {
        if (in_array($tag, self::EXACT_TAGS, true)) {
            return;
        }

        if (preg_match('/^(?:mk|ts|misc):[a-z0-9_-]+(?::[a-z0-9_-]+)*$/', $tag) === 1) {
            return;
        }

        throw new InvalidArgumentException("Unapproved Shopify public tag at {$path}: {$tag}");
    }

    public static function assertPublicVendor(mixed $vendor, string $path = 'vendor'): void
    {
        if (! is_string($vendor) || trim($vendor) === '') {
            throw new InvalidArgumentException("Shopify public vendor at {$path} must be a non-empty string.");
        }

        $vendor = trim($vendor);
        /** @var list<string> $allowed */
        $allowed = array_values(array_unique(array_values(ProductManufacturerNormalizer::aliases())));
        if (! in_array($vendor, $allowed, true)) {
            throw new InvalidArgumentException("Unapproved public vendor at {$path}: {$vendor}");
        }
    }

    /**
     * @return list<string>
     */
    public static function approvedPublicVendorValues(): array
    {
        return array_values(array_unique(array_values(ProductManufacturerNormalizer::aliases())));
    }

    /**
     * @param  array<string, mixed>  $variant
     */
    private static function assertVariant(array $variant, string $path): void
    {
        self::assertOnlyKeys($variant, self::VARIANT_KEYS, $path);
        self::assertOptionalShopifyGid($variant, 'id', "{$path}.id", 'ProductVariant');
        self::assertObjectList($variant, 'optionValues', "{$path}.optionValues", self::assertOptionValue(...));
        self::assertObjectList(
            $variant,
            'inventoryQuantities',
            "{$path}.inventoryQuantities",
            self::assertInventoryQuantity(...),
        );
        self::assertOptionalObject($variant, 'inventoryItem', "{$path}.inventoryItem", self::INVENTORY_ITEM_KEYS);
        if (array_key_exists('file', $variant)) {
            $file = $variant['file'];
            if (! is_array($file) || array_is_list($file)) {
                throw new InvalidArgumentException("Shopify public field at {$path}.file must be an object.");
            }

            self::assertFile($file, "{$path}.file");
        }
    }

    /**
     * @param  array<string, mixed>  $optionValue
     */
    private static function assertOptionValue(array $optionValue, string $path): void
    {
        self::assertOnlyKeys($optionValue, self::OPTION_VALUE_KEYS, $path);
    }

    /**
     * @param  array<string, mixed>  $productOption
     */
    private static function assertProductOption(array $productOption, string $path): void
    {
        self::assertOnlyKeys($productOption, self::PRODUCT_OPTION_KEYS, $path);
        self::assertObjectList(
            $productOption,
            'values',
            "{$path}.values",
            static function (array $value, string $valuePath): void {
                self::assertOnlyKeys($value, self::PRODUCT_OPTION_VALUE_KEYS, $valuePath);
            },
        );
    }

    /**
     * @param  array<string, mixed>  $quantity
     */
    private static function assertInventoryQuantity(array $quantity, string $path): void
    {
        self::assertOnlyKeys($quantity, self::INVENTORY_QUANTITY_KEYS, $path);
        self::assertOptionalShopifyGid($quantity, 'locationId', "{$path}.locationId", 'Location');
    }

    /**
     * @param  array<string, mixed>  $file
     */
    private static function assertFile(array $file, string $path): void
    {
        self::assertOnlyKeys($file, self::FILE_KEYS, $path);

        $source = is_string($file['originalSource'] ?? null) ? $file['originalSource'] : '';
        $sourcePath = parse_url($source, PHP_URL_PATH);
        if (! is_string($sourcePath)
            || preg_match('~/shopify-images/public/[A-Za-z0-9_-]+/\d+/[a-f0-9]{64}/[^/]+$~', $sourcePath) !== 1
        ) {
            throw new InvalidArgumentException(
                "Shopify public image at {$path} must use an opaque public image token.",
            );
        }

        if (($file['contentType'] ?? null) !== 'IMAGE') {
            throw new InvalidArgumentException("Shopify public image at {$path} must have contentType IMAGE.");
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private static function assertTags(array $payload): void
    {
        if (! array_key_exists('tags', $payload)) {
            return;
        }

        $tags = $payload['tags'];
        if (! is_array($tags) || ! array_is_list($tags)) {
            throw new InvalidArgumentException('Shopify public tags at productSet.tags must be a list.');
        }

        foreach ($tags as $index => $tag) {
            if (! is_string($tag)) {
                throw new InvalidArgumentException("Shopify public tag at productSet.tags.{$index} must be a string.");
            }

            self::assertTag($tag, "productSet.tags.{$index}");
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private static function assertMetafieldList(
        array $payload,
        string $key,
        string $path,
        bool $ownerIdAllowed,
    ): void {
        if (! array_key_exists($key, $payload)) {
            return;
        }

        $metafields = $payload[$key];
        if (! is_array($metafields) || ! array_is_list($metafields)) {
            throw new InvalidArgumentException("Shopify public metafields at {$path} must be a list.");
        }

        foreach ($metafields as $index => $metafield) {
            if (! is_array($metafield)) {
                throw new InvalidArgumentException("Shopify public metafield at {$path}.{$index} must be an object.");
            }

            self::assertMetafield($metafield, "{$path}.{$index}", $ownerIdAllowed);
        }
    }

    /**
     * @param  array<string, mixed>  $metafield
     */
    private static function assertMetafield(array $metafield, string $path, bool $ownerIdAllowed): void
    {
        self::assertOnlyKeys(
            $metafield,
            $ownerIdAllowed ? self::METAFIELD_SET_KEYS : self::METAFIELD_KEYS,
            $path,
        );
        if ($ownerIdAllowed) {
            self::assertOptionalShopifyGid($metafield, 'ownerId', "{$path}.ownerId", 'Product');
        }

        $namespace = is_string($metafield['namespace'] ?? null) ? $metafield['namespace'] : '';
        $key = is_string($metafield['key'] ?? null) ? $metafield['key'] : '';
        $type = is_string($metafield['type'] ?? null) ? $metafield['type'] : '';
        $destination = "{$namespace}.{$key}";
        $expectedType = self::METAFIELDS[$destination] ?? null;

        if ($expectedType === null) {
            throw new InvalidArgumentException("Unapproved Shopify public metafield at {$path}: {$destination}");
        }

        if ($type !== $expectedType) {
            throw new InvalidArgumentException(
                "Invalid type for Shopify public metafield {$destination} at {$path}; expected {$expectedType}.",
            );
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  list<string>  $allowed
     */
    private static function assertOnlyKeys(array $payload, array $allowed, string $path): void
    {
        foreach (array_keys($payload) as $key) {
            if (! is_string($key) || ! in_array($key, $allowed, true)) {
                throw new InvalidArgumentException("Unapproved Shopify public field at {$path}.{$key}");
            }
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  callable(array<string, mixed>, string): void  $assertion
     */
    private static function assertObjectList(
        array $payload,
        string $key,
        string $path,
        callable $assertion,
    ): void {
        if (! array_key_exists($key, $payload)) {
            return;
        }

        $items = $payload[$key];
        if (! is_array($items) || ! array_is_list($items)) {
            throw new InvalidArgumentException("Shopify public field at {$path} must be a list.");
        }

        foreach ($items as $index => $item) {
            if (! is_array($item)) {
                throw new InvalidArgumentException("Shopify public field at {$path}.{$index} must be an object.");
            }

            $assertion($item, "{$path}.{$index}");
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  list<string>  $allowed
     */
    private static function assertOptionalObject(array $payload, string $key, string $path, array $allowed): void
    {
        if (! array_key_exists($key, $payload)) {
            return;
        }

        $value = $payload[$key];
        if (! is_array($value) || array_is_list($value)) {
            throw new InvalidArgumentException("Shopify public field at {$path} must be an object.");
        }

        self::assertOnlyKeys($value, $allowed, $path);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private static function assertOptionalShopifyGid(
        array $payload,
        string $key,
        string $path,
        string $resource,
    ): void {
        if (! array_key_exists($key, $payload)) {
            return;
        }

        $value = $payload[$key];
        if (! is_string($value) || preg_match('#^gid://shopify/'.$resource.'/[1-9]\d*$#', $value) !== 1) {
            throw new InvalidArgumentException(
                "Shopify public identifier at {$path} must be a Shopify {$resource} GID.",
            );
        }
    }
}
