<?php

declare(strict_types=1);

namespace App\Services\Shopify\Admin\Write;

use App\Contracts\Shopify\ShopifyAdminGraphQlClientInterface;
use App\Exceptions\Shopify\ShopifyGraphQlException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

final class ShopifyBulkMutationRunner
{
    private const int IDLE_WAIT_SECONDS = 1800;

    private const int POLL_SECONDS = 3;

    private const int MAX_RUN_SECONDS = 7200;

    public function __construct(
        private readonly ShopifyAdminGraphQlClientInterface $client,
    ) {}

    /**
     * @param  callable(int, string): void|null  $onProgress
     * @return array{id: string, status: string, lines: list<array<string, mixed>>, error: string|null}
     */
    public function run(string $mutation, string $jsonl, int $lineCount, ?callable $onProgress = null): array
    {
        $this->waitUntilIdle();
        $stagedPath = $this->uploadJsonl($jsonl);
        $operationId = $this->start($mutation, $stagedPath);
        $operation = $this->poll($operationId, $lineCount, $onProgress);
        $status = (string) ($operation['status'] ?? '');
        $url = $this->resultUrl($operation);
        $lines = $url !== null ? $this->downloadLines($url) : [];
        $error = $status === 'COMPLETED' ? null : $this->operationError($operation);

        return [
            'id' => $operationId,
            'status' => $status,
            'lines' => $lines,
            'error' => $error,
        ];
    }

    private function waitUntilIdle(): void
    {
        $deadline = time() + self::IDLE_WAIT_SECONDS;
        while (time() < $deadline) {
            $current = $this->currentMutation();
            $status = is_string($current['status'] ?? null) ? $current['status'] : '';
            if ($current === null || ! in_array($status, ['CREATED', 'RUNNING', 'CANCELING'], true)) {
                return;
            }
            sleep(self::POLL_SECONDS);
        }

        throw new ShopifyGraphQlException('Another Shopify bulk operation is still running.');
    }

    private function uploadJsonl(string $jsonl): string
    {
        $response = $this->client->query($this->stagedUploadMutation(), [
            'input' => [[
                'resource' => 'BULK_MUTATION_VARIABLES',
                'filename' => 'po-push.jsonl',
                'mimeType' => 'text/jsonl',
                'httpMethod' => 'POST',
            ]],
        ]);
        $target = $response['data']['stagedUploadsCreate']['stagedTargets'][0] ?? null;
        if (! is_array($target)) {
            throw new ShopifyGraphQlException($this->userErrorMessage(
                $response['data']['stagedUploadsCreate']['userErrors'] ?? [],
                'Shopify staged upload did not return a target.',
            ));
        }

        /** @var list<array{name?: mixed, value?: mixed}> $parameters */
        $parameters = is_array($target['parameters'] ?? null) ? $target['parameters'] : [];
        $url = is_string($target['url'] ?? null) ? $target['url'] : '';
        $key = '';
        $multipart = [];
        foreach ($parameters as $parameter) {
            $name = is_string($parameter['name'] ?? null) ? $parameter['name'] : '';
            $value = is_string($parameter['value'] ?? null) ? $parameter['value'] : '';
            if ($name === '' || $value === '') {
                continue;
            }
            if ($name === 'key') {
                $key = $value;
            }
            $multipart[] = ['name' => $name, 'contents' => $value];
        }
        $multipart[] = [
            'name' => 'file',
            'contents' => $jsonl,
            'filename' => 'po-push.jsonl',
        ];

        $upload = Http::timeout(120)->send('POST', $url, ['multipart' => $multipart]);
        if (! $upload->successful()) {
            throw new ShopifyGraphQlException('Shopify bulk variable upload failed (HTTP '.$upload->status().').');
        }
        if ($key === '') {
            throw new ShopifyGraphQlException('Shopify staged upload did not return a file key.');
        }

        return $key;
    }

    private function start(string $mutation, string $stagedPath): string
    {
        $response = $this->client->query($this->runMutation(), [
            'mutation' => $mutation,
            'stagedUploadPath' => $stagedPath,
            'groupObjects' => false,
        ]);
        $payload = is_array($response['data']['bulkOperationRunMutation'] ?? null)
            ? $response['data']['bulkOperationRunMutation']
            : [];
        $operation = is_array($payload['bulkOperation'] ?? null) ? $payload['bulkOperation'] : null;
        $id = is_string($operation['id'] ?? null) ? $operation['id'] : '';
        if ($id === '') {
            throw new ShopifyGraphQlException($this->userErrorMessage(
                $payload['userErrors'] ?? [],
                'Shopify bulk mutation did not start.',
            ));
        }

        Log::channel('shopify')->info('shopify.write.bulk_mutation.start', ['id' => $id]);

        return $id;
    }

