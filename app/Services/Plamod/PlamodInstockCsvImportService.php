<?php

declare(strict_types=1);

namespace App\Services\Plamod;

use App\Models\PlamodInstockItem;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

final class PlamodInstockCsvImportService
{
    /**
     * @return array{rows_parsed: int, rows_upserted: int, rows_skipped: int}
     */
    public function importFromStoragePath(
        string $csvStoragePath,
        int $syncLogId,
        bool $replaceMissing = true,
    ): array {
        $disk = Storage::disk('local');
        if (! $disk->exists($csvStoragePath)) {
            throw new \InvalidArgumentException("CSV not found at {$csvStoragePath}");
        }

        $handle = fopen($disk->path($csvStoragePath), 'rb');
        if ($handle === false) {
            throw new \RuntimeException('Could not open in-stock CSV.');
        }

        try {
            $header = fgetcsv($handle, escape: '\\');
            if (! is_array($header)) {
                throw new \RuntimeException('In-stock CSV header missing.');
            }

            $map = $this->headerMap($header);
            $now = now();
            $seenSkus = [];
            $parsed = 0;
            $skipped = 0;
            $baseUrl = rtrim((string) config('services.plamod.base_url', 'https://plamod.com'), '/');

            DB::transaction(function () use ($handle, $map, $now, $syncLogId, $baseUrl, $replaceMissing, &$seenSkus, &$parsed, &$skipped): void {
                while (($row = fgetcsv($handle, escape: '\\')) !== false) {
                    if (! is_array($row) || $this->rowIsEmpty($row)) {
                        continue;
                    }

                    $parsed++;
                    $sku = $this->cell($row, $map, 'SKU');
                    if (! PlamodPreorderSkuValidator::isValid($sku)) {
                        $skipped++;

                        continue;
                    }

                    $seenSkus[] = $sku;
                    $releaseRaw = $this->cell($row, $map, 'Release Date');
                    $releaseDate = $this->parseReleaseDate($releaseRaw);

                    PlamodInstockItem::query()->updateOrCreate(
                        ['sku' => $sku],
                        $this->overlayExistingListingFields($sku, $map, [
                            'barcode' => $this->nullableCell($row, $map, 'Barcode'),
                            'product_name' => $this->cell($row, $map, 'Product Name') ?: $sku,
                            'series' => $this->nullableCell($row, $map, 'Series'),
                            'release_date' => $releaseDate,
                            'release_date_label' => $releaseRaw !== '' ? $releaseRaw : null,
                            'manufacturer' => $this->nullableCell($row, $map, 'Manufacturer'),
                            'category' => $this->nullableCell($row, $map, 'Category'),
                            'price_stock' => $this->parseMoney($this->cell($row, $map, 'Price Stock')),
                            'pdp_orderable' => $this->parseOptionalBool($row, $map, 'PDP Orderable'),
                            'pdp_available_qty' => $this->parseOptionalUInt($row, $map, 'PDP Available Qty'),
                            'pdp_checked_at' => $this->parseOptionalBool($row, $map, 'PDP Orderable') === null
                                ? null
                                : $now,
                            'source_image_url' => $this->nullableCell($row, $map, 'Image URL'),
                            'plamod_pdp_url' => "{$baseUrl}/retailer/products/{$sku}",
                            'last_seen_at' => $now,
                            'sync_log_id' => $syncLogId,
                        ]),
                    );
                }

                if ($replaceMissing && $seenSkus !== []) {
                    PlamodInstockItem::query()
                        ->whereNotIn('sku', $seenSkus)
                        ->delete();
                }
            });
        } finally {
            fclose($handle);
        }

        return [
            'rows_parsed' => $parsed,
            'rows_upserted' => count($seenSkus),
            'rows_skipped' => $skipped,
        ];
    }

    /**
     * @param  array<int, string|null>  $header
     * @return array<string, int>
     */
    private function headerMap(array $header): array
    {
        $map = [];
        foreach ($header as $idx => $name) {
            if (! is_string($name)) {
                continue;
            }
            $map[trim($name)] = (int) $idx;
        }

        return $map;
    }

