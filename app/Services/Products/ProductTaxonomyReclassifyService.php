<?php

declare(strict_types=1);

namespace App\Services\Products;

use App\DAL\Products\ProductRepository;
use App\DAL\Products\ProductTaxonomyRepository;
use App\Models\ProductTaxonomyResearchRun;
use App\Models\ProductTaxonomyVerification;
use App\Support\Products\AgentTestSkuGuard;
use App\Support\Products\ProductTaxonomyFields;
use Illuminate\Support\Facades\DB;
use Throwable;

final class ProductTaxonomyReclassifyService
{
    private const AUTO_APPROVE_ACTOR = 'taxonomy-auto-approve';

    public function __construct(
        private readonly ProductRepository $products,
        private readonly ProductTaxonomyRepository $taxonomy,
        private readonly ProductTaxonomyDerivationService $derivation,
        private readonly ProductTaxonomyEvidenceEnrichmentService $enrichment,
        private readonly ProductTaxonomyBulkApprovalService $bulkApproval,
    ) {}

    /**
     * @param  array<int, string>  $patterns
     * @return array{queued: int, refreshed: int, created: int, approved: int, skipped: int, failed: int}
     */
    public function reclassifyVerifiedMismatches(
        ?int $researchRunId,
        array $patterns,
        bool $autoApprove = true,
        bool $includeOverridden = false,
    ): array {
        $runId = $researchRunId ?? $this->latestCompletedRunId();
        if ($runId === null) {
            return ['queued' => 0, 'refreshed' => 0, 'created' => 0, 'approved' => 0, 'skipped' => 0, 'failed' => 0];
        }

        $queued = 0;
        $refreshed = 0;
        $created = 0;
        $approved = 0;
        $skipped = 0;
        $failed = 0;

        $statuses = $includeOverridden ? ['verified', 'overridden'] : ['verified'];

        ProductTaxonomyVerification::query()
            ->where('research_run_id', $runId)
            ->whereIn('status', $statuses)
            ->with('product.externalContents')
            ->orderBy('id')
            ->chunkById(100, function ($verifications) use (
                &$queued,
                &$refreshed,
                &$approved,
                &$skipped,
                &$failed,
                $patterns,
                $autoApprove,
                $statuses,
            ): void {
                foreach ($verifications as $verification) {
                    $product = $verification->product;
                    if ($product === null) {
                        $skipped++;

                        continue;
                    }
                    if (AgentTestSkuGuard::isAgentTestSku((string) $product->sku, (string) $product->description)) {
                        $skipped++;

                        continue;
                    }
                    if (! $this->matchesPattern($product, $patterns)) {
                        continue;
                    }

                    $proposal = $this->enrichment->enrich(
                        $product,
                        $this->derivation->derive($product),
                    );
                    $derived = ProductTaxonomyFields::normalize($proposal->values);
                    $applied = ProductTaxonomyFields::fromProduct($product);
                    if (! ProductTaxonomyFields::valuesDiffer($derived, $applied)) {
                        continue;
                    }

                    $queued++;

                    try {
                        DB::transaction(function () use ($verification, $proposal, &$refreshed, $statuses): void {
                            $locked = $this->taxonomy->findVerificationByUuidForUpdate($verification->uuid);
                            if (! in_array($locked->status, $statuses, true)) {
                                return;
                            }

                            $locked->status = 'proposed';
                            $locked->proposed_values_json = $proposal->values;
                            $locked->evidence_json = $proposal->evidence;
                            $locked->overall_confidence = $proposal->overallConfidence;
                            $this->taxonomy->saveVerification($locked);
                            $refreshed++;
                        });

                        if ($autoApprove) {
                            $verification->refresh();
                            if ($this->bulkApproval->tryApprove(
                                $verification,
                                self::AUTO_APPROVE_ACTOR,
                                'Reclassified from verified state using updated taxonomy rules.',
                            )) {
                                $approved++;
                            }
                        }
                    } catch (Throwable) {
                        $failed++;
                    }
                }
            });

        $missing = $this->createMissingVerifications($runId, $patterns, $autoApprove);
        $queued += $missing['created'];
        $created += $missing['created'];
        $approved += $missing['approved'];
        $skipped += $missing['skipped'];
        $failed += $missing['failed'];

        return compact('queued', 'refreshed', 'created', 'approved', 'skipped', 'failed');
    }

