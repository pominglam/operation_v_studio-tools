<?php

declare(strict_types=1);

namespace App\Services\Shopify;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

final class ShopifyImageUrlSigner
{
    private const int CLOCK_SKEW_SECONDS = 60;

    /**
     * @return array{expires:int, signature:string}
     */
    public function sign(int $assetId, int $expiresAtUnix): array
    {
        $expiresAtUnix = max(0, $expiresAtUnix);
        $sig = $this->signatureFor($assetId, $expiresAtUnix);

        return [
            'expires' => $expiresAtUnix,
            'signature' => $sig,
        ];
    }

    public function isValid(int $assetId, int $expiresAtUnix, string $signature): bool
    {
        if ($expiresAtUnix <= 0) {
            return false;
        }

        $now = time();
        if ($expiresAtUnix < ($now - self::CLOCK_SKEW_SECONDS)) {
            return false;
        }

        $expected = $this->signatureFor($assetId, $expiresAtUnix);

        return hash_equals($expected, $signature);
    }

    public function publicTokenFor(int $assetId): string
    {
        $payload = $this->urlToken(Crypt::encryptString((string) $assetId));
        $mac = hash_hmac('sha256', $payload, $this->secret());

        return $mac.'-'.$payload;
    }

    public function assetIdFromPublicToken(string $token): ?int
    {
        try {
            if (strlen($token) <= 65 || $token[64] !== '-') {
                return null;
            }

            $mac = substr($token, 0, 64);
            $payload = substr($token, 65);
            $expectedMac = hash_hmac('sha256', $payload, $this->secret());
            if (! ctype_xdigit($mac) || ! hash_equals($expectedMac, $mac)) {
                return null;
            }

            $padding = (4 - strlen($payload) % 4) % 4;
            $encrypted = base64_decode(strtr($payload.str_repeat('=', $padding), '-_', '+/'), true);
            if (! is_string($encrypted) || $this->urlToken($encrypted) !== $payload) {
                return null;
            }

            $decrypted = Crypt::decryptString($encrypted);
            if (! ctype_digit($decrypted) || (int) $decrypted <= 0) {
                return null;
            }

            return (int) $decrypted;
        } catch (\Throwable) {
            return null;
        }
    }

    private function urlToken(string $encrypted): string
    {
        return rtrim(strtr(base64_encode($encrypted), '+/', '-_'), '=');
    }

    private function signatureFor(int $assetId, int $expiresAtUnix): string
    {
        return hash_hmac('sha256', $assetId.'|'.$expiresAtUnix, $this->secret());
    }

    private function secret(): string
    {
        $secret = (string) config('app.key', '');
        if (Str::startsWith($secret, 'base64:')) {
            $decoded = base64_decode(substr($secret, 7), true);
            if (is_string($decoded) && $decoded !== '') {
                $secret = $decoded;
            }
        }

        return $secret;
    }
}
