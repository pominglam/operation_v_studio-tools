<?php

declare(strict_types=1);

namespace App\Support\PurchaseOrders;

use App\Services\PurchaseOrders\Exceptions\PurchaseOrderImportException;

/**
 * Parses Gaahleri proforma invoice text (PDF copy/paste or pdftotext output).
 *
 * @phpstan-type GaahleriLine array{
 *   vendor_sku: string,
 *   description: string,
 *   qty: int,
 *   original_unit_cad: string,
 *   reseller_unit_cad: string,
 *   line_total_cad: string
 * }
 * @phpstan-type GaahleriParseResult array{
 *   supplier_order_id: string|null,
 *   ordered_date: string|null,
 *   vendor_currency_code: string,
 *   vendor_product_total: string,
 *   vendor_shipping_total: string,
 *   surcharge_total: string,
 *   grand_total_cad: string|null,
 *   shipment_method: string,
 *   lines: list<GaahleriLine>
 * }
 */
final class GaahleriProformaInvoiceParser
{
    public function __construct(
        private readonly GaahleriProformaCanonicalText $canonical,
    ) {}

    /**
     * @return GaahleriParseResult
     */
    public function parse(string $text): array
    {
        if ($this->canonical->looksLike($text)) {
            return $this->canonical->parse($text);
        }

        $normalized = $this->normalizeText($text);

        $lines = $this->parseLines($normalized);
        if ($lines === []) {
            throw new PurchaseOrderImportException(
                'No Gaahleri line items found in proforma text. '
                .'Run: php artisan purchase-orders:gaahleri-proforma-extract your.pdf '
                .'then import the generated .gaahleri.txt (Vendor = Gaahleri). '
                .'Ensure composer install includes smalot/pdfparser on the server.',
            );
        }

        $supplierOrderId = $this->parseSupplierOrderId($normalized);
        $orderedDate = $this->parseOrderedDate($normalized);
        $vendorProductTotal = $this->parseSubtotal($normalized);
        $vendorShippingTotal = $this->parseShippingPaid($normalized);
        $grandTotal = $this->parseGrandTotal($normalized);
        $surchargeTotal = $this->deriveSurcharge($vendorProductTotal, $vendorShippingTotal, $grandTotal);

        return [
            'supplier_order_id' => $supplierOrderId,
            'ordered_date' => $orderedDate,
            'vendor_currency_code' => 'CAD',
            'vendor_product_total' => $vendorProductTotal,
            'vendor_shipping_total' => $vendorShippingTotal,
            'surcharge_total' => $surchargeTotal,
            'grand_total_cad' => $grandTotal,
            'shipment_method' => 'air',
            'lines' => $lines,
        ];
    }

    private function normalizeText(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = preg_replace("/[ \t]+/u", "\t", $text) ?? $text;

        return $text;
    }

    /**
     * @return list<GaahleriLine>
     */
    private function parseLines(string $text): array
    {
        $flat = preg_replace('/\s+/u', ' ', $text) ?? $text;
        $segment = $this->extractLineItemSegment($flat);

        $pattern = '/(\d{5})\s+(.+?)\s+(\d+)\s+\$?([0-9]+(?:\.[0-9]{1,2})?)\s+\$?([0-9]+(?:\.[0-9]{1,2})?)\s+\$?([0-9]+(?:\.[0-9]{1,2})?)/';

        if (preg_match_all($pattern, $segment, $matches, PREG_SET_ORDER) === false || $matches === []) {
            return [];
        }

        $lines = [];
        foreach ($matches as $m) {
            $lines[] = [
                'vendor_sku' => (string) $m[1],
                'description' => trim((string) $m[2]),
                'qty' => max(1, (int) $m[3]),
                'original_unit_cad' => $this->money((string) $m[4]),
                'reseller_unit_cad' => $this->money((string) $m[5]),
                'line_total_cad' => $this->money((string) $m[6]),
            ];
        }

        return $lines;
    }

    private function extractLineItemSegment(string $flat): string
    {
        if (preg_match('/AMOUNT\s*[\(（]\s*CAD\s*[\)）]\s*(.+?)\s*Sub\s*total/isu', $flat, $block) === 1) {
            return trim((string) $block[1]);
        }

        if (preg_match('/(\d{5}\s+[A-Za-z].+?)\s*Sub\s*total/isu', $flat, $block) === 1) {
            return trim((string) $block[1]);
        }

        return $flat;
    }

    private function parseSupplierOrderId(string $text): ?string
    {
        if (preg_match('/\b(INV-\d+)\b/', $text, $m) !== 1) {
            return null;
        }

        return (string) $m[1];
    }

    private function parseOrderedDate(string $text): ?string
    {
        if (preg_match('/\b(\d{1,2})\s+([A-Z]{3})\s+(\d{4})\b/', $text, $m) !== 1) {
            return null;
        }

        $months = [
            'JAN' => '01', 'FEB' => '02', 'MAR' => '03', 'APR' => '04',
            'MAY' => '05', 'JUN' => '06', 'JUL' => '07', 'AUG' => '08',
            'SEP' => '09', 'OCT' => '10', 'NOV' => '11', 'DEC' => '12',
        ];
        $mon = strtoupper((string) $m[2]);
        if (! isset($months[$mon])) {
            return null;
        }

        return sprintf('%04d-%s-%02d', (int) $m[3], $months[$mon], (int) $m[1]);
    }

    private function parseSubtotal(string $text): string
    {
        if (preg_match('/Sub\s*total\s+\d+\s+\$?([0-9]+(?:\.[0-9]{1,2})?)/i', $text, $m) !== 1) {
            throw new PurchaseOrderImportException('Could not parse Gaahleri sub total.');
        }

        return $this->money((string) $m[1]);
    }

    private function parseShippingPaid(string $text): string
    {
        $flat = preg_replace('/\s+/u', ' ', $text) ?? $text;
        if (preg_match('/Logistic.*?(\d+\.\d{2})\s+\$?\s*(\d+\.\d{2})/is', $flat, $m) === 1) {
            return $this->money((string) $m[2]);
        }

        if (preg_match('/Logistic.*?\$?([0-9]+(?:\.[0-9]{1,2})?)\s+\$?([0-9]+(?:\.[0-9]{1,2})?)/is', $flat, $m) === 1) {
            return $this->money((string) $m[2]);
        }

        throw new PurchaseOrderImportException('Could not parse Gaahleri shipping amount paid.');
    }

    private function parseGrandTotal(string $text): ?string
    {
        if (preg_match('/Grand\s*Total.*?(\d+\.\d{2})/is', $text, $m) !== 1) {
            return null;
        }

        return $this->money((string) $m[1]);
    }

    private function deriveSurcharge(string $product, string $shipping, ?string $grand): string
    {
        if ($grand === null) {
            return '0.00';
        }

        $fee = round(((float) $grand) - ((float) $product) - ((float) $shipping), 2);
        if ($fee < 0) {
            return '0.00';
        }

        return number_format($fee, 2, '.', '');
    }

    private function money(string $value): string
    {
        $clean = preg_replace('/[^0-9.\-]/', '', $value) ?? '';
        if ($clean === '' || ! is_numeric($clean)) {
            throw new PurchaseOrderImportException('Invalid money value in Gaahleri proforma.');
        }

        return number_format((float) $clean, 2, '.', '');
    }
}
