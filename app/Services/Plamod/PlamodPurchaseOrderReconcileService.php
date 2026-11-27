<?php

declare(strict_types=1);

namespace App\Services\Plamod;

use App\DAL\Inventory\InventoryRepository;
use App\DAL\PurchaseOrders\PurchaseOrderRepository;
use App\Models\PurchaseOrder;
use App\Services\Products\Http\PlamodScraper;
use App\Services\PurchaseOrders\Exceptions\PurchaseOrderDeleteException;
use App\Services\PurchaseOrders\PurchaseOrderDeleteService;
use App\Services\PurchaseOrders\PurchaseOrderImportService;
use App\Services\PurchaseOrders\PurchaseOrderUpdateService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;

final class PlamodPurchaseOrderReconcileService
{
    private const string VENDOR = 'Plamod';

    public function __construct(
        private readonly PlamodScraper $scraper,
        private readonly PurchaseOrderRepository $purchaseOrders,
        private readonly InventoryRepository $inventory,
        private readonly PurchaseOrderDeleteService $deleter,
        private readonly PurchaseOrderImportService $importer,
        private readonly PurchaseOrderUpdateService $updater,
    ) {}

    /**
     * @return array{
     *   ok: bool,
     *   error_message?: string,
     *   dry_run: bool,
     *   duration_ms?: int,
     *   plamod_in_progress?: array<int, string>,
     *   plamod_completed?: array<int, string>,
     *   actions: array<int, array<string, mixed>>
     * }
     */
    public function run(bool $dryRun = true): array
    {
        $started = microtime(true);
        $erpRows = $this->loadErpReconcileCandidates();
        $probeIds = $erpRows
            ->pluck('supplier_order_id')
            ->filter(static fn (?string $id): bool => trim((string) $id) !== '')
            ->map(static fn (?string $id): string => trim((string) $id))
            ->values()
            ->all();

        $live = $this->scraper->reconcileRetailerPurchaseOrders($probeIds);
        if (($live['ok'] ?? false) !== true) {
            return [
                'ok' => false,
                'dry_run' => $dryRun,
                'error_message' => (string) ($live['error_message'] ?? 'Plamod scrape failed'),
                'actions' => [],
            ];
        }

        /** @var array<string, array<string, mixed>> $ordersById */
        $ordersById = is_array($live['orders'] ?? null) ? $live['orders'] : [];
        $immutable = $this->immutableSupplierOrderIds();
        $actions = [];

        $plamodListedIds = $this->collectPlamodListedIds($live);
        $erpBySupplierId = $erpRows->keyBy(static fn (PurchaseOrder $po): string => trim((string) $po->supplier_order_id));

        foreach ($erpRows as $po) {
            $supplierId = trim((string) $po->supplier_order_id);
            if ($supplierId === '') {
                continue;
            }
            $liveOrder = $ordersById[$supplierId] ?? null;
            $actions = array_merge($actions, $this->planErpRowActions($po, $supplierId, $liveOrder, $immutable));
        }

        foreach ($plamodListedIds as $supplierId) {
            if ($erpBySupplierId->has($supplierId)) {
                continue;
            }
            $liveOrder = $ordersById[$supplierId] ?? null;
            if ($liveOrder === null || ($liveOrder['state'] ?? '') !== 'ok') {
                continue;
            }
            $actions[] = $this->action('import', $supplierId, null, [
                'subtotal' => $liveOrder['subtotal'] ?? null,
                'qty_ordered' => $liveOrder['qty_ordered'] ?? null,
                'shipping_cost' => $liveOrder['shipping_cost'] ?? null,
            ]);
        }

        if (! $dryRun) {
            $actions = $this->applyActions($actions, $ordersById);
        }

        return [
            'ok' => true,
            'dry_run' => $dryRun,
            'duration_ms' => (int) round((microtime(true) - $started) * 1000),
            'plamod_in_progress' => collect($live['in_progress'] ?? [])->pluck('id')->map(strval(...))->values()->all(),
            'plamod_completed' => collect($live['completed'] ?? [])->pluck('id')->map(strval(...))->values()->all(),
            'actions' => $actions,
        ];
    }

