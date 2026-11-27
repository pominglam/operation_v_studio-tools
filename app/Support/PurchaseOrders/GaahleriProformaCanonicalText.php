<?php

declare(strict_types=1);

namespace App\Support\PurchaseOrders;

/**
 * Normalized Gaahleri proforma .txt (re-importable when PDF layout is awkward).
 */
final class GaahleriProformaCanonicalText
{
    public const MARKER = 'GAAHLERI_PROFORMA v1';

    /**
     * @param  array{
     *   supplier_order_id: string|null,
     *   ordered_date: string|null,
     *   vendor_product_total: string,
     *   vendor_shipping_total: string,
     *   grand_total_cad: string|null,
     *   lines: list<array{
     *     vendor_sku: string,
     *     description: string,
     *     qty: int,
     *     reseller_unit_cad: string,
     *     line_total_cad: string
     *   }>
     * }  $parsed
     */
    public function export(array $parsed): string
    {
        $lines = [
            '# '.self::MARKER,
            'INV '.($parsed['supplier_order_id'] ?? ''),
            'DATE '.($parsed['ordered_date'] ?? ''),
            'SUBTOTAL '.$parsed['vendor_product_total'],
            'SHIPPING '.$parsed['vendor_shipping_total'],
            'GRAND '.($parsed['grand_total_cad'] ?? ''),
            'SKU	DESCRIPTION	QTY	RESELLER_CAD	AMOUNT_CAD',
        ];

        foreach ($parsed['lines'] as $line) {
            $lines[] = implode("\t", [
                $line['vendor_sku'],
                $line['description'],
                (string) $line['qty'],
                $line['reseller_unit_cad'],
                $line['line_total_cad'],
            ]);
        }

        return implode("\n", $lines)."\n";
    }

    public function looksLike(string $text): bool
    {
        return str_contains($text, self::MARKER);
    }

    /**
     * @return array{
     *   supplier_order_id: string|null,
     *   ordered_date: string|null,
     *   vendor_currency_code: string,
     *   vendor_product_total: string,
     *   vendor_shipping_total: string,
     *   surcharge_total: string,
     *   grand_total_cad: string|null,
     *   shipment_method: string,
     *   lines: list<array{
     *     vendor_sku: string,
     *     description: string,
     *     qty: int,
     *     original_unit_cad: string,
     *     reseller_unit_cad: string,
     *     line_total_cad: string
     *   }>
     * }
     */
    public function parse(string $text): array
    {
        $header = [
            'supplier_order_id' => null,
            'ordered_date' => null,
            'vendor_product_total' => '0.00',
            'vendor_shipping_total' => '0.00',
            'grand_total_cad' => null,
        ];

        /** @var list<array{vendor_sku: string, description: string, qty: int, original_unit_cad: string, reseller_unit_cad: string, line_total_cad: string}> $items */
        $items = [];

        foreach (preg_split('/\r\n|\n|\r/', $text) ?: [] as $rawLine) {
            $line = trim($rawLine);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }

            if (str_starts_with($line, 'INV ')) {
                $id = trim(substr($line, 4));
                $header['supplier_order_id'] = $id !== '' ? $id : null;

                continue;
            }
            if (str_starts_with($line, 'DATE ')) {
                $date = trim(substr($line, 5));
                $header['ordered_date'] = $date !== '' ? $date : null;

                continue;
            }
            if (str_starts_with($line, 'SUBTOTAL ')) {
                $header['vendor_product_total'] = trim(substr($line, 9));

                continue;
            }
            if (str_starts_with($line, 'SHIPPING ')) {
                $header['vendor_shipping_total'] = trim(substr($line, 9));

                continue;
            }
            if (str_starts_with($line, 'GRAND ')) {
                $grand = trim(substr($line, 6));
                $header['grand_total_cad'] = $grand !== '' ? $grand : null;

                continue;
            }
            if (str_starts_with($line, 'SKU')) {
                continue;
            }

            $cols = str_contains($line, "\t") ? explode("\t", $line) : preg_split('/\s{2,}/', $line);
            if (! is_array($cols) || count($cols) < 5) {
                continue;
            }

            $reseller = $this->money((string) $cols[3]);
            $items[] = [
                'vendor_sku' => trim((string) $cols[0]),
                'description' => trim((string) $cols[1]),
                'qty' => max(1, (int) $cols[2]),
                'original_unit_cad' => $reseller,
                'reseller_unit_cad' => $reseller,
                'line_total_cad' => $this->money((string) $cols[4]),
            ];
        }

        if ($items === []) {
            throw new \InvalidArgumentException('Canonical Gaahleri file has no line rows.');
        }

        $grand = $header['grand_total_cad'];
        $surcharge = '0.00';
        if ($grand !== null && is_numeric($grand)) {
            $fee = round(
                (float) $grand - (float) $header['vendor_product_total'] - (float) $header['vendor_shipping_total'],
                2,
            );
            if ($fee > 0) {
                $surcharge = number_format($fee, 2, '.', '');
            }
        }

        return [
            'supplier_order_id' => $header['supplier_order_id'],
            'ordered_date' => $header['ordered_date'],
            'vendor_currency_code' => 'CAD',
            'vendor_product_total' => $this->money($header['vendor_product_total']),
            'vendor_shipping_total' => $this->money($header['vendor_shipping_total']),
            'surcharge_total' => $surcharge,
            'grand_total_cad' => $grand !== null ? $this->money($grand) : null,
            'shipment_method' => 'air',
            'lines' => $items,
        ];
    }

    private function money(string $value): string
    {
        $clean = preg_replace('/[^0-9.\-]/', '', $value) ?? '';

        return number_format((float) $clean, 2, '.', '');
    }
}
