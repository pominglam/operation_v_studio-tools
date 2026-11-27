<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Shopify\Admin\Write\ShopifyPosBandaiMkDiscountService;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Console\Command;

final class ShopifyPosBandaiMkDiscountCommand extends Command
{
    protected $signature = 'shopify:pos-bandai-mk-discount
        {--tag-only : Tag Bandai model kits + ensure collection; skip discount create}
        {--skip-tag : Do not re-tag products (collection + discount only)}
        {--ends-at=2026-11-25 23:59 : End datetime America/Toronto (Y-m-d H:i); use 23:59 for end of day}
        {--apply : Ensure collection + create secret BXGY mix-and-match code}';

    protected $description = 'Bandai MK mix-and-match (1 full, rest 10% off) via secret BXGY code + pos:bandai-mk collection';

    public function handle(ShopifyPosBandaiMkDiscountService $service): int
    {
        $apply = (bool) $this->option('apply');
        $tagOnly = (bool) $this->option('tag-only');
        $skipTag = (bool) $this->option('skip-tag');

        if (! $apply && ! $tagOnly) {
            $this->error('Pass --apply or --tag-only.');

            return self::FAILURE;
        }

        $tz = new DateTimeZone('America/Toronto');
        $startsAt = new DateTimeImmutable('now', $tz);
        $endsRaw = trim((string) $this->option('ends-at'));
        $endsAt = DateTimeImmutable::createFromFormat('Y-m-d H:i', $endsRaw, $tz);
        if ($endsAt === false) {
            $this->error('Invalid --ends-at. Use Y-m-d H:i (America/Toronto).');

            return self::FAILURE;
        }
        $endsAt = $endsAt->setTime((int) $endsAt->format('H'), (int) $endsAt->format('i'), 59);

        $result = $service->apply(
            startsAt: $startsAt,
            endsAt: $endsAt,
            tagProducts: ! $skipTag,
            ensureCollection: true,
            createDiscount: $apply && ! $tagOnly,
        );

        $this->table(
            ['Metric', 'Value'],
            [
                ['Tagged products', (string) $result['tagged']],
                ['Tag errors', (string) $result['tag_errors']],
                ['Collection GID', (string) ($result['collection_gid'] ?? '')],
                ['Collection created', $result['collection_created'] ? 'yes' : 'no'],
                ['Discount GID', (string) ($result['discount_gid'] ?? '')],
                ['Discount created', $result['discount_created'] ? 'yes' : 'no'],
                ['Discount skipped', (string) ($result['discount_skipped'] ?? '')],
                ['Discount code', (string) ($result['discount_code'] ?? '')],
                ['Starts at', $result['starts_at']],
                ['Ends at', $result['ends_at']],
            ],
        );

        if (is_string($result['discount_code'] ?? null) && $result['discount_code'] !== '') {
            $this->warn('Staff-only code (do not publish): '.$result['discount_code']);
        }

        if (($result['discount_skipped'] ?? null) === 'access_denied_reoauth_write_discounts') {
            $this->warn('Discount create needs write_discounts on the OAuth token.');
            $this->warn('Open: php artisan shopify:oauth:url  → approve, then re-run --apply.');

            return self::FAILURE;
        }

        if ($tagOnly) {
            $this->info('Tags + collection ready. Re-run with --apply after OAuth if discount still missing.');
        }

        return self::SUCCESS;
    }
}
