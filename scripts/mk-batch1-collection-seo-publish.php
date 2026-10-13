<?php

declare(strict_types=1);

use App\Contracts\Shopify\ShopifyAdminGraphQlClientInterface;
use App\Services\Shopify\Admin\Write\ShopifyWriteScopeGuard;

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

require __DIR__.'/mk-batch1-collection-seo-data.php';

$approved = mk_batch1_collection_seo_approved();

$apply = in_array('--apply', $argv, true);
$jsonOut = in_array('--json', $argv, true);

const COLLECTION_SEO_READ = <<<'GQL'
query CollectionSeoByHandle($handle: String!) {
  collectionByHandle(handle: $handle) {
    id
    handle
    title
    seo {
      title
      description
    }
  }
}
GQL;

const COLLECTION_SEO_UPDATE = <<<'GQL'
mutation CollectionSeoUpdate($input: CollectionInput!) {
  collectionUpdate(input: $input) {
    collection {
      id
      handle
      title
      seo {
        title
        description
      }
    }
    userErrors {
      field
      message
    }
  }
}
GQL;

/** @var ShopifyAdminGraphQlClientInterface $client */
$client = $app->make(ShopifyAdminGraphQlClientInterface::class);

$dryRunRows = [];
$applyResults = [];

foreach ($approved as $row) {
    $handle = $row['handle'];
    $response = $client->query(COLLECTION_SEO_READ, ['handle' => $handle]);
    $node = $response['data']['collectionByHandle'] ?? null;
    if (! is_array($node) || ! is_string($node['id'] ?? null)) {
        $dryRunRows[] = [
            'handle' => $handle,
            'error' => 'collection not found',
        ];

        continue;
    }

    $currentTitle = is_string($node['seo']['title'] ?? null) ? trim($node['seo']['title']) : '';
    $currentDesc = is_string($node['seo']['description'] ?? null) ? trim($node['seo']['description']) : '';
    if ($currentTitle === '') {
        $currentTitle = '(theme default: '.$node['title'].' – Operation V Studio)';
    }
    if ($currentDesc === '') {
        $currentDesc = '(empty)';
    }

    $dryRunRows[] = [
        'handle' => $handle,
        'gid' => $node['id'],
        'collectionTitle' => $node['title'],
        'currentSeoTitle' => $currentTitle,
        'newSeoTitle' => $row['seoTitle'],
        'currentMetaDescription' => $currentDesc,
        'newMetaDescription' => $row['seoDescription'],
        'otherFieldsChanging' => 'NONE',
    ];

    if ($apply) {
        $guard = $app->make(ShopifyWriteScopeGuard::class);
        $guard->assertWriteProductsScope();

        $updateResponse = $client->query(COLLECTION_SEO_UPDATE, [
            'input' => [
                'id' => $node['id'],
                'seo' => [
                    'title' => $row['seoTitle'],
                    'description' => $row['seoDescription'],
                ],
            ],
        ]);

        $payload = $updateResponse['data']['collectionUpdate'] ?? null;
        $userErrors = is_array($payload) ? ($payload['userErrors'] ?? []) : [];
        $applyResults[] = [
            'handle' => $handle,
            'gid' => $node['id'],
            'success' => is_array($payload) && $userErrors === [],
            'userErrors' => $userErrors,
            'graphqlErrors' => $updateResponse['errors'] ?? null,
        ];
    }
}

if ($jsonOut) {
    echo json_encode([
        'mode' => $apply ? 'apply' : 'dry-run',
        'dryRun' => $dryRunRows,
        'apply' => $applyResults,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)."\n";
    exit(0);
}

echo $apply ? "MODE: APPLY\n\n" : "MODE: DRY-RUN\n\n";
echo "| Handle | Current SEO Title | New SEO Title | Current Meta Description | New Meta Description | Other Fields Changing |\n";
echo "| --- | --- | --- | --- | --- | --- |\n";
foreach ($dryRunRows as $r) {
    if (isset($r['error'])) {
        echo "| {$r['handle']} | **STOP** | | | | {$r['error']} |\n";

        continue;
    }
    $esc = static fn (string $s): string => str_replace('|', '\\|', $s);
    echo '| '.$esc($r['handle']).' | '.$esc($r['currentSeoTitle']).' | '.$esc($r['newSeoTitle']).' | '.$esc($r['currentMetaDescription']).' | '.$esc($r['newMetaDescription']).' | '.$r['otherFieldsChanging']." |\n";
}

if ($apply) {
    echo "\n## Apply results\n\n";
    foreach ($applyResults as $ar) {
        echo '- '.$ar['handle'].' ('.$ar['gid'].'): '.($ar['success'] ? 'OK' : 'FAIL')."\n";
        if ($ar['userErrors'] !== []) {
            echo '  userErrors: '.json_encode($ar['userErrors'], JSON_UNESCAPED_UNICODE)."\n";
        }
        if ($ar['graphqlErrors'] !== null) {
            echo '  graphqlErrors: '.json_encode($ar['graphqlErrors'], JSON_UNESCAPED_UNICODE)."\n";
        }
    }
}
