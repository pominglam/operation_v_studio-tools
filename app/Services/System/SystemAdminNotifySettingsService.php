<?php

declare(strict_types=1);

namespace App\Services\System;

use App\DAL\RuntimeSettings\RuntimeSettingRepository;

final class SystemAdminNotifySettingsService
{
    public const string EMAILS_KEY = 'system.admin_notify_emails';

    public const string DEFAULT_EMAIL = 'poming.lam@gmail.com';

    public function __construct(
        private readonly RuntimeSettingRepository $settings,
    ) {}

    /**
     * @return array{notify_emails: array<int, string>}
     */
    public function get(): array
    {
        $this->ensureSeeded();

        return [
            'notify_emails' => $this->readEmails(),
        ];
    }

    /**
     * @param  array<int, string>  $emails
     * @return array{notify_emails: array<int, string>}
     */
    public function save(array $emails): array
    {
        $normalized = $this->normalizeEmails($emails);
        $this->settings->putString(self::EMAILS_KEY, json_encode($normalized, JSON_THROW_ON_ERROR));

        return $this->get();
    }

    /** @return array<int, string> */
    public function readEmails(): array
    {
        $this->ensureSeeded();

        $raw = $this->settings->getString(self::EMAILS_KEY);
        if (! is_string($raw) || trim($raw) === '') {
            return [self::DEFAULT_EMAIL];
        }

        $decoded = json_decode($raw, true);
        if (! is_array($decoded)) {
            return $this->normalizeEmails(preg_split('/\R/u', $raw) ?: []);
        }

        $normalized = $this->normalizeEmails($decoded);

        return $normalized === [] ? [self::DEFAULT_EMAIL] : $normalized;
    }

    public function ensureSeeded(): void
    {
        $raw = $this->settings->getString(self::EMAILS_KEY);
        if (is_string($raw) && trim($raw) !== '') {
            return;
        }

        $this->settings->putString(
            self::EMAILS_KEY,
            json_encode([self::DEFAULT_EMAIL], JSON_THROW_ON_ERROR),
        );
    }

    /**
     * @param  array<int, mixed>  $emails
     * @return array<int, string>
     */
    private function normalizeEmails(array $emails): array
    {
        $out = [];
        foreach ($emails as $email) {
            $value = strtolower(trim((string) $email));
            if ($value === '' || ! filter_var($value, FILTER_VALIDATE_EMAIL)) {
                continue;
            }
            $out[$value] = $value;
        }

        return array_values($out);
    }
}
