<?php

declare(strict_types=1);

/**
 * Rename storefront RSVP page handle builder-table-rsvp → reserve-your-seats
 * and create a URL redirect for the old path.
 */

use App\Contracts\Shopify\ShopifyAdminGraphQlClientInterface;

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$oldHandle = 'builder-table-rsvp';
$newHandle = 'reserve-your-seats';
$templateSuffix = 'builder-table-rsvp';

$client = app(ShopifyAdminGraphQlClientInterface::class);

$query = <<<'GQL'
query PageByHandle($query: String!) {
  pages(first: 1, query: $query) {
    nodes {
      id
      handle
      isPublished
      templateSuffix
      title
    }
  }
}
GQL;

$existing = $client->query($query, ['query' => "handle:{$oldHandle}"]);
$nodes = $existing['data']['pages']['nodes'] ?? [];

if ($nodes === []) {
    $existingNew = $client->query($query, ['query' => "handle:{$newHandle}"]);
    $newNodes = $existingNew['data']['pages']['nodes'] ?? [];
    if ($newNodes !== []) {
        fwrite(STDOUT, 'Already renamed: '.json_encode($newNodes[0])."\n");
    } else {
        fwrite(STDERR, "Page handle {$oldHandle} not found.\n");
        exit(1);
    }
} else {
    $pageId = $nodes[0]['id'];
    $mutation = <<<'GQL'
mutation PageUpdate($id: ID!, $page: PageUpdateInput!) {
  pageUpdate(id: $id, page: $page) {
    page { id handle isPublished templateSuffix title }
    userErrors { field message }
  }
}
GQL;
    $result = $client->query($mutation, [
        'id' => $pageId,
        'page' => [
            'handle' => $newHandle,
            'templateSuffix' => $templateSuffix,
            'isPublished' => true,
        ],
    ]);
    $errors = $result['data']['pageUpdate']['userErrors'] ?? [];
    if ($errors !== []) {
        fwrite(STDERR, json_encode($errors, JSON_PRETTY_PRINT)."\n");
        exit(1);
    }
    fwrite(STDOUT, 'Updated page: '.json_encode($result['data']['pageUpdate']['page'] ?? [])."\n");
}

$redirectMutation = <<<'GQL'
mutation UrlRedirectCreate($urlRedirect: UrlRedirectInput!) {
  urlRedirectCreate(urlRedirect: $urlRedirect) {
    urlRedirect { id path target }
    userErrors { field message }
  }
}
GQL;

$redirectResult = $client->query($redirectMutation, [
    'urlRedirect' => [
        'path' => "/pages/{$oldHandle}",
        'target' => "/pages/{$newHandle}",
    ],
]);
$redirectErrors = $redirectResult['data']['urlRedirectCreate']['userErrors'] ?? [];
if ($redirectErrors !== []) {
    $msg = json_encode($redirectErrors);
    // Idempotent: already exists is OK
    if (is_string($msg) && str_contains(strtolower($msg), 'taken')) {
        fwrite(STDOUT, "Redirect already exists for /pages/{$oldHandle}\n");
    } else {
        fwrite(STDERR, "Redirect errors: {$msg}\n");
        exit(1);
    }
} else {
    fwrite(STDOUT, 'Redirect: '.json_encode($redirectResult['data']['urlRedirectCreate']['urlRedirect'] ?? [])."\n");
}
