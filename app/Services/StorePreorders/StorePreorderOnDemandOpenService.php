<?php

declare(strict_types=1);

namespace App\Services\StorePreorders;

use App\DAL\StorePreorders\StorePreorderRepository;
use App\DTOs\StorePreorders\StorePreorderOpenResult;
use App\Models\PlamodInstockItem;
use App\Models\Product;
use App\Models\StorePreorder;
use App\Services\StorePreorders\Exceptions\StorePreorderOpenException;
use App\Support\StorePreorders\StorePreorderCloseMode;
use App\Support\StorePreorders\StorePreorderStatus;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class StorePreorderOnDemandOpenService
{
    public function __construct(
        private readonly StorePreorderRepository $offers,
        private readonly StorePreorderProductEnsureService $products,
        private readonly StorePreorderOpenPublishService $publish,
    ) {}

    /**
     * @param  array<int, array{sku: string, deposit_percent: string, cap_qty: int|null, selling_price: string|null}>  $items
     */
    public function open(array $items): StorePreorderOpenResult
    {
        $items = $this->normalizeItems($items);
        if ($items === []) {
            throw new StorePreorderOpenException('Select at least one New on PLAMOD SKU.');
        }

        $result = DB::transaction(function () use ($items): StorePreorderOpenResult {
            $skus = array_column($items, 'sku');
            $instockBySku = PlamodInstockItem::query()
                ->whereIn('sku', $skus)
                ->get()
                ->keyBy(static fn (PlamodInstockItem $row): string => trim((string) $row->sku));
            $this->assertAllSkusPresent($skus, $instockBySku);

            return $this->openRows($items, $instockBySku);
        });

        return $this->publish->afterOpen($result);
    }

    /**
     * @param  array<int, array{sku: string, deposit_percent: string, cap_qty: int, selling_price: string|null}>  $items
     * @param  \Illuminate\Support\Collection<string, PlamodInstockItem>  $instockBySku
     */
    private function openRows(array $items, $instockBySku): StorePreorderOpenResult
    {
        $opened = 0;
        $reopened = 0;
        $skippedOpen = 0;
        $productsCreated = 0;
        $offers = collect();

        foreach ($items as $item) {
            /** @var PlamodInstockItem $instock */
            $instock = $instockBySku->get($item['sku']);
            $result = $this->openOne($instock, $item);
            if ($result['skipped']) {
                $skippedOpen++;

                continue;
            }
            $offers->push($result['offer']);
            $productsCreated += $result['created'] ? 1 : 0;
            $result['reopened'] ? $reopened++ : $opened++;
        }

        return new StorePreorderOpenResult($offers, $opened, $reopened, $skippedOpen, $productsCreated);
    }

    /**
     * @param  array{sku: string, deposit_percent: string, cap_qty: int, selling_price: string|null}  $item
     * @return array{offer: StorePreorder, created: bool, reopened: bool, skipped: bool}
     */
    private function openOne(PlamodInstockItem $instock, array $item): array
    {
        $sku = trim((string) $instock->sku);
        $existing = $this->offers->findByPlamodSku($sku);
        if ($existing instanceof StorePreorder && $existing->isOpen()) {
            return ['offer' => $existing, 'created' => false, 'reopened' => false, 'skipped' => true];
        }

        $ensured = $this->products->ensureFromInstock($instock, $item['selling_price']);
        $this->markReadyForStorefront($ensured['product']);
        $payload = [
            'product_id' => $ensured['product']->id,
            'plamod_sku' => $sku,
            'status' => StorePreorderStatus::OPEN,
            'close_mode' => StorePreorderCloseMode::UNTIL_SOLD,
            'deposit_percent' => $item['deposit_percent'],
            'cap_qty' => $item['cap_qty'],
            'selling_price_cad' => $this->products->sellingPriceFromInstock($instock, $item['selling_price']),
            'po_cost_cad' => $this->products->instockCostBasis($instock),
            'window_ends_on' => null,
            'eta_date' => Carbon::now('America/Toronto')->addDays(StorePreorderCloseMode::ON_DEMAND_ETA_DAYS)->toDateString(),
            'on_demand_missing_count' => 0,
            'on_demand_checked_on' => Carbon::now('America/Toronto')->toDateString(),
            'opened_at' => now(),
            'closed_at' => null,
        ];

        return [
            'offer' => $this->offers->create($payload),
            'created' => $ensured['created'],
            'reopened' => $existing instanceof StorePreorder,
            'skipped' => false,
        ];
    }

    /**
     * @param  array<int, array{sku: string, deposit_percent: string, cap_qty: int|null, selling_price: string|null}>  $items
     * @return array<int, array{sku: string, deposit_percent: string, cap_qty: int, selling_price: string|null}>
     */
    private function normalizeItems(array $items): array
    {
        $out = [];
        $seen = [];
        foreach ($items as $item) {
            $sku = trim((string) ($item['sku'] ?? ''));
            if ($sku === '' || isset($seen[$sku])) {
                continue;
            }
            $seen[$sku] = true;
            $out[] = [
                'sku' => $sku,
                'deposit_percent' => $this->normalizeDepositPercent((string) ($item['deposit_percent'] ?? '')),
                'cap_qty' => $this->normalizeCap($item['cap_qty'] ?? null, $sku),
                'selling_price' => $this->nullableTrim($item['selling_price'] ?? null),
            ];
        }

        return $out;
    }

    private function normalizeCap(mixed $value, string $sku): int
    {
        if ($value === null || $value === '') {
            throw new StorePreorderOpenException($sku.' needs a cap — on-demand offers close when sold out.');
        }
        $cap = (int) $value;
        if ($cap < 1) {
            throw new StorePreorderOpenException($sku.' cap must be at least 1.');
        }

        return $cap;
    }

    private function markReadyForStorefront(Product $product): void
    {
        if ($product->published_on_shopify) {
            return;
        }

        $product->published_on_shopify = true;
        $product->save();
    }

    private function normalizeDepositPercent(string $value): string
    {
        $trimmed = trim($value);
        if ($trimmed === '' || ! is_numeric($trimmed)) {
            throw new StorePreorderOpenException('Deposit percent is required for each kit.');
        }
        $amount = (float) $trimmed;
        if ($amount < 1 || $amount > 100) {
            throw new StorePreorderOpenException('Deposit percent must be between 1 and 100.');
        }

        return number_format($amount, 2, '.', '');
    }

    private function nullableTrim(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    /**
     * @param  array<int, string>  $skus
     * @param  \Illuminate\Support\Collection<string, PlamodInstockItem>  $instockBySku
     */
    private function assertAllSkusPresent(array $skus, $instockBySku): void
    {
        $missing = [];
        foreach ($skus as $sku) {
            if (! $instockBySku->has($sku)) {
                $missing[] = $sku;
            }
        }
        if ($missing === []) {
            return;
        }

        $sample = implode(', ', array_slice($missing, 0, 5));
        $suffix = count($missing) > 5 ? '…' : '';
        throw new StorePreorderOpenException('These SKUs are not on Plamod in-stock: '.$sample.$suffix);
    }
}
