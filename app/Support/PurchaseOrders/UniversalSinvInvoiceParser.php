<?php

declare(strict_types=1);

namespace App\Support\PurchaseOrders;

use App\Services\PurchaseOrders\Exceptions\PurchaseOrderImportException;

/**
 * Parses Universal Distribution SINV XLSX exports.
 *
 * @phpstan-type UniversalLine array{
 *   sku: string,
 *   barcode: string|null,
 *   description: string,
 *   qty: int,
 *   unit_cost: string,
 *   line_total: string
 * }
 * @phpstan-type UniversalParseResult array{
 *   supplier_order_id: string|null,
 *   ordered_date: string|null,
 *   vendor_currency_code: string,
 *   vendor_product_total: string,
 *   vendor_shipping_total: string,
 *   shipment_method: string,
 *   lines: list<UniversalLine>
 * }
 */
final class UniversalSinvInvoiceParser
{
    private const COL_DOCUMENT_NO = 'Document No.';

    private const COL_DOCUMENT_DATE = 'Document Date';

    private const COL_ITEM_NO = 'Item No.';

    private const COL_VENDOR_ITEM_NO = 'Vendor Item No.';

    private const COL_PRODUCT = 'Product';

    private const COL_UNIT_PRICE = 'Unit Price';

    private const COL_QUANTITY = 'Quantity';

    private const COL_LINE_AMOUNT = 'Line Amount';

    /**
     * @param  array<int, array<int, string>>  $sheetRows
     * @return UniversalParseResult
     */
    public function parse(array $sheetRows): array
    {
        $headerIndex = $this->findHeaderRow($sheetRows);
        $map = $this->headerMap($sheetRows[$headerIndex]);

        /** @var list<UniversalLine> $lines */
        $lines = [];
        $shippingTotal = 0.0;
        $productTotal = 0.0;
        $supplierOrderId = null;
        $orderedDate = null;

        for ($i = $headerIndex + 1; $i < count($sheetRows); $i++) {
            $row = $sheetRows[$i];
            if ($this->isBlankRow($row)) {
                continue;
            }

            $doc = $this->cell($row, $map, self::COL_DOCUMENT_NO);
            if ($doc !== '' && $supplierOrderId === null) {
                $supplierOrderId = $doc;
            }

            $date = $this->normalizeDate($this->cell($row, $map, self::COL_DOCUMENT_DATE));
            if ($date !== null && $orderedDate === null) {
                $orderedDate = $date;
            }

            $itemNo = trim($this->cell($row, $map, self::COL_ITEM_NO));
            $vendorItemNo = trim($this->cell($row, $map, self::COL_VENDOR_ITEM_NO));
            $product = trim($this->cell($row, $map, self::COL_PRODUCT));
            $unitPrice = $this->money($this->cell($row, $map, self::COL_UNIT_PRICE));
            $qty = $this->intVal($this->cell($row, $map, self::COL_QUANTITY));
            $lineAmount = $this->money($this->cell($row, $map, self::COL_LINE_AMOUNT));

            if (strcasecmp($itemNo, 'ZSHIP') === 0) {
                $shippingTotal += (float) $lineAmount;

                continue;
            }

            if ($this->isNoiseRow($itemNo, $vendorItemNo, $product, $qty)) {
                continue;
            }

            if ((float) $unitPrice <= 0.0 && (float) $lineAmount <= 0.0) {
                continue;
            }

            if ($qty <= 0) {
                continue;
            }

            $sku = $vendorItemNo !== '' ? $vendorItemNo : $itemNo;
            if ($sku === '') {
                continue;
            }

            $barcode = $this->barcodeFromItemNo($itemNo, $sku);
            $lines[] = [
                'sku' => $sku,
                'barcode' => $barcode,
                'description' => $product !== '' ? $product : $sku,
                'qty' => $qty,
                'unit_cost' => $unitPrice,
                'line_total' => $lineAmount,
            ];
            $productTotal += (float) $lineAmount;
        }

        if ($lines === []) {
            throw new PurchaseOrderImportException('No Universal paid line items found in SINV file.');
        }

        return [
            'supplier_order_id' => $supplierOrderId,
            'ordered_date' => $orderedDate,
            'vendor_currency_code' => 'CAD',
            'vendor_product_total' => number_format($productTotal, 2, '.', ''),
            'vendor_shipping_total' => number_format($shippingTotal, 2, '.', ''),
            'shipment_method' => 'air',
            'lines' => $lines,
        ];
    }