    /**
     * @param  array<int, string>  $patterns
     * @return array{created: int, approved: int, skipped: int, failed: int}
     */
    private function createMissingVerifications(int $runId, array $patterns, bool $autoApprove): array
    {
        $run = ProductTaxonomyResearchRun::query()->find($runId);
        if ($run === null) {
            return ['created' => 0, 'approved' => 0, 'skipped' => 0, 'failed' => 0];
        }

        $existingIds = ProductTaxonomyVerification::query()
            ->where('research_run_id', $runId)
            ->pluck('product_id')
            ->flip();
        $created = $approved = $skipped = $failed = 0;

        foreach ($this->products->listAllWithTaxonomySources() as $product) {
            if ($existingIds->has($product->id) || ! $this->matchesPattern($product, $patterns)) {
                continue;
            }
            if (AgentTestSkuGuard::isAgentTestSku((string) $product->sku, (string) $product->description)) {
                $skipped++;

                continue;
            }

            try {
                $proposal = $this->enrichment->enrich($product, $this->derivation->derive($product));
                $verification = $this->taxonomy->createVerification($product, $run, $proposal, 'taxonomy_rule');
                $created++;
                if ($autoApprove && $this->bulkApproval->tryApprove(
                    $verification,
                    self::AUTO_APPROVE_ACTOR,
                    'Added to the latest taxonomy run from an updated deterministic rule.',
                )) {
                    $approved++;
                }
            } catch (Throwable) {
                $failed++;
            }
        }

        $this->addRunCounts($run, $created, $failed);

        return compact('created', 'approved', 'skipped', 'failed');
    }

    private function addRunCounts(ProductTaxonomyResearchRun $run, int $created, int $failed): void
    {
        if ($created === 0 && $failed === 0) {
            return;
        }

        $counts = is_array($run->counts_json) ? $run->counts_json : [];
        $counts['processed'] = (int) ($counts['processed'] ?? 0) + $created + $failed;
        $counts['proposed'] = (int) ($counts['proposed'] ?? 0) + $created;
        $counts['failed'] = (int) ($counts['failed'] ?? 0) + $failed;
        $run->counts_json = $counts;
        $this->taxonomy->saveRun($run);
    }

    private function latestCompletedRunId(): ?int
    {
        $id = \App\Models\ProductTaxonomyResearchRun::query()
            ->whereIn('status', ['completed', 'completed_with_errors'])
            ->latest('id')
            ->value('id');

        return is_numeric($id) ? (int) $id : null;
    }