    /**
     * @return Collection<int, PurchaseOrder>
     */
    private function loadErpReconcileCandidates(): Collection
    {
        return PurchaseOrder::query()
            ->where('vendor', self::VENDOR)
            ->whereNotNull('supplier_order_id')
            ->where(static function ($query): void {
                $query->whereNull('received_date')
                    ->orWhereNull('shipping_total');
            })
            ->with('items')
            ->orderByDesc('ordered_date')
            ->get();
    }

    /**
     * @param  array<string, mixed>  $live
     * @return array<int, string>
     */
    private function collectPlamodListedIds(array $live): array
    {
        $ids = [];
        foreach (['in_progress', 'completed'] as $key) {
            foreach ($live[$key] ?? [] as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $id = trim((string) ($row['id'] ?? ''));
                if ($id !== '') {
                    $ids[$id] = $id;
                }
            }
        }

        return array_values($ids);
    }

    /**
     * @param  array<int, string>  $immutable
     * @param  array<string, mixed>|null  $liveOrder
     * @return array<int, array<string, mixed>>
     */
    private function planErpRowActions(
        PurchaseOrder $po,
        string $supplierId,
        ?array $liveOrder,
        array $immutable,
    ): array {
        $state = is_array($liveOrder) ? (string) ($liveOrder['state'] ?? '') : '';
        $isImmutable = in_array($supplierId, $immutable, true);

        if ($liveOrder === null || $state === 'not_found') {
            if ($isImmutable) {
                return [$this->action('skip_immutable_stale', $supplierId, $po, [])];
            }
            if (! $this->canDelete($po)) {
                return [$this->action('skip_stale_blocked', $supplierId, $po, ['reason' => 'received_or_lots'])];
            }

            return [$this->action('delete_stale', $supplierId, $po, [])];
        }

        if ($state !== 'ok') {
            return [$this->action('skip_live_probe_failed', $supplierId, $po, ['live_state' => $state])];
        }

        $actions = [];
        $liveShipping = $this->normalizeMoney($liveOrder['shipping_cost'] ?? null);
        $erpShipping = $this->normalizeMoney($po->shipping_total !== null ? (string) $po->shipping_total : null);
        if ($liveShipping !== null && (float) $liveShipping > 0 && $liveShipping !== $erpShipping) {
            $actions[] = $this->action('update_shipping', $supplierId, $po, [
                'from' => $erpShipping,
                'to' => $liveShipping,
            ]);
        }

        $liveSubtotal = $this->normalizeMoney($liveOrder['subtotal'] ?? null);
        $erpSubtotal = $this->normalizeMoney($po->product_total !== null ? (string) $po->product_total : null);
        $liveQty = isset($liveOrder['qty_ordered']) ? (int) $liveOrder['qty_ordered'] : null;
        $erpQty = (int) $po->items->sum(static fn ($line): int => (int) ($line->qty_ordered ?? 0));

        $drift = ($liveSubtotal !== null && $erpSubtotal !== null && $liveSubtotal !== $erpSubtotal)
            || ($liveQty !== null && $liveQty !== $erpQty);

        if ($drift) {
            if ($isImmutable) {
                $actions[] = $this->action('skip_immutable_drift', $supplierId, $po, [
                    'erp_subtotal' => $erpSubtotal,
                    'live_subtotal' => $liveSubtotal,
                    'erp_qty' => $erpQty,
                    'live_qty' => $liveQty,
                ]);
            } elseif (! $this->canDelete($po)) {
                $actions[] = $this->action('skip_drift_blocked', $supplierId, $po, [
                    'erp_subtotal' => $erpSubtotal,
                    'live_subtotal' => $liveSubtotal,
                    'erp_qty' => $erpQty,
                    'live_qty' => $liveQty,
                ]);
            } else {
                $actions[] = $this->action('reimport', $supplierId, $po, [
                    'erp_subtotal' => $erpSubtotal,
                    'live_subtotal' => $liveSubtotal,
                    'erp_qty' => $erpQty,
                    'live_qty' => $liveQty,
                ]);
            }
        }

        return $actions;
    }