    /**
     * @param  callable(int, string): void|null  $onProgress
     * @return array<string, mixed>
     */
    private function poll(string $operationId, int $lineCount, ?callable $onProgress): array
    {
        $deadline = time() + self::MAX_RUN_SECONDS;
        while (time() < $deadline) {
            $operation = $this->findOperation($operationId);
            $status = is_string($operation['status'] ?? null) ? $operation['status'] : '';
            $processed = (int) ($operation['objectCount'] ?? 0);
            if ($onProgress !== null && $lineCount > 0) {
                $onProgress(min($lineCount, $processed), $status);
            }
            if (in_array($status, ['COMPLETED', 'FAILED', 'CANCELED', 'EXPIRED'], true)) {
                return $operation;
            }
            sleep(self::POLL_SECONDS);
        }

        throw new ShopifyGraphQlException('Shopify bulk mutation timed out.');
    }

    /**
     * @return array<string, mixed>|null
     */
    private function currentMutation(): ?array
    {
        $response = $this->client->query($this->currentOperationQuery());
        $current = $response['data']['currentBulkOperation'] ?? null;

        return is_array($current) ? $current : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function findOperation(string $operationId): array
    {
        $response = $this->client->query($this->operationQuery(), ['id' => $operationId]);
        $node = $response['data']['node'] ?? null;
        if (! is_array($node)) {
            throw new ShopifyGraphQlException('Shopify bulk mutation disappeared.');
        }

        return $node;
    }

    /**
     * @param  array<string, mixed>  $operation
     */
    private function resultUrl(array $operation): ?string
    {
        $status = (string) ($operation['status'] ?? '');
        $url = $status === 'COMPLETED' ? ($operation['url'] ?? null) : ($operation['partialDataUrl'] ?? null);

        return is_string($url) && trim($url) !== '' ? $url : null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function downloadLines(string $url): array
    {
        $response = Http::timeout(120)->get($url);
        if (! $response->successful()) {
            throw new ShopifyGraphQlException('Shopify bulk result download failed (HTTP '.$response->status().').');
        }

        $lines = [];
        foreach (preg_split("/\r\n|\n|\r/", $response->body()) ?: [] as $row) {
            if (! is_string($row) || trim($row) === '') {
                continue;
            }
            $decoded = json_decode($row, true);
            if (is_array($decoded)) {
                $lines[] = $decoded;
            }
        }

        return $lines;
    }

    /**
     * @param  array<string, mixed>  $operation
     */
    private function operationError(array $operation): string
    {
        $code = is_string($operation['errorCode'] ?? null) ? $operation['errorCode'] : '';

        return $code !== '' ? 'Shopify bulk mutation failed ('.$code.').' : 'Shopify bulk mutation failed.';
    }

    private function userErrorMessage(mixed $userErrors, string $fallback): string
    {
        if (! is_array($userErrors)) {
            return $fallback;
        }
        $messages = [];
        foreach ($userErrors as $error) {
            $message = is_array($error) && is_string($error['message'] ?? null) ? trim($error['message']) : '';
            if ($message !== '') {
                $messages[] = $message;
            }
        }

        return $messages !== [] ? implode('; ', $messages) : $fallback;
    }

    private function stagedUploadMutation(): string
    {
        return <<<'GQL'
        mutation stagedUploadsCreate($input: [StagedUploadInput!]!) {
            stagedUploadsCreate(input: $input) {
                stagedTargets { url parameters { name value } }
                userErrors { field message }
            }
        }
        GQL;
    }

    private function runMutation(): string
    {
        return <<<'GQL'
        mutation bulkOperationRunMutation($mutation: String!, $stagedUploadPath: String!, $groupObjects: Boolean!) {
            bulkOperationRunMutation(mutation: $mutation, stagedUploadPath: $stagedUploadPath, groupObjects: $groupObjects) {
                bulkOperation { id status }
                userErrors { field message }
            }
        }
        GQL;
    }

    private function currentOperationQuery(): string
    {
        return <<<'GQL'
        query { currentBulkOperation(type: MUTATION) { id status errorCode } }
        GQL;
    }

    private function operationQuery(): string
    {
        return <<<'GQL'
        query bulkOperationNode($id: ID!) {
            node(id: $id) {
                ... on BulkOperation { id status errorCode objectCount url partialDataUrl }
            }
        }
        GQL;
    }
}