    /**
     * @param  array<int, string>  $patterns
     */
    private function matchesPattern(\App\Models\Product $product, array $patterns): bool
    {
        $text = mb_strtoupper(implode(' ', array_filter([
            $product->sku,
            $product->description,
            $product->type,
        ], static fn (mixed $value): bool => is_string($value) && trim($value) !== '')));
        $sku = mb_strtoupper(trim((string) $product->sku));
        $type = mb_strtoupper(trim((string) $product->type));

        foreach ($patterns as $pattern) {
            $matched = match ($pattern) {
                'keychain' => preg_match('/\b(?:KEYCHAIN|RUBBER MASCOT|MASCOT KEYCHAIN)\b/', $text) === 1,
                'figures' => str_starts_with($sku, 'CCS') || preg_match('/\bCCS (?:TOYS|EVANGELION)\b/', $text) === 1,
                'dspiae-mp' => $sku === 'MP-05',
                'dspiae-xsc' => str_starts_with($sku, 'XSC-'),
                'racing-miku-nipper' => $sku === 'ST-C2-GSR2026',
                'rg-zaku' => in_array($sku, ['5061595', '5061596'], true),
                'plamax-mari' => $sku === 'GSC01430',
                'approved-finished-figures' => in_array($sku, ['BAS68790', 'BAS73998', 'MGH83803'], true),
                'approved-option-accessories' => in_array($sku, [
                    '5061922',
                    '5064007',
                    '5065716',
                    '5072549',
                    '5066385',
                    '5066693',
                    '5068322',
                    '5059578',
                ], true),
                'cutting-mat-supplies' => in_array(mb_strtolower(trim((string) $product->sku)), [
                    'at-field-cutting-mat-a4',
                    'cutting-mat-grape-purple-a3',
                    'cutting-mat-matcha-green-a3',
                    'cutting-mat-mint-green-a3',
                    'cutting-mat-sakura-pink-a3',
                    'cutting-mat-sky-blue-a3',
                    'cutting-mat-sky-gray-a3',
                    'op-v-cutting-mat-a3',
                ], true),
                'panel-liner' => $type === 'PANEL LINER'
                    || str_contains($text, 'PANEL LINER')
                    || preg_match('/^MP-(?:1\d|2\d)/', $sku) === 1,
                'semantic-final-cleanup' => in_array($sku, ['5065278', 'BAN92600'], true),
                'reusable-workshop-tools' => $this->reusableWorkshopToolSku($sku)
                    || preg_match('/^cutting-mat-/', mb_strtolower(trim((string) $product->sku))) === 1
                    || in_array(mb_strtolower(trim((string) $product->sku)), [
                        'at-field-cutting-mat-a4',
                        'op-v-cutting-mat-a3',
                    ], true),
                'published-department-mismatch' => $this->publishedDepartmentMismatch($product),
                'published-taxonomy-drift' => $this->publishedTaxonomyDrift($product),
                default => false,
            };
            if ($matched) {
                return true;
            }
        }

        return false;
    }

    private function reusableWorkshopToolSku(string $sku): bool
    {
        return in_array($sku, [
            'GHAD-39',
            'MP-01B',
            'MP-01R',
            'MP-02B',
            'MP-02R',
            'MS-40',
            'MS-41',
            'MS-42',
            'MS-43',
            'MS-44',
            'MS-45',
            'MS-46',
            'MS-D2',
            'MS-D4',
            'MS-D15',
            'MS-D20',
            'PT-AB',
            'PT-MPS',
            'TZ-01',
        ], true);
    }

    private function publishedDepartmentMismatch(\App\Models\Product $product): bool
    {
        return $this->publishedFieldMismatch($product, ['department']);
    }

    private function publishedTaxonomyDrift(\App\Models\Product $product): bool
    {
        return $this->publishedFieldMismatch($product, [
            'department',
            'manufacturer',
            'franchise',
            'product_line',
            'subline',
            'grade',
            'series',
            'scale',
            'workshop_shelf',
            'accessory_kind',
        ]);
    }

    /**
     * @param  list<string>  $fields
     */
    private function publishedFieldMismatch(\App\Models\Product $product, array $fields): bool
    {
        if ($product->archived_at !== null || ! $product->published_on_shopify) {
            return false;
        }
        if (AgentTestSkuGuard::isAgentTestSku((string) $product->sku, (string) $product->description)) {
            return false;
        }

        $proposal = $this->enrichment->enrich(
            $product,
            $this->derivation->derive($product),
        );
        $derived = ProductTaxonomyFields::normalize($proposal->values);
        $applied = ProductTaxonomyFields::fromProduct($product);

        foreach ($fields as $field) {
            if (($applied[$field] ?? null) !== ($derived[$field] ?? null)) {
                return true;
            }
        }

        return false;
    }
}