    /**
     * @param  array<int, array<int, string>>  $sheetRows
     */
    private function findHeaderRow(array $sheetRows): int
    {
        foreach ($sheetRows as $i => $row) {
            $map = $this->headerMap($row);
            if (
                array_key_exists(self::COL_ITEM_NO, $map)
                && array_key_exists(self::COL_VENDOR_ITEM_NO, $map)
                && array_key_exists(self::COL_PRODUCT, $map)
                && array_key_exists(self::COL_UNIT_PRICE, $map)
                && array_key_exists(self::COL_QUANTITY, $map)
                && array_key_exists(self::COL_LINE_AMOUNT, $map)
            ) {
                return $i;
            }
        }

        throw new PurchaseOrderImportException(
            'Could not find Universal SINV header row (Document No. / Item No. / Vendor Item No. / …).',
        );
    }

    /**
     * @param  array<int, string>  $header
     * @return array<string, int>
     */
    private function headerMap(array $header): array
    {
        $map = [];
        foreach ($header as $i => $name) {
            $key = trim((string) $name);
            if ($i === 0) {
                $key = ltrim($key, "\xEF\xBB\xBF");
            }
            if ($key === '') {
                continue;
            }
            $map[$key] = $i;
            $normalized = strtolower(preg_replace('/\s+/u', ' ', $key) ?? $key);
            $aliases = [
                'document no.' => self::COL_DOCUMENT_NO,
                'document no' => self::COL_DOCUMENT_NO,
                'document date' => self::COL_DOCUMENT_DATE,
                'item no.' => self::COL_ITEM_NO,
                'item no' => self::COL_ITEM_NO,
                'vendor item no.' => self::COL_VENDOR_ITEM_NO,
                'vendor item no' => self::COL_VENDOR_ITEM_NO,
                'product' => self::COL_PRODUCT,
                'unit price' => self::COL_UNIT_PRICE,
                'quantity' => self::COL_QUANTITY,
                'line amount' => self::COL_LINE_AMOUNT,
            ];
            $alias = $aliases[$normalized] ?? null;
            if ($alias !== null && ! array_key_exists($alias, $map)) {
                $map[$alias] = $i;
            }
        }

        return $map;
    }

    /**
     * @param  array<int, string>  $row
     * @param  array<string, int>  $map
     */
    private function cell(array $row, array $map, string $col): string
    {
        $idx = $map[$col] ?? -1;
        if ($idx < 0) {
            return '';
        }

        return trim((string) ($row[$idx] ?? ''));
    }

    /**
     * @param  array<int, string>  $row
     */
    private function isBlankRow(array $row): bool
    {
        foreach ($row as $cell) {
            if (trim((string) $cell) !== '') {
                return false;
            }
        }

        return true;
    }

    private function isNoiseRow(string $itemNo, string $vendorItemNo, string $product, int $qty): bool
    {
        $blob = strtoupper($itemNo.' '.$vendorItemNo.' '.$product);
        if (str_contains($blob, 'LIMIT 1 PER ACCOUNT')) {
            return true;
        }

        return $itemNo === '' && $vendorItemNo === '' && $qty <= 0;
    }

    private function barcodeFromItemNo(string $itemNo, string $sku): ?string
    {
        if ($itemNo === '' || strcasecmp($itemNo, $sku) === 0) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $itemNo) ?? '';
        if (strlen($digits) >= 8 && strlen($digits) <= 14 && $digits === $itemNo) {
            return $itemNo;
        }

        return null;
    }

    private function normalizeDate(string $raw): ?string
    {
        $raw = trim($raw);
        if ($raw === '') {
            return null;
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}/', $raw) === 1) {
            return substr($raw, 0, 10);
        }

        $ts = strtotime($raw);

        return $ts === false ? null : date('Y-m-d', $ts);
    }

    private function money(string $value): string
    {
        $clean = preg_replace('/[^0-9.\-]/', '', $value) ?? '';

        return number_format((float) $clean, 2, '.', '');
    }

    private function intVal(string $value): int
    {
        $clean = preg_replace('/[^0-9\-]/', '', $value) ?? '';

        return (int) $clean;
    }
}
