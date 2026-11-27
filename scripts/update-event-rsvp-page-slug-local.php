<?php

declare(strict_types=1);

use App\Models\EventRsvpSetting;

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$slug = 'reserve-your-seats';
$row = EventRsvpSetting::query()->first();
if ($row === null) {
    fwrite(STDOUT, "No EventRsvpSetting row; config/env default will apply.\n");
    exit(0);
}

$row->storefront_page_slug = $slug;
$row->save();
fwrite(STDOUT, "Updated EventRsvpSetting #{$row->id} storefront_page_slug={$slug}\n");
