<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\DAL\Products\ProductExternalContentRepository;
use App\Models\Product;
use App\Services\Products\ProductCreateService;
use App\Services\Products\ProductSellingPriceService;
use App\Services\Shopify\Admin\Write\ShopifyProductPushBySkusService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class ProductsCreateRacingMikuSetsCommand extends Command
{
    protected $signature = 'products:create-racing-miku-sets
                            {--dry-run : Preview only; do not write ERP or Shopify}
                            {--skip-shopify : Create ERP rows only}';

    protected $description = 'Create Racing Miku marker and paint set products; unpublish component SKUs from storefront push.';

    public function handle(
        ProductCreateService $create,
        ProductSellingPriceService $sellingPrices,
        ProductExternalContentRepository $externalContents,
        ShopifyProductPushBySkusService $shopifyPush,
    ): int {
        $dryRun = (bool) $this->option('dry-run');
        $skipShopify = (bool) $this->option('skip-shopify');

        $sets = [
            [
                'sku' => 'OVSM-MIKU-4',
                'description' => 'Dspiae Racing Miku Soft-Tip Marker Set (4) — Red, Coral Orange, Green, Midnight Blue',
                'handle' => 'dspiae-racing-miku-soft-tip-marker-set-4',
                'main_type' => 'supplies',
                'type' => 'BUNDLES',
                'department' => 'markers',
                'product_line' => 'Racing Miku',
                'franchise' => 'Hatsune Miku',
                'price' => '27.99',
                'available' => 6,
                'html' => $this->markerSetBodyHtml(),
            ],
            [
                'sku' => 'OVSP-MIKU-4',
                'description' => 'Dspiae Racing Miku Pre-Thinned Airbrush Paint Set (4) — Red, Coral Orange, Green, Midnight Blue',
                'handle' => 'dspiae-racing-miku-pre-thinned-paint-set-4',
                'main_type' => 'supplies',
                'type' => 'BUNDLES',
                'department' => 'paints',
                'product_line' => 'Racing Miku',
                'franchise' => 'Hatsune Miku',
                'price' => '43.99',
                'available' => 4,
                'html' => $this->paintSetBodyHtml(),
            ],
        ];

        $componentUpdates = [
            'MK-13' => ['main_type' => 'supplies', 'type' => 'MARKERS', 'department' => 'markers'],
            'MK-14' => ['main_type' => 'supplies', 'type' => 'MARKERS', 'department' => 'markers'],
            'MK-15' => ['main_type' => 'supplies', 'type' => 'MARKERS', 'department' => 'markers'],
            'MK-16' => ['main_type' => 'supplies', 'type' => 'MARKERS', 'department' => 'markers'],
            'XG-108' => ['main_type' => 'supplies', 'type' => 'PAINT', 'department' => 'paints'],
            'XG-205' => ['main_type' => 'supplies', 'type' => 'PAINT', 'department' => 'paints'],
            'XG-307' => ['main_type' => 'supplies', 'type' => 'PAINT', 'department' => 'paints'],
            'XG-409' => ['main_type' => 'supplies', 'type' => 'PAINT', 'department' => 'paints'],
        ];

        if ($dryRun) {
            $this->warn('Dry run — no writes.');
            $this->line('Would create: '.implode(', ', array_column($sets, 'sku')));
            $this->line('Would fix + unpublish components: '.implode(', ', array_keys($componentUpdates)));

            return self::SUCCESS;
        }

        DB::transaction(function () use ($create, $sellingPrices, $externalContents, $sets, $componentUpdates): void {
            foreach ($componentUpdates as $sku => $patch) {
                /** @var Product|null $component */
                $component = Product::query()->where('sku', $sku)->first();
                if ($component === null) {
                    continue;
                }
                $component->main_type = $patch['main_type'];
                $component->type = $patch['type'];
                $component->department = $patch['department'];
                $component->published_on_shopify = false;
                $component->barcode = null;
                $component->save();
            }

            foreach ($sets as $row) {
                $existing = Product::query()->where('sku', $row['sku'])->first();
                if ($existing !== null) {
                    $this->warn("SKU {$row['sku']} already exists — updating metadata only.");

                    $product = $existing;
                    $product->description = $row['description'];
                    $product->main_type = $row['main_type'];
                    $product->type = $row['type'];
                    $product->department = $row['department'];
                    $product->product_line = $row['product_line'];
                    $product->franchise = $row['franchise'];
                    $product->vendor = 'Dspiae';
                    $product->manufacturer = 'Dspiae';
                    $product->barcode = null;
                    $product->available_qty = $row['available'];
                    $product->published_on_shopify = true;
                    $product->preferred_description_source = 'other';
                    $product->save();
                } else {
                    $product = $create->create([
                        'sku' => $row['sku'],
                        'barcode' => null,
                        'description' => $row['description'],
                        'main_type' => $row['main_type'],
                        'type' => $row['type'],
                        'department' => $row['department'],
                        'manufacturer' => 'Dspiae',
                        'franchise' => $row['franchise'],
                        'product_line' => $row['product_line'],
                        'vendor' => 'Dspiae',
                        'available' => $row['available'],
                    ]);
                    $product->published_on_shopify = true;
                    $product->preferred_description_source = 'other';
                    $product->save();
                }

                $sellingPrices->upsertForProductUuid((string) $product->uuid, $row['price']);
                $externalContents->upsertForProduct(
                    (int) $product->id,
                    'other',
                    null,
                    $row['html'],
                    null,
                );

                $this->info("ERP product {$row['sku']} @ \${$row['price']} CAD (available {$row['available']}).");
            }
        });

        if ($skipShopify) {
            $this->comment('Skipped Shopify push (--skip-shopify).');

            return self::SUCCESS;
        }

        $pushSkus = array_column($sets, 'sku');
        foreach ($pushSkus as $sku) {
            Product::query()->where('sku', $sku)->update(['handle' => null]);
        }

        $this->info('Pushing set SKUs to Shopify: '.implode(', ', $pushSkus));
        $results = $shopifyPush->push($pushSkus);
        foreach ($results as $result) {
            $this->line(sprintf(
                '  %s: %s (%s) %s',
                $result['sku'],
                $result['action'],
                $result['shopify_gid'],
                $result['action'] === 'error' ? $result['tags'] : '',
            ));

            if ($result['action'] === 'error') {
                continue;
            }

            $handle = DB::table('shopify_product_variants as spv')
                ->join('shopify_products as sp', 'sp.gid', '=', 'spv.product_gid')
                ->where('spv.sku', $result['sku'])
                ->value('sp.handle');
            if (is_string($handle) && trim($handle) !== '') {
                Product::query()->where('sku', $result['sku'])->update(['handle' => trim($handle)]);
            }
        }

        return self::SUCCESS;
    }

    private function markerSetBodyHtml(): string
    {
        return <<<'HTML'
<p><strong>Four official Racing Miku colors in one soft-tip set</strong>—line, shade, and pop details without opening a single paint bottle.</p>
<p>Bring the <strong>Racing Miku</strong> palette to your build in one shot. This set bundles all four <strong>Dspiae soft-tip markers</strong> from the collab—<strong>Red</strong>, <strong>Coral Orange</strong>, <strong>Green</strong>, and <strong>Midnight Blue</strong>—matched to the same hues as the airbrush line, so your panel lines and touch-ups agree with your paint work.</p>
<p>Soft tips mean smooth, controlled strokes on raised edges, stickers, and small color blocks. No thinning, no cleanup ritual—just cap off, mark up, and keep moving.</p>
<p><strong>What’s in the box</strong> (one of each): MK-13 Red · MK-14 Coral Orange · MK-15 Green · MK-16 Midnight Blue</p>
HTML;
    }

    private function paintSetBodyHtml(): string
    {
        return <<<'HTML'
<p><strong>The full Racing Miku airbrush quartet</strong>—pre-thinned, bottle-ready, built to spray the livery without the guesswork.</p>
<p>This set includes <strong>Red</strong>, <strong>Coral Orange</strong>, <strong>Green</strong>, and <strong>Midnight Blue</strong>. Each bottle is <strong>pre-thinned for airbrush use</strong> (not pre-mixed). Load, spray, and stack the same tones Dspiae designed for the Miku collab—from bold panels to deep midnight shadows.</p>
<p>Four 10&nbsp;ml bottles. Four iconic hues. One livery story on the shelf.</p>
<p><strong>What’s in the box</strong> (one of each): XG-108 Red · XG-205 Coral Orange · XG-307 Green · XG-409 Midnight Blue</p>
<p>Shake well. Test on scrap. Then make it loud.</p>
HTML;
    }
}
