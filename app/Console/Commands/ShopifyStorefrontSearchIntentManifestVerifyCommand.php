<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use JsonException;

final class ShopifyStorefrontSearchIntentManifestVerifyCommand extends Command
{
    protected $signature = 'shopify:storefront-search-intent-manifest-verify
                            {--theme-path= : Path to ovs-shopify-theme root (default: sibling ../ovs-shopify-theme)}
                            {--fail-on-flagged : Exit failure when any case has regressionReview.status=flagged}';

    protected $description = 'Validate storefront-search-intent.manifest.json (registry + operator-flagged cases).';

    public function handle(): int
    {
        $themeRoot = $this->resolveThemeRoot();
        $manifestPath = $themeRoot.DIRECTORY_SEPARATOR.'docs'.DIRECTORY_SEPARATOR.'storefront-search-intent.manifest.json';

        if (! is_file($manifestPath)) {
            $this->error("Manifest not found: {$manifestPath}");

            return self::FAILURE;
        }

        try {
            /** @var array<string, mixed> $manifest */
            $manifest = json_decode((string) file_get_contents($manifestPath), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            $this->error('Invalid JSON: '.$exception->getMessage());

            return self::FAILURE;
        }

        $errors = [];
        $seenIds = [];

        $this->validateCaseList($manifest['submitCases'] ?? null, 'submitCases', $seenIds, $errors, ['submitQuery', 'expectPathContains']);
        $this->validateCaseList($manifest['collectionHopCases'] ?? null, 'collectionHopCases', $seenIds, $errors, ['submitQuery', 'expectPathContains']);
        $this->validateCaseList($manifest['directNavCases'] ?? null, 'directNavCases', $seenIds, $errors, ['path']);

        if (! is_array($manifest['submitCases'] ?? null) || $manifest['submitCases'] === []) {
            $errors[] = 'submitCases must be a non-empty array.';
        }

        $mobileIds = $manifest['mobileTemplateSubmitCaseIds'] ?? [];
        if (is_array($mobileIds)) {
            foreach ($mobileIds as $mobileId) {
                if (! is_string($mobileId) || $mobileId === '') {
                    continue;
                }
                $found = false;
                foreach ($manifest['submitCases'] as $row) {
                    if (is_array($row) && ($row['id'] ?? '') === $mobileId) {
                        $found = true;
                        break;
                    }
                }
                if (! $found) {
                    $errors[] = "mobileTemplateSubmitCaseIds references unknown submit case \"{$mobileId}\".";
                }
            }
        }

        foreach (config('storefront_search.intent_regression.theme_assets', []) as $relativePath) {
            if (! is_string($relativePath) || $relativePath === '') {
                continue;
            }
            $full = $themeRoot.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
            if (! is_file($full)) {
                $errors[] = "Missing search engine theme asset: {$relativePath}";
            }
        }

        $flagged = $this->collectFlaggedCases($manifest);

        if ($errors !== []) {
            foreach ($errors as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $submitCount = is_array($manifest['submitCases']) ? count($manifest['submitCases']) : 0;
        $hopCount = is_array($manifest['collectionHopCases']) ? count($manifest['collectionHopCases']) : 0;
        $navCount = is_array($manifest['directNavCases']) ? count($manifest['directNavCases']) : 0;
        $mobileCount = is_array($mobileIds) ? count($mobileIds) : 0;

        $this->info('Manifest OK — storefront search intent regression registry');
        $this->line("  submitCases: {$submitCount} (+{$mobileCount} mobile clones in Playwright)");
        $this->line("  collectionHopCases: {$hopCount}");
        $this->line("  directNavCases: {$navCount}");
        $this->line('  Playwright: npm run test:e2e:storefront-search-intent');

        if ($flagged !== []) {
            $this->newLine();
            $this->warn('Operator-flagged cases (skipped in Playwright — update manifest or behavior, do not silence by deleting tests):');
            $this->table(
                ['Case id', 'Reason', 'Flagged at'],
                array_map(
                    static fn (array $row): array => [
                        $row['id'],
                        $row['reason'],
                        $row['flaggedAt'] ?? '—',
                    ],
                    $flagged,
                ),
            );

            if ($this->option('fail-on-flagged')) {
                $this->error('--fail-on-flagged: resolve flagged cases or clear regressionReview before merge.');

                return self::FAILURE;
            }
        }

        return self::SUCCESS;
    }

    private function resolveThemeRoot(): string
    {
        $fromOption = $this->option('theme-path');
        if (is_string($fromOption) && $fromOption !== '') {
            $resolved = realpath($fromOption);
            if ($resolved === false) {
                throw new \RuntimeException("Theme path not found: {$fromOption}");
            }

            return $resolved;
        }

        $fromEnv = env('OVS_SHOPIFY_THEME_PATH');
        if (is_string($fromEnv) && $fromEnv !== '') {
            $resolved = realpath($fromEnv);
            if ($resolved !== false) {
                return $resolved;
            }
        }

        $sibling = realpath(base_path('../ovs-shopify-theme'));
        if ($sibling === false) {
            throw new \RuntimeException('Refusing: ovs-shopify-theme not found — set --theme-path or OVS_SHOPIFY_THEME_PATH');
        }

        return $sibling;
    }

    /**
     * @param  list<string>  $requiredKeys
     * @param  array<string, true>  $seenIds
     * @param  list<string>  $errors
     */
    private function validateCaseList(
        mixed $cases,
        string $listName,
        array &$seenIds,
        array &$errors,
        array $requiredKeys,
    ): void {
        if ($cases === null) {
            return;
        }

        if (! is_array($cases)) {
            $errors[] = "{$listName} must be an array.";

            return;
        }

        foreach ($cases as $index => $case) {
            if (! is_array($case)) {
                $errors[] = "{$listName}[{$index}] must be an object.";

                continue;
            }

            $id = $case['id'] ?? '';
            if (! is_string($id) || trim($id) === '') {
                $errors[] = "{$listName}[{$index}] missing non-empty id.";

                continue;
            }

            if (isset($seenIds[$id])) {
                $errors[] = "Duplicate case id \"{$id}\".";
            }
            $seenIds[$id] = true;

            foreach ($requiredKeys as $key) {
                $value = $case[$key] ?? null;
                if (! is_string($value) || trim($value) === '') {
                    $errors[] = "Case \"{$id}\" missing {$key}.";
                }
            }

            $review = $case['regressionReview'] ?? null;
            if ($review !== null) {
                if (! is_array($review)) {
                    $errors[] = "Case \"{$id}\" regressionReview must be an object.";

                    continue;
                }
                $status = $review['status'] ?? '';
                if ($status !== 'flagged') {
                    $errors[] = "Case \"{$id}\" regressionReview.status must be \"flagged\" (got \"{$status}\").";
                }
                $reason = $review['reason'] ?? '';
                if (! is_string($reason) || trim($reason) === '') {
                    $errors[] = "Case \"{$id}\" regressionReview.reason is required when flagged.";
                }
            }
        }
    }

    /**
     * @param  array<string, mixed>  $manifest
     * @return list<array{id: string, reason: string, flaggedAt: ?string}>
     */
    private function collectFlaggedCases(array $manifest): array
    {
        $flagged = [];

        foreach (['submitCases', 'collectionHopCases', 'directNavCases'] as $listName) {
            $cases = $manifest[$listName] ?? [];
            if (! is_array($cases)) {
                continue;
            }
            foreach ($cases as $case) {
                if (! is_array($case)) {
                    continue;
                }
                $review = $case['regressionReview'] ?? null;
                if (! is_array($review) || ($review['status'] ?? '') !== 'flagged') {
                    continue;
                }
                $id = is_string($case['id'] ?? null) ? $case['id'] : '(unknown)';
                $reason = is_string($review['reason'] ?? null) ? trim($review['reason']) : '';
                $flaggedAt = is_string($review['flaggedAt'] ?? null) ? $review['flaggedAt'] : null;
                $flagged[] = ['id' => $id, 'reason' => $reason, 'flaggedAt' => $flaggedAt];
            }
        }

        return $flagged;
    }
}
