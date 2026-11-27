<?php

declare(strict_types=1);

use App\Models\Product;
use App\Models\StorePreorder;
use App\Support\StorePreorders\StorePreorderStatus;
use Illuminate\Support\Str;

it('scopes reconcile zeros by canonical taxonomy and omits preorder-only rows', function (): void {
    $scanned = Product::query()->create([
        'uuid' => (string) Str::uuid(),
        'sku' => 'RECON-SCAN-1',
        'barcode' => '9000000000001',
        'description' => 'Scanned HG kit',
        'department' => 'model kits',
        'grade' => 'HG',
        'product_line' => 'Gunpla',
        'available_qty' => 2,
    ]);

    $retailUnscanned = Product::query()->create([
        'uuid' => (string) Str::uuid(),
        'sku' => 'RECON-RETAIL-1',
        'barcode' => '9000000000002',
        'description' => 'Unscanned retail HG',
        'department' => 'model kits',
        'grade' => 'HG',
        'product_line' => 'Gunpla',
        'available_qty' => 4,
    ]);

    $legacyTypeOnly = Product::query()->create([
        'uuid' => (string) Str::uuid(),
        'sku' => 'RECON-LEGACY-TYPE-1',
        'barcode' => '9000000000005',
        'description' => 'Legacy type HG without canonical taxonomy',
        'type' => 'HG',
        'available_qty' => 9,
    ]);

    $openPreorder = Product::query()->create([
        'uuid' => (string) Str::uuid(),
        'sku' => 'RECON-PO-OPEN-1',
        'barcode' => '9000000000003',
        'description' => 'Open store preorder HG',
        'department' => 'model kits',
        'grade' => 'HG',
        'product_line' => 'Gunpla',
        'available_qty' => 7,
    ]);
    StorePreorder::query()->create([
        'uuid' => (string) Str::uuid(),
        'product_id' => $openPreorder->id,
        'plamod_sku' => 'RECON-PO-OPEN-1',
        'status' => StorePreorderStatus::OPEN,
        'deposit_percent' => '20.00',
        'opened_at' => now(),
    ]);

    $closedShell = Product::query()->create([
        'uuid' => (string) Str::uuid(),
        'sku' => 'RECON-PO-SHELL-1',
        'barcode' => '9000000000004',
        'description' => 'Closed never-received preorder shell',
        'department' => 'model kits',
        'grade' => 'HG',
        'product_line' => 'Gunpla',
        'available_qty' => 3,
    ]);
    StorePreorder::query()->create([
        'uuid' => (string) Str::uuid(),
        'product_id' => $closedShell->id,
        'plamod_sku' => 'RECON-PO-SHELL-1',
        'status' => StorePreorderStatus::CLOSED,
        'deposit_percent' => '20.00',
        'opened_at' => now()->subDays(10),
        'closed_at' => now()->subDay(),
    ]);

    $create = $this->postJson('/api/v1/inventory-check/employee/sessions', [
        'name' => 'Reconcile canonical taxonomy',
    ])->assertStatus(201);
    $sessionId = (string) ($create->json('data.session.id') ?? '');
    expect($sessionId)->not->toBe('');

    $this->postJson("/api/v1/inventory-check/employee/sessions/{$sessionId}/scan", [
        'barcode' => '9000000000001',
    ])->assertOk();

    $preview = $this->getJson("/api/v1/inventory-check/{$sessionId}/reconcile-preview")
        ->assertOk()
        ->json('data');

    $skus = collect($preview['candidates'] ?? [])->pluck('sku')->all();
    $scopes = $preview['scopes'] ?? $preview['types'] ?? [];

    expect($scopes)->toContain('High Grade')
        ->and($skus)->toContain('RECON-RETAIL-1')
        ->and($skus)->not->toContain('RECON-SCAN-1')
        ->and($skus)->not->toContain('RECON-LEGACY-TYPE-1')
        ->and($skus)->not->toContain('RECON-PO-OPEN-1')
        ->and($skus)->not->toContain('RECON-PO-SHELL-1')
        ->and((int) ($preview['candidate_count'] ?? 0))->toBe(1)
        ->and((int) ($preview['candidate_units'] ?? 0))->toBe(4)
        ->and($preview['candidates'][0]['taxonomy_label'] ?? null)->toBe('High Grade');

    unset($scanned, $retailUnscanned, $legacyTypeOnly);
});
