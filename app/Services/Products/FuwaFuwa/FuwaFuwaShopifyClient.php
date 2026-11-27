<?php

declare(strict_types=1);

namespace App\Services\Products\FuwaFuwa;

use Symfony\Component\Process\Process;

/**
 * CLI curl fetches for fuwafuwaland.ca. Cloudflare often 429s PHP TLS fingerprints
 * while system curl still succeeds (same approach as store-preorder Shopify crawler).
 */
final class FuwaFuwaShopifyClient
{
    public const string BASE_URL = 'https://fuwafuwaland.ca';

    /**
     * @return array{status: int, body: string}
     */
    public function get(string $url, int $timeoutSeconds = 20): array
    {
        $process = new Process([
            'curl',
            '-sS',
            '-L',
            '-m',
            (string) max(5, $timeoutSeconds),
            '-H',
            'Accept: application/json, text/plain, */*',
            '-w',
            "\n__HTTP_STATUS__:%{http_code}",
            $url,
        ]);
        $process->setTimeout($timeoutSeconds + 5);
        $process->run();

        if (! $process->isSuccessful()) {
            throw new \RuntimeException(trim($process->getErrorOutput().' '.$process->getOutput()) ?: 'curl failed');
        }

        $output = $process->getOutput();
        if (! preg_match('/\n__HTTP_STATUS__:(\d+)\s*$/', $output, $matches)) {
            throw new \RuntimeException('curl response missing status.');
        }

        return [
            'status' => (int) $matches[1],
            'body' => (string) preg_replace('/\n__HTTP_STATUS__:\d+\s*$/', '', $output),
        ];
    }

    /**
     * @return array{status: int, body: string, content_type: string|null}
     */
    public function getBinary(string $url, string $referer, int $timeoutSeconds = 30): array
    {
        $process = new Process([
            'curl',
            '-sS',
            '-L',
            '-m',
            (string) max(5, $timeoutSeconds),
            '-H',
            'Accept: image/*,*/*',
            '-H',
            'Referer: '.$referer,
            '-D',
            '-',
            '-o',
            '-',
            $url,
        ]);
        $process->setTimeout($timeoutSeconds + 5);
        $process->run();

        if (! $process->isSuccessful()) {
            throw new \RuntimeException(trim($process->getErrorOutput()) ?: 'curl image failed');
        }

        $raw = $process->getOutput();
        $headerEnd = strpos($raw, "\r\n\r\n");
        if ($headerEnd === false) {
            $headerEnd = strpos($raw, "\n\n");
        }
        if ($headerEnd === false) {
            return ['status' => 0, 'body' => '', 'content_type' => null];
        }

        $headers = substr($raw, 0, $headerEnd);
        $body = substr($raw, $headerEnd + (str_contains($headers, "\r\n") ? 4 : 2));
        $status = 0;
        if (preg_match('/HTTP\/\d(?:\.\d)?\s+(\d+)/i', $headers, $m)) {
            $status = (int) $m[1];
        }
        $contentType = null;
        if (preg_match('/^Content-Type:\s*([^\r\n;]+)/im', $headers, $m)) {
            $contentType = trim($m[1]);
        }

        return [
            'status' => $status,
            'body' => is_string($body) ? $body : '',
            'content_type' => $contentType,
        ];
    }
}