    /**
     * @param  array<int, array<string, mixed>>  $actions
     * @param  array<string, array<string, mixed>>  $ordersById
     * @return array<int, array<string, mixed>>
     */
    private function applyActions(array $actions, array $ordersById): array
    {
        $applied = [];
        foreach ($actions as $row) {
            $type = (string) ($row['type'] ?? '');
            $supplierId = (string) ($row['supplier_order_id'] ?? '');
            $uuid = isset($row['purchase_order_uuid']) ? (string) $row['purchase_order_uuid'] : null;

            try {
                if ($type === 'delete_stale' && $uuid !== null) {
                    $this->deleter->delete($uuid);
                    $row['applied'] = true;
                } elseif ($type === 'reimport' && $uuid !== null) {
                    $this->deleter->delete($uuid);
                    $this->importFromLiveOrder($supplierId, $ordersById[$supplierId] ?? []);
                    $row['applied'] = true;
                } elseif ($type === 'import') {
                    $this->importFromLiveOrder($supplierId, $ordersById[$supplierId] ?? []);
                    $row['applied'] = true;
                } elseif ($type === 'update_shipping' && $uuid !== null) {
                    $to = (string) ($row['detail']['to'] ?? '');
                    $this->updater->update($uuid, ['shipping_total' => $to]);
                    $row['applied'] = true;
                } else {
                    $row['applied'] = false;
                }
            } catch (PurchaseOrderDeleteException $exception) {
                $row['applied'] = false;
                $row['error'] = $exception->getMessage();
            } catch (\Throwable $exception) {
                $row['applied'] = false;
                $row['error'] = $exception->getMessage();
            }

            $applied[] = $row;
        }

        return $applied;
    }

    /**
     * @param  array<string, mixed>  $liveOrder
     */
    private function importFromLiveOrder(string $supplierId, array $liveOrder): void
    {
        $relative = trim((string) ($liveOrder['csv_storage_path'] ?? ''));
        if ($relative === '') {
            throw new \RuntimeException("Missing CSV path for Plamod order {$supplierId}");
        }

        $absolute = storage_path('app/private/'.$relative);
        if (! is_readable($absolute)) {
            throw new \RuntimeException("CSV not readable for Plamod order {$supplierId}: {$absolute}");
        }

        $file = new UploadedFile($absolute, basename($absolute), 'text/csv', null, true);
        $meta = [
            'vendor' => self::VENDOR,
            'supplier_order_id' => $supplierId,
            'shipment_method' => 'air',
        ];

        $orderedDate = trim((string) ($liveOrder['ordered_date'] ?? ''));
        if ($orderedDate !== '') {
            $meta['ordered_date'] = $orderedDate;
        }

        $subtotal = $this->normalizeMoney($liveOrder['subtotal'] ?? null);
        if ($subtotal !== null) {
            $meta['product_total'] = $subtotal;
        }

        $shipping = $this->normalizeMoney($liveOrder['shipping_cost'] ?? null);
        if ($shipping !== null && (float) $shipping > 0) {
            $meta['shipping_total'] = $shipping;
        }

        $this->importer->import($file, $meta);
    }

    private function canDelete(PurchaseOrder $po): bool
    {
        if ($this->purchaseOrders->hasCombinedPayment((int) $po->id)) {
            return false;
        }

        $hasReceived = $po->items->contains(static fn ($line): bool => ((int) ($line->qty_received ?? 0)) > 0);
        if ($hasReceived) {
            return false;
        }

        $itemIds = $po->items->pluck('id')->map(static fn ($id): int => (int) $id)->values()->all();
        if ($itemIds === []) {
            return true;
        }

        return $this->inventory->countLotsForPurchaseOrderItems($itemIds) === 0;
    }

    /**
     * @return array<int, string>
     */
    private function immutableSupplierOrderIds(): array
    {
        /** @var array<int, string> $ids */
        $ids = config('plamod.purchase_order_reconcile.immutable_supplier_order_ids', []);

        return $ids;
    }

    /**
     * @param  array<string, mixed>  $detail
     * @return array<string, mixed>
     */
    private function action(string $type, string $supplierId, ?PurchaseOrder $po, array $detail): array
    {
        return [
            'type' => $type,
            'supplier_order_id' => $supplierId,
            'purchase_order_uuid' => $po !== null ? (string) $po->uuid : null,
            'detail' => $detail,
        ];
    }

    private function normalizeMoney(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim((string) $value);
        if ($trimmed === '' || ! is_numeric($trimmed)) {
            return null;
        }

        return number_format((float) $trimmed, 2, '.', '');
    }
}
