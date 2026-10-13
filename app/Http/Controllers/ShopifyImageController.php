<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Shopify\ShopifyImageServeService;
use App\Services\Shopify\ShopifyImageUrlSigner;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class ShopifyImageController extends Controller
{
    public function __invoke(
        int|string $id,
        Request $request,
        ShopifyImageServeService $images,
        ShopifyImageUrlSigner $signer,
        ?int $expires = null,
        ?string $signature = null,
        ?string $filename = null,
    ): BinaryFileResponse {
        $assetId = $this->assetId($id, $signer);
        if ($assetId === null) {
            abort(404);
        }

        $valid = $request->hasValidSignature();
        if (! $valid && $expires !== null && $signature !== null) {
            $valid = $signer->isValid($assetId, $expires, $signature);
        }

        if (! $valid) {
            abort(404);
        }

        $resolved = $images->resolve($assetId, $filename);
        if ($resolved === null) {
            abort(404);
        }

        return $this->fileResponse($resolved);
    }

    private function assetId(int|string $id, ShopifyImageUrlSigner $signer): ?int
    {
        if (is_int($id) || ctype_digit($id)) {
            return (int) $id;
        }

        return $signer->assetIdFromPublicToken($id);
    }

    /**
     * @param  array{asset: \App\Models\ProductExternalAsset, storage_path: string}  $resolved
     */
    private function fileResponse(array $resolved): BinaryFileResponse
    {
        $asset = $resolved['asset'];
        $disk = Storage::disk('local');
        $path = $disk->path($resolved['storage_path']);
        if (! is_file($path) || ! is_readable($path)) {
            abort(404);
        }
        $mime = is_string($asset->mime_type) && $asset->mime_type !== '' ? $asset->mime_type : 'application/octet-stream';

        try {
            return response()->file($path, [
                'Content-Type' => $mime,
                'Content-Disposition' => 'inline; filename="'.$asset->filename.'"',
                'Cache-Control' => 'public, max-age=86400',
            ]);
        } catch (\Throwable) {
            abort(404);
        }
    }
}
