<?php

$url = $argv[1] ?? 'https://operationvstudio.com/products/hg-1144-strike-freedom-gundam';
$html = file_get_contents($url);
preg_match_all('/<script type="application\/ld\+json">(.*?)<\/script>/is', $html, $m);
foreach ($m[1] as $json) {
    $d = json_decode(trim($json), true);
    if (! is_array($d)) {
        continue;
    }
    $nodes = isset($d['@graph']) && is_array($d['@graph']) ? $d['@graph'] : [$d];
    foreach ($nodes as $node) {
        if (! is_array($node)) {
            continue;
        }
        $type = $node['@type'] ?? '';
        if ($type === 'Product' || (is_array($type) && in_array('Product', $type, true))) {
            echo 'Product.name='.($node['name'] ?? '?').PHP_EOL;
        }
    }
}
