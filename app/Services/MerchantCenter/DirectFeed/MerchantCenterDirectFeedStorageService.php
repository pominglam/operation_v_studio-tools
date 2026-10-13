<?php

declare(strict_types=1);

namespace App\Services\MerchantCenter\DirectFeed;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;

final class MerchantCenterDirectFeedStorageService
{
    public function absolutePath(): string
    {
        $relative = (string) config('merchant_center.direct_feed.storage_relative_path', 'feeds/merchant-center.xml');

        return storage_path('app/'.ltrim($relative, '/'));
    }

    public function writeAtomically(string $xml): void
    {
        $path = $this->absolutePath();
        File::ensureDirectoryExists(dirname($path));
        $tmp = $path.'.'.bin2hex(random_bytes(8)).'.tmp';
        File::put($tmp, $xml);
        rename($tmp, $path);
        Log::channel('shopify')->info('merchant_center.direct_feed.written', [
            'path' => $path,
            'bytes' => strlen($xml),
        ]);
    }

    public function readOrNull(): ?string
    {
        $path = $this->absolutePath();
        if (! is_readable($path)) {
            return null;
        }
        $contents = file_get_contents($path);

        return is_string($contents) && $contents !== '' ? $contents : null;
    }
}
