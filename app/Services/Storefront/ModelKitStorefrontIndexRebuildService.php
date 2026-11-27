<?php

declare(strict_types=1);

namespace App\Services\Storefront;

use App\DTOs\Storefront\ModelKitStorefrontIndexDocument;
use App\DTOs\Storefront\ModelKitStorefrontIndexRebuildResult;
use Illuminate\Support\Facades\Cache;

final class ModelKitStorefrontIndexRebuildService
{
    public function __construct(
        private readonly ModelKitStorefrontIndexBuilderService $builder,
        private readonly ModelKitStorefrontIndexLiquidEncoder $encoder,
        private readonly ModelKitStorefrontIndexThemeWriterService $writer,
    ) {}

    public function rebuild(): ModelKitStorefrontIndexRebuildResult
    {
        return $this->rebuildWithDocument()['result'];
    }

    /**
     * @return array{result: ModelKitStorefrontIndexRebuildResult, document: ModelKitStorefrontIndexDocument}
     */
    public function rebuildWithDocument(): array
    {
        $last = null;
        $document = null;
        $passes = 0;

        do {
            Cache::forget(ModelKitStorefrontIndexPokeService::DIRTY_KEY);
            $once = $this->writeOnce();
            $last = $once['result'];
            $document = $once['document'];
            $passes++;
        } while (Cache::get(ModelKitStorefrontIndexPokeService::DIRTY_KEY) && $passes < 3);

        return [
            'result' => new ModelKitStorefrontIndexRebuildResult(
                productCount: $last->productCount,
                bytes: $last->bytes,
                themeIds: $last->themeIds,
                writePasses: $passes,
                generatedAt: $last->generatedAt,
            ),
            'document' => $document,
        ];
    }

    /**
     * @return array{result: ModelKitStorefrontIndexRebuildResult, document: ModelKitStorefrontIndexDocument}
     */
    private function writeOnce(): array
    {
        $document = $this->builder->build();
        $liquid = $this->encoder->encode($document);
        $themeIds = $this->writer->upsert($liquid);

        return [
            'result' => new ModelKitStorefrontIndexRebuildResult(
                productCount: count($document->products),
                bytes: strlen($liquid),
                themeIds: $themeIds,
                writePasses: 1,
                generatedAt: $document->generatedAt,
            ),
            'document' => $document,
        ];
    }
}
