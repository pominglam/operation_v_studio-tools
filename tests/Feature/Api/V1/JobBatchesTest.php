<?php

declare(strict_types=1);

use App\Jobs\PushSelectedProductToShopifyJob;
use App\Models\Product;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

it('lists recent job batches', function (): void {
    DB::table('job_batches')->insert([
        'id' => 'test-batch-1',
        'name' => 'sync_missing_pdp_info',
        'total_jobs' => 10,
        'pending_jobs' => 7,
        'failed_jobs' => 1,
        'failed_job_ids' => '[]',
        'options' => null,
        'cancelled_at' => null,
        'created_at' => 123,
        'finished_at' => null,
    ]);

    $res = $this->getJson('/api/v1/job-batches?limit=5');

    $res->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonPath('data.0.id', 'test-batch-1')
        ->assertJsonPath('data.0.name', 'sync_missing_pdp_info')
        ->assertJsonPath('data.0.total_jobs', 10)
        ->assertJsonPath('data.0.pending_jobs', 7)
        ->assertJsonPath('data.0.failed_jobs', 1);
});

it('retries only the failed products from a push inventory batch', function (): void {
    Bus::fake([], app(\Illuminate\Bus\BatchRepository::class));
    config(['shopify.oauth_scopes' => 'read_products,write_products,write_inventory']);

    $failedUuid = '00000000-0000-0000-0000-000000114201';
    $okUuid = '00000000-0000-0000-0000-000000114202';
    Product::query()->create([
        'uuid' => $failedUuid,
        'sku' => 'PUSH-FAIL-1',
        'description' => 'Failed push',
        'vendor' => 'Plamod',
    ]);
    Product::query()->create([
        'uuid' => $okUuid,
        'sku' => 'PUSH-OK-1',
        'description' => 'Successful push',
        'vendor' => 'Plamod',
    ]);

    $batchId = '00000000-0000-0000-0000-000000114200';
    DB::table('job_batches')->useWritePdo()->insert([
        'id' => $batchId,
        'name' => 'po_workflow_push_inventory',
        'total_jobs' => 2,
        'pending_jobs' => 0,
        'failed_jobs' => 1,
        'failed_job_ids' => '[]',
        'options' => serialize([]),
        'cancelled_at' => null,
        'created_at' => time(),
        'finished_at' => time(),
    ]);
    $now = now();
    DB::table('job_batch_items')->insert([
        [
            'batch_id' => $batchId,
            'product_uuid' => $failedUuid,
            'sku' => 'PUSH-FAIL-1',
            'vendor' => 'Plamod',
            'status' => 'failed',
            'attempts' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ],
        [
            'batch_id' => $batchId,
            'product_uuid' => $okUuid,
            'sku' => 'PUSH-OK-1',
            'vendor' => 'Plamod',
            'status' => 'succeeded',
            'attempts' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ],
    ]);
    Cache::put('po_workflow_push_inventory:'.$batchId, [
        'purchase_order_uuid' => '00000000-0000-0000-0000-000000114299',
        'finalize_status' => 'complete',
        'preview_meta' => ['location_gid' => 'gid://shopify/Location/1'],
    ], now()->addHour());

    $res = $this->postJson("/api/v1/job-batches/{$batchId}/resume");

    $res->assertOk()
        ->assertJsonPath('data.resumed', true)
        ->assertJsonPath('data.queued', 1);

    Bus::assertBatched(function ($batch) use ($failedUuid): bool {
        return $batch->name === 'po_workflow_push_inventory'
            && count($batch->jobs) === 1
            && $batch->jobs[0] instanceof PushSelectedProductToShopifyJob
            && $batch->jobs[0]->productUuid === $failedUuid;
    });
});
