<?php

declare(strict_types=1);

namespace App\Services\Storefront;

use App\DTOs\Storefront\ModelKitStorefrontIndexDocument;
use App\DTOs\Storefront\ModelKitStorefrontIndexHealthReport;
use Illuminate\Support\Facades\DB;

/**
 * Healthy when image coverage is good enough:
 * - every row has an image, or
 * - only a tiny residue remains and Shopify mirrors also lack featuredImage (unfixable).
 * Near-empty or high missing rates force another rebuild attempt.
 */
final class ModelKitStorefrontIndexImageHealthChecker
{
    private const int SAMPLE_LIMIT = 12;

    /** Above this missing ratio, treat the rebuild as failed even if mirrors look empty. */
    private const float MAX_MISSING_RATIO = 0.05;

    public function __construct(
        private readonly ModelKitStorefrontIndexImageResolver $images,
    ) {}

    public function assess(ModelKitStorefrontIndexDocument $document): ModelKitStorefrontIndexHealthReport
    {
        $withImage = 0;
        $missingHandles = [];
        foreach ($document->products as $row) {
            if (trim($row->image) !== '') {
                $withImage++;

                continue;
            }
            $handle = trim($row->handle);
            if ($handle !== '') {
                $missingHandles[] = $handle;
            }
        }

        $productCount = count($document->products);
        $missingCount = count($missingHandles);

        if ($productCount === 0 || ($withImage === 0 && $productCount > 0)) {
            return $this->report(
                ok: false,
                productCount: $productCount,
                withImageCount: $withImage,
                missingImageCount: $missingCount,
                fixableMissingCount: max($missingCount, $productCount),
                missingHandlesSample: array_slice($missingHandles, 0, self::SAMPLE_LIMIT),
                fixableHandlesSample: array_slice($missingHandles, 0, self::SAMPLE_LIMIT),
            );
        }

        if ($missingCount === 0) {
            return $this->report(true, $productCount, $withImage, 0, 0, [], []);
        }

        $missingRatio = $missingCount / $productCount;
        $fixableFromMirror = $this->handlesWithMirrorImage($missingHandles);

        if ($missingRatio > self::MAX_MISSING_RATIO) {
            $fixable = $fixableFromMirror !== [] ? $fixableFromMirror : $missingHandles;

            return $this->report(
                ok: false,
                productCount: $productCount,
                withImageCount: $withImage,
                missingImageCount: $missingCount,
                fixableMissingCount: count($fixable),
                missingHandlesSample: array_slice($missingHandles, 0, self::SAMPLE_LIMIT),
                fixableHandlesSample: array_slice($fixable, 0, self::SAMPLE_LIMIT),
            );
        }

        return $this->report(
            ok: $fixableFromMirror === [],
            productCount: $productCount,
            withImageCount: $withImage,
            missingImageCount: $missingCount,
            fixableMissingCount: count($fixableFromMirror),
            missingHandlesSample: array_slice($missingHandles, 0, self::SAMPLE_LIMIT),
            fixableHandlesSample: array_slice($fixableFromMirror, 0, self::SAMPLE_LIMIT),
        );
    }

    /**
     * @param  list<string>  $missingHandlesSample
     * @param  list<string>  $fixableHandlesSample
     */
    private function report(
        bool $ok,
        int $productCount,
        int $withImageCount,
        int $missingImageCount,
        int $fixableMissingCount,
        array $missingHandlesSample,
        array $fixableHandlesSample,
    ): ModelKitStorefrontIndexHealthReport {
        return new ModelKitStorefrontIndexHealthReport(
            ok: $ok,
            productCount: $productCount,
            withImageCount: $withImageCount,
            missingImageCount: $missingImageCount,
            fixableMissingCount: $fixableMissingCount,
            missingHandlesSample: $missingHandlesSample,
            fixableHandlesSample: $fixableHandlesSample,
        );
    }

    /**
     * @param  list<string>  $missingHandles
     * @return list<string>
     */
    private function handlesWithMirrorImage(array $missingHandles): array
    {
        $rows = DB::table('products as pr')
            ->join('shopify_product_variants as v', 'v.sku', '=', 'pr.sku')
            ->join('shopify_products as p', 'p.gid', '=', 'v.product_gid')
            ->where('p.status', '=', 'ACTIVE')
            ->whereIn('pr.handle', $missingHandles)
            ->get(['pr.handle', 'p.payload_json']);

        $fixable = [];
        $seen = [];
        foreach ($rows as $row) {
            $handle = trim((string) $row->handle);
            if ($handle === '' || isset($seen[$handle])) {
                continue;
            }
            $seen[$handle] = true;
            if ($this->images->urlFromPayload($row->payload_json) !== '') {
                $fixable[] = $handle;
            }
        }

        return $fixable;
    }
}