    /**
     * @param  array<int, string|null>  $row
     * @param  array<string, int>  $map
     */
    private function cell(array $row, array $map, string $column): string
    {
        if (! isset($map[$column])) {
            return '';
        }

        $v = $row[$map[$column]] ?? '';

        return trim(is_string($v) ? $v : (string) $v);
    }

    /**
     * @param  array<int, string|null>  $row
     * @param  array<string, int>  $map
     */
    private function nullableCell(array $row, array $map, string $column): ?string
    {
        $v = $this->cell($row, $map, $column);

        return $v !== '' ? $v : null;
    }

    /**
     * @param  array<int, string|null>  $row
     */
    private function rowIsEmpty(array $row): bool
    {
        foreach ($row as $cell) {
            if (trim((string) ($cell ?? '')) !== '') {
                return false;
            }
        }

        return true;
    }

    private function parseReleaseDate(string $value): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }

        if (preg_match('/^([A-Za-z]{3,9})\s+(\d{4})$/', $value, $matches) === 1) {
            try {
                return Carbon::parse("{$matches[1]} 1 {$matches[2]}")->startOfMonth()->toDateString();
            } catch (\Throwable) {
                return null;
            }
        }

        try {
            return Carbon::parse($value)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    private function parseMoney(string $value): ?string
    {
        $value = trim(str_replace(['$', ','], '', $value));
        if ($value === '' || ! is_numeric($value)) {
            return null;
        }

        return number_format((float) $value, 2, '.', '');
    }

    /**
     * @param  array<int, string|null>  $row
     * @param  array<string, int>  $map
     */
    private function parseOptionalBool(array $row, array $map, string $column): ?bool
    {
        if (! isset($map[$column])) {
            return null;
        }

        $raw = strtolower(trim($this->cell($row, $map, $column)));
        if ($raw === '') {
            return null;
        }

        if (in_array($raw, ['1', 'true', 'yes', 'y'], true)) {
            return true;
        }

        if (in_array($raw, ['0', 'false', 'no', 'n'], true)) {
            return false;
        }

        return null;
    }

    /**
     * @param  array<int, string|null>  $row
     * @param  array<string, int>  $map
     */
    private function parseOptionalUInt(array $row, array $map, string $column): ?int
    {
        if (! isset($map[$column])) {
            return null;
        }

        $raw = trim($this->cell($row, $map, $column));
        if ($raw === '' || ! ctype_digit($raw)) {
            return null;
        }

        return (int) $raw;
    }

    /**
     * @param  array<string, int>  $map
     * @param  array<string, mixed>  $incoming
     * @return array<string, mixed>
     */
    private function overlayExistingListingFields(string $sku, array $map, array $incoming): array
    {
        $existing = PlamodInstockItem::query()->where('sku', $sku)->first();
        if ($existing === null) {
            return $incoming;
        }

        $incomingName = trim((string) ($incoming['product_name'] ?? ''));
        $existingName = trim((string) $existing->product_name);
        if ($this->nameMissingOrSku($incomingName, $sku) && ! $this->nameMissingOrSku($existingName, $sku)) {
            $incoming['product_name'] = $existingName;
        }

        foreach (['source_image_url', 'series', 'category', 'barcode'] as $column) {
            $incomingValue = trim((string) ($incoming[$column] ?? ''));
            $existingValue = trim((string) ($existing->{$column} ?? ''));
            if ($incomingValue === '' && $existingValue !== '') {
                $incoming[$column] = $existingValue;
            }
        }

        if (! isset($map['PDP Orderable'])) {
            unset($incoming['pdp_orderable'], $incoming['pdp_available_qty'], $incoming['pdp_checked_at']);
        } elseif (($incoming['pdp_orderable'] ?? null) === null && $existing->pdp_orderable !== null) {
            $incoming['pdp_orderable'] = $existing->pdp_orderable;
            $incoming['pdp_available_qty'] = $existing->pdp_available_qty;
            $incoming['pdp_checked_at'] = $existing->pdp_checked_at;
        }

        return $incoming;
    }

    private function nameMissingOrSku(string $name, string $sku): bool
    {
        return $name === '' || strcasecmp($name, $sku) === 0;
    }
}
