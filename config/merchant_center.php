<?php

declare(strict_types=1);

return [
    /*
    | ERP "publish to all sales channels" must NOT include Google & YouTube until
    | MerchantCenterLaunchAllowlist explicitly publishes approved SKUs.
    */
    'excluded_auto_publish_publication_names' => [
        'Google & YouTube',
    ],

    'google_publication_name' => 'Google & YouTube',

    /** Verified live publication GID (Operation V Studio Rise). */
    'google_publication_gid' => env('MERCHANT_CENTER_GOOGLE_PUBLICATION_GID', 'gid://shopify/Publication/383443435601'),

    'initial_batch_csv' => 'docs/planning/merchant-center-initial-batch.csv',

    'direct_feed' => [
        /** Public GET path (no auth) — register this URL in Merchant Center scheduled fetch. */
        'public_uri_path' => env('MERCHANT_CENTER_DIRECT_FEED_PATH', '/feeds/google/merchant-center.xml'),

        /** Relative to storage/app — served atomically after successful generation. */
        'storage_relative_path' => 'feeds/merchant-center.xml',

        'channel_title' => env(
            'MERCHANT_CENTER_DIRECT_FEED_CHANNEL_TITLE',
            'Operation V Studio — Google Merchant Center model kits',
        ),

        /** When true, membership = initial 100 CSV + all additional eligible model kits. */
        'expand_model_kits' => filter_var(
            env('MERCHANT_CENTER_DIRECT_FEED_EXPAND_MODEL_KITS', false),
            FILTER_VALIDATE_BOOL,
        ),
        'schedule_time' => env('MERCHANT_CENTER_DIRECT_FEED_SCHEDULE_TIME', '04:00'),

        /** Google image limits — feed-only CDN transforms; storefront media unchanged. */
        'image_max_edge_px' => 4096,
        'image_max_megapixels' => 60_000_000,
        'image_resize_width' => 3000,
        'image_head_byte_threshold' => 14_000_000,
        'image_png_pixel_head_threshold' => 8_000_000,
    ],
];
