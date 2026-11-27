<?php

declare(strict_types=1);

use App\Contracts\Shopify\ShopifyAdminGraphQlClientInterface;

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$handle = 'reserve-your-seats';
$title = 'Reserve Your Seats';
$templateSuffix = 'builder-table-rsvp';
$body = '<p>Reserve table space for our events. Free RSVP during beta.</p>';

$client = app(ShopifyAdminGraphQlClientInterface::class);

$query = <<<'GQL'
query PageByHandle($query: String!) {
  pages(first: 1, query: $query) {
    nodes {
      id
      handle
      isPublished
      templateSuffix
    }
  }
}
GQL;

$existing = $client->query($query, ['query' => "handle:{$handle}"]);
$nodes = $existing['data']['pages']['nodes'] ?? [];

if ($nodes !== []) {
    $pageId = $nodes[0]['id'];
    $mutation = <<<'GQL'
mutation PageUpdate($id: ID!, $page: PageUpdateInput!) {
  pageUpdate(id: $id, page: $page) {
    page { id handle isPublished templateSuffix }
    userErrors { field message }
  }
}
GQL;
    $result = $client->query($mutation, [
        'id' => $pageId,
        'page' => [
            'title' => $title,
            'body' => $body,
            'templateSuffix' => $templateSuffix,
            'isPublished' => true,
        ],
    ]);
    $errors = $result['data']['pageUpdate']['userErrors'] ?? [];
    if ($errors !== []) {
        fwrite(STDERR, json_encode($errors, JSON_PRETTY_PRINT)."\n");
        exit(1);
    }
    $page = $result['data']['pageUpdate']['page'] ?? [];
    fwrite(STDOUT, 'Updated page: '.json_encode($page)."\n");
    exit(0);
}

$mutation = <<<'GQL'
mutation PageCreate($page: PageCreateInput!) {
  pageCreate(page: $page) {
    page { id handle isPublished templateSuffix }
    userErrors { field message }
  }
}
GQL;

$result = $client->query($mutation, [
    'page' => [
        'title' => $title,
        'handle' => $handle,
        'body' => $body,
        'templateSuffix' => $templateSuffix,
        'isPublished' => true,
    ],
]);

$errors = $result['data']['pageCreate']['userErrors'] ?? [];
if ($errors !== []) {
    fwrite(STDERR, json_encode($errors, JSON_PRETTY_PRINT)."\n");
    exit(1);
}

$page = $result['data']['pageCreate']['page'] ?? [];
fwrite(STDOUT, 'Created page: '.json_encode($page)."\n");
