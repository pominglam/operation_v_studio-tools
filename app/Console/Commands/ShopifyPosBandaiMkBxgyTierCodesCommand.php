<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Shopify\Admin\Write\ShopifyPosBandaiMkBxgyTierCodesService;
use Illuminate\Console\Command;

final class ShopifyPosBandaiMkBxgyTierCodesCommand extends Command
{
    protected $signature = 'shopify:pos-bandai-mk-bxgy-tiers
        {--audit-only : Only audit BF2..BF11 against blackfriday; do not create}';

    protected $description = 'Create/audit POS Bandai BXGY tier codes BF2..BF11 (code = Bandai MK count in cart)';

    public function handle(ShopifyPosBandaiMkBxgyTierCodesService $service): int
    {
        if ((bool) $this->option('audit-only')) {
            $base = $service->loadBaseDiscount();
            if ($base === null) {
                $this->error('Base code blackfriday not found.');

                return self::FAILURE;
            }
            $audit = $service->auditTiersAgainstBase($base);
            $this->printAudit($audit);

            return $this->auditFailed($audit) ? self::FAILURE : self::SUCCESS;
        }

        $result = $service->ensureTierCodesAndAudit();
        if (($result['base'] ?? null) === null) {
            $this->error('Base code blackfriday not found.');

            return self::FAILURE;
        }

        $this->info('Base: '.json_encode($result['base']));
        if (($result['deleted_legacy'] ?? []) !== []) {
            $this->table(
                ['Legacy', 'Deleted', 'Detail'],
                array_map(
                    static fn (array $row): array => [
                        $row['code'],
                        $row['deleted'] ? 'yes' : 'no',
                        $row['error'] ?? $row['gid'],
                    ],
                    $result['deleted_legacy'],
                ),
            );
        }
        $this->table(
            ['Code', 'Kits', 'Get', 'Result'],
            [
                ...array_map(
                    static fn (array $row): array => [
                        $row['code'],
                        (string) $row['kit_count'],
                        (string) $row['get_qty'],
                        'created '.$row['gid'],
                    ],
                    $result['created'],
                ),
                ...array_map(
                    static fn (array $row): array => [
                        $row['code'],
                        (string) $row['kit_count'],
                        (string) $row['get_qty'],
                        'skipped: '.$row['reason'],
                    ],
                    $result['skipped'],
                ),
                ...array_map(
                    static fn (array $row): array => [
                        $row['code'],
                        (string) $row['kit_count'],
                        (string) $row['get_qty'],
                        'FAILED: '.$row['error'],
                    ],
                    $result['failed'],
                ),
            ],
        );
        $this->printAudit($result['audit']);

        if ($result['failed'] !== []) {
            return self::FAILURE;
        }

        return $this->auditFailed($result['audit']) ? self::FAILURE : self::SUCCESS;
    }

    /**
     * @param  list<array{code: string, kit_count: int, get_qty: int, ok: bool, diffs: list<string>}>  $audit
     */
    private function printAudit(array $audit): void
    {
        $this->table(
            ['Code', 'Kits', 'Get', 'OK', 'Diffs'],
            array_map(
                static fn (array $row): array => [
                    $row['code'],
                    (string) $row['kit_count'],
                    (string) $row['get_qty'],
                    $row['ok'] ? 'yes' : 'no',
                    $row['diffs'] === [] ? '' : implode('; ', $row['diffs']),
                ],
                $audit,
            ),
        );
    }

    /**
     * @param  list<array{ok: bool}>  $audit
     */
    private function auditFailed(array $audit): bool
    {
        foreach ($audit as $row) {
            if (! ($row['ok'] ?? false)) {
                return true;
            }
        }

        return false;
    }
}
