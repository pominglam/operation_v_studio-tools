<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Contracts\Shopify\ShopifyAdminGraphQlClientInterface;
use App\Services\MerchantCenter\MerchantCenterPreconnectService;
use App\Services\Shopify\Admin\GraphQl\ShopifyAdminGraphQlQueries;
use Illuminate\Console\Command;

final class MerchantCenterPreconnectCommand extends Command
{
    protected $signature = 'merchant-center:preconnect {--dry-run : Report Google publication diff only} {--apply : Unpublish/publish Google scope and update Vendor for batch}';

    protected $description = 'Merchant Center pre-connection: Google publication allowlist + public Vendor for approved batch only';

    public function handle(
        MerchantCenterPreconnectService $service,
        ShopifyAdminGraphQlClientInterface $client,
    ): int {
        if ($this->option('apply') && $this->option('dry-run')) {
            $this->error('Use either --dry-run or --apply, not both.');

            return self::FAILURE;
        }

        if (! $this->option('apply') && ! $this->option('dry-run')) {
            $this->error('Pass --dry-run or --apply.');

            return self::FAILURE;
        }

        try {
            if ($this->option('dry-run')) {
                $report = $service->dryRun();
                $this->table(
                    ['Metric', 'Count'],
                    [
                        ['Google publication products (before)', $report['publication_count']],
                        ['Approved batch', $report['batch_count']],
                        ['Batch already on Google pub', $report['already_correct_batch']],
                        ['Non-batch on Google pub', $report['non_batch_count']],
                        ['Batch missing from Google pub', $report['missing_batch_count']],
                    ],
                );

                return self::SUCCESS;
            }

            $result = $service->apply();
            $final = $result['final'];
            $this->info('Google publication cleanup + vendor updates complete.');
            $this->table(
                ['Metric', 'Value'],
                [
                    ['Publication before', $result['publication_before_count']],
                    ['Non-batch removed', $result['non_batch_removed']],
                    ['Batch added', $result['batch_added']],
                    ['Publication after', $result['publication_after_count']],
                    ['Unexpected non-batch after', $final['non_batch_count']],
                    ['Missing batch after', $final['missing_batch_count']],
                    ['Vendor attempted', $result['vendor_attempted']],
                    ['Vendor success', $result['vendor_success']],
                    ['Deposit guard', ($result['deposit_preorder_guard']['pass'] ?? false) ? 'PASS' : 'FAIL'],
                ],
            );

            if ($result['vendor_exceptions'] !== []) {
                foreach ($result['vendor_exceptions'] as $line) {
                    $this->warn($line);
                }
            }

            $this->inspectShopPolicies($client);

            return ($final['publication_count'] === 100
                && $final['non_batch_count'] === 0
                && $final['missing_batch_count'] === 0
                && ($result['deposit_preorder_guard']['pass'] ?? false))
                ? self::SUCCESS
                : self::FAILURE;
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }

    private function inspectShopPolicies(ShopifyAdminGraphQlClientInterface $client): void
    {
        try {
            $response = $client->query(ShopifyAdminGraphQlQueries::SHOP_POLICIES_AND_CONTACT, []);
        } catch (\Throwable $e) {
            $this->warn('Shop policies query skipped: '.$e->getMessage());

            return;
        }

        $shop = is_array($response['data']['shop'] ?? null) ? $response['data']['shop'] : null;
        if ($shop === null) {
            $this->warn('Shop policies query returned no shop payload.');

            return;
        }

        $email = is_string($shop['contactEmail'] ?? null) && trim($shop['contactEmail']) !== ''
            ? trim($shop['contactEmail'])
            : (is_string($shop['email'] ?? null) ? trim($shop['email']) : '');
        $this->line('Shop contact email: '.($email !== '' ? $email : '(none)'));
    }
}
