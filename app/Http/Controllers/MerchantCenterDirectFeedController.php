<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\MerchantCenter\DirectFeed\MerchantCenterDirectFeedStorageService;
use Symfony\Component\HttpFoundation\Response;

final class MerchantCenterDirectFeedController extends Controller
{
    public function __invoke(MerchantCenterDirectFeedStorageService $storage): Response
    {
        $xml = $storage->readOrNull();
        if ($xml === null) {
            abort(404);
        }

        return response($xml, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }
}
