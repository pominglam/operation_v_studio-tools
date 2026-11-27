<?php

declare(strict_types=1);

namespace App\Services\Storefront\SearchAliases;

use App\DAL\StorefrontSearchAliases\StorefrontSearchAliasRepository;
use App\Models\StorefrontSearchAliasPublication;
use App\Services\Storefront\SearchAliases\Exceptions\StorefrontSearchAliasPublishException;
use App\Services\Storefront\SearchIntent\StorefrontSearchIntentLexiconBuilder;
use App\Services\Storefront\SearchIntent\StorefrontSearchRuntimeConfigBuilder;
use App\Services\Storefront\SearchTelemetry\StorefrontSearchTelemetryConfigBuilder;
use Illuminate\Support\Facades\DB;

final class StorefrontSearchAliasPublishService
{
    public function __construct(
        private readonly StorefrontSearchAliasRepository $aliases,
        private readonly StorefrontSearchAliasPayloadBuilder $payloadBuilder,
        private readonly StorefrontSearchAliasThemeWriterService $themeWriter,
        private readonly StorefrontSearchIntentLexiconBuilder $intentLexicon,
        private readonly StorefrontSearchTelemetryConfigBuilder $telemetryConfig,
        private readonly StorefrontSearchRuntimeConfigBuilder $runtimeConfig,
    ) {}

    /**
     * @return array{payload: array{version: int, aliases: array<string, array<string, string>>}, theme_ids: array<int, string>, published_at: string}
     */
    public function publish(): array
    {
        $payload = $this->payloadBuilder->buildPayload($this->aliases->listEnabled());
        $hash = $this->payloadBuilder->hash($payload);
        $javascript = $this->payloadBuilder->toThemeJavaScript($payload);
        $lexiconJs = $this->intentLexicon->toThemeJavaScript($this->intentLexicon->buildPayload());
        $telemetryJs = $this->telemetryConfig->toThemeJavaScript($this->telemetryConfig->build());
        $runtimeJs = $this->runtimeConfig->toThemeJavaScript($this->runtimeConfig->build());

        try {
            $themeIds = $this->themeWriter->upsertFiles([
                $this->themeWriter->filename() => $javascript,
                (string) config('storefront_search.intent_lexicon.filename', 'assets/ovs-search-intent-lexicon.js') => $lexiconJs,
                'assets/ovs-search-telemetry-config.js' => $telemetryJs,
                'assets/ovs-search-runtime-config.js' => $runtimeJs,
            ]);
        } catch (StorefrontSearchAliasPublishException $exception) {
            $this->recordPublishFailure($exception->getMessage());

            throw $exception;
        }

        $publishedAt = now();

        DB::transaction(function () use ($payload, $hash, $publishedAt): void {
            StorefrontSearchAliasPublication::query()->create([
                'published_payload' => $payload,
                'published_payload_hash' => $hash,
                'published_at' => $publishedAt,
                'last_publish_error' => null,
            ]);
        });

        $this->writeLocalThemeMirror($javascript, $this->themeWriter->filename());
        $this->writeLocalThemeMirror($lexiconJs, (string) config('storefront_search.intent_lexicon.filename', 'assets/ovs-search-intent-lexicon.js'));
        $this->writeLocalThemeMirror($telemetryJs, 'assets/ovs-search-telemetry-config.js');
        $this->writeLocalThemeMirror($runtimeJs, 'assets/ovs-search-runtime-config.js');

        return [
            'payload' => $payload,
            'theme_ids' => $themeIds,
            'published_at' => $publishedAt->toIso8601String(),
        ];
    }

    private function recordPublishFailure(string $message): void
    {
        $publication = StorefrontSearchAliasPublication::query()->orderByDesc('id')->first();
        if ($publication === null) {
            return;
        }

        $publication->last_publish_error = $message;
        $publication->save();
    }

    private function writeLocalThemeMirror(string $javascript, string $filename): void
    {
        $mirrorRoot = realpath(base_path('../ovs-shopify-theme'));
        if ($mirrorRoot === false) {
            return;
        }

        $path = $mirrorRoot.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $filename);
        $dir = dirname($path);
        if (! is_dir($dir) && ! mkdir($dir, 0775, true) && ! is_dir($dir)) {
            return;
        }

        file_put_contents($path, $javascript);
    }
}
