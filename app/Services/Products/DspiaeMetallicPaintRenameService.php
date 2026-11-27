<?php

declare(strict_types=1);

namespace App\Services\Products;

use App\DAL\Products\ProductRepository;
use App\Support\Products\Storefront\DspiaeMetallicPaintTitleResolver;

final class DspiaeMetallicPaintRenameService
{
    public function __construct(
        private readonly ProductRepository $products,
        private readonly DspiaeMetallicPaintTitleResolver $titles,
    ) {}

    /**
     * @return array{
     *   matched:int,
     *   changed:int,
     *   preview:array<int, array{sku:string, old:string, new:string, type:string, main_type:string}>
     * }
     */
    public function rename(bool $apply, int $previewLimit = 40): array
    {
        $matched = 0;
        $changed = 0;
        $preview = [];

        $products = $this->products->findBySkus($this->titles->supportedSkus());

        foreach ($products as $product) {
            $matched++;
            $old = (string) $product->description;
            $new = (string) $this->titles->resolveTitle($product);
            $erpDept = strtolower(trim((string) ($product->department ?? '')));
            $needsTaxonomy = strtoupper(trim((string) ($product->type ?? ''))) !== 'PAINT'
                || strtolower(trim((string) $product->main_type)) !== 'supplies'
                || $erpDept !== 'paints';

            if ($new === '' || ($new === $old && ! $needsTaxonomy)) {
                continue;
            }

            if (count($preview) < $previewLimit) {
                $preview[] = [
                    'sku' => (string) $product->sku,
                    'old' => $old,
                    'new' => $new,
                    'type' => 'PAINT',
                    'main_type' => 'supplies',
                ];
            }

            if ($apply) {
                $product->description = $new;
                $product->type = 'PAINT';
                $product->main_type = 'supplies';
                $product->department = 'paints';
                $this->products->save($product);
            }

            $changed++;
        }

        return [
            'matched' => $matched,
            'changed' => $changed,
            'preview' => $preview,
        ];
    }
}
