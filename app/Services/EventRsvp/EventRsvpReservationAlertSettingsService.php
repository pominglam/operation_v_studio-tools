<?php

declare(strict_types=1);

namespace App\Services\EventRsvp;

use App\DAL\RuntimeSettings\RuntimeSettingRepository;

final class EventRsvpReservationAlertSettingsService
{
    public const string EMAILS_KEY = 'event_rsvp.reservation_alert_emails';

    public const string ENABLED_KEY = 'event_rsvp.reservation_alert_enabled';

    public function __construct(
        private readonly RuntimeSettingRepository $settings,
    ) {}

    /**
     * @return array{enabled: bool, notify_emails: array<int, string>}
     */
    public function get(): array
    {
        return [
            'enabled' => $this->readEnabled(),
            'notify_emails' => $this->readEmails(),
        ];
    }

    /**
     * @param  array<int, string>  $emails
     * @return array{enabled: bool, notify_emails: array<int, string>}
     */
    public function save(bool $enabled, array $emails): array
    {
        $this->settings->putString(self::ENABLED_KEY, $enabled ? 'true' : 'false');
        $normalized = $this->normalizeEmails($emails);
        $this->settings->putString(self::EMAILS_KEY, json_encode($normalized, JSON_THROW_ON_ERROR));

        return $this->get();
    }

    /** @return array<int, string> */
    public function readEmails(): array
    {
        $raw = $this->settings->getString(self::EMAILS_KEY);
        if (! is_string($raw) || trim($raw) === '') {
            return [];
        }

        $decoded = json_decode($raw, true);
        if (! is_array($decoded)) {
            return $this->normalizeEmails(preg_split('/\R/u', $raw) ?: []);
        }

        return $this->normalizeEmails($decoded);
    }

    public function notificationsEnabled(): bool
    {
        return $this->readEnabled();
    }

    private function readEnabled(): bool
    {
        $raw = $this->settings->getString(self::ENABLED_KEY);
        if (! is_string($raw) || trim($raw) === '') {
            return true;
        }

        return in_array(strtolower(trim($raw)), ['1', 'true', 'yes', 'on'], true);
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
