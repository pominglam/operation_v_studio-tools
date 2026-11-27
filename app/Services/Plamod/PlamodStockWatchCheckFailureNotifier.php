<?php

declare(strict_types=1);

namespace App\Services\Plamod;

use App\DAL\RuntimeSettings\RuntimeSettingRepository;
use App\DTOs\Plamod\PlamodStockWatchCheckResult;
use App\Services\System\SystemAdminNotifyService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

final class PlamodStockWatchCheckFailureNotifier
{
    public const string LAST_SENT_KEY = 'plamod_watch.check_failure_last_notified_at';

    /** At most one admin failure email every 3 days while checks keep failing. */
    private const int COOLDOWN_DAYS = 3;

    public function __construct(
        private readonly SystemAdminNotifyService $adminNotify,
        private readonly RuntimeSettingRepository $settings,
    ) {}

    public function notifyIfNeeded(PlamodStockWatchCheckResult $result): void
    {
        if (! $this->isFailure($result)) {
            return;
        }

        if (! $this->cooldownElapsed()) {
            Log::info('plamod_watch.instock_check_failure_notify_skipped_cooldown', [
                'checked' => $result->checked,
                'skipped' => $result->skipped,
                'errors' => count($result->errors),
                'last_notified_at' => $this->settings->getString(self::LAST_SENT_KEY),
            ]);

            return;
        }

        $timeoutCount = $this->timeoutErrorCount($result);
        $sample = array_slice($result->errors, 0, 8);
        $sampleLines = [];
        foreach ($sample as $error) {
            $sku = trim((string) ($error['sku'] ?? ''));
            $message = trim((string) ($error['message'] ?? ''));
            $sampleLines[] = ($sku !== '' ? $sku.': ' : '').$message;
        }

        $body = implode("\n", [
            'Plamod stock watch check reported a failure.',
            'You will get at most one of these emails every '.self::COOLDOWN_DAYS.' days while failures continue.',
            '',
            'checked: '.$result->checked,
            'skipped: '.$result->skipped,
            'notified: '.$result->notified,
            'errors: '.count($result->errors),
            'timeout_errors: '.$timeoutCount,
            '',
            'Sample errors:',
            ...($sampleLines === [] ? ['(none)'] : $sampleLines),
            '',
            'Open ERP: /plamod/stock-watch',
            'Configure system emails: /maintenance',
        ]);

        $sent = $this->adminNotify->notify(
            '[Operation V] Plamod stock watch check failed',
            $body,
        );

        if ($sent) {
            $this->markSent();
        }

        Log::warning('plamod_watch.instock_check_failure_notified', [
            'sent' => $sent,
            'checked' => $result->checked,
            'skipped' => $result->skipped,
            'errors' => count($result->errors),
            'timeout_errors' => $timeoutCount,
        ]);
    }

    public function notifyException(\Throwable $exception): void
    {
        if (! $this->cooldownElapsed()) {
            Log::info('plamod_watch.instock_check_exception_notify_skipped_cooldown', [
                'error' => $exception->getMessage(),
                'last_notified_at' => $this->settings->getString(self::LAST_SENT_KEY),
            ]);

            return;
        }

        $body = implode("\n", [
            'Plamod stock watch check threw an exception.',
            'You will get at most one of these emails every '.self::COOLDOWN_DAYS.' days while failures continue.',
            '',
            'error: '.$exception->getMessage(),
            '',
            'Open ERP: /plamod/stock-watch',
            'Configure system emails: /maintenance',
        ]);

        $sent = $this->adminNotify->notify(
            '[Operation V] Plamod stock watch check exception',
            $body,
        );

        if ($sent) {
            $this->markSent();
        }
    }

    private function isFailure(PlamodStockWatchCheckResult $result): bool
    {
        if ($this->timeoutErrorCount($result) > 0) {
            return true;
        }

        foreach ($result->errors as $error) {
            $message = strtolower((string) ($error['message'] ?? ''));
            if (str_contains($message, 'timeout') || str_contains($message, 'watch pdp check failed')) {
                return true;
            }
        }

        return $result->checked === 0
            && $result->skipped > 0
            && $result->errors !== [];
    }

    private function cooldownElapsed(): bool
    {
        $raw = $this->settings->getString(self::LAST_SENT_KEY);
        if (! is_string($raw) || trim($raw) === '') {
            return true;
        }

        try {
            $last = Carbon::parse($raw);
        } catch (\Throwable) {
            return true;
        }

        return $last->lte(Carbon::now()->subDays(self::COOLDOWN_DAYS));
    }

    private function markSent(): void
    {
        $this->settings->putString(self::LAST_SENT_KEY, Carbon::now()->toIso8601String());
    }

    private function timeoutErrorCount(PlamodStockWatchCheckResult $result): int
    {
        $count = 0;
        foreach ($result->errors as $error) {
            if (str_contains(strtolower((string) ($error['message'] ?? '')), 'timeout')) {
                $count++;
            }
        }

        return $count;
    }
}
