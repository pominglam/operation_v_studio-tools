<?php

declare(strict_types=1);

namespace App\Services\PurchaseOrders;

use App\Support\PurchaseOrders\GaahleriProformaInvoiceParser;
use App\Support\PurchaseOrders\GaahleriProformaProductMatcher;
use App\Support\PurchaseOrders\GaahleriProformaTextReader;

final class GaahleriProformaImportService
{
    public function __construct(
        private readonly GaahleriProformaTextReader $textReader,
        private readonly GaahleriProformaInvoiceParser $parser,
        private readonly GaahleriProformaProductMatcher $matcher,
    ) {}

    /**
     * @return array{
     *   rows: array<int, array{
     *     row:int,
     *     sku:string,
     *     unit_cost:string|null,
     *     qty_ordered:int|null,
     *     qty_shipped:int|null,
     *     qty_received:int|null,
     *     product_name:string|null,
     *     barcode:string|null,
     *     vendor_line_total?:string|null
     *   }>,
     *   preambleMeta: array{
     *     vendor_currency_code:string,
     *     vendor_product_total:string|null,
     *     vendor_freight_total?:string|null
     *   },
     *   format: string,
     *   auto_meta: array{
     *     supplier_order_id?:string|null,
     *     ordered_date?:string|null,
     *     product_total?:string|null,
     *     shipping_total?:string|null,
     *     surcharge_total?:string|null,
     *     notes?:string|null,
     *     shipment_method?:string|null
     *   }
     * }
     */
    public function parseFile(string $path): array
    {
        $text = $this->textReader->read($path);
        $parsed = $this->parser->parse($text);

        $rows = [];
        $rowNumber = 0;
        foreach ($parsed['lines'] as $line) {
            $rowNumber++;
            $sku = $this->matcher->resolveImportSku($line['vendor_sku'], $line['description']);
            $rows[] = [
                'row' => $rowNumber,
                'sku' => $sku,
                'unit_cost' => $line['reseller_unit_cad'],
                'qty_ordered' => $line['qty'],
                'qty_shipped' => null,
                'qty_received' => null,
                'product_name' => $line['description'],
                'barcode' => null,
                'vendor_line_total' => $line['line_total_cad'],
            ];
        }

        $invoiceNote = null;
        if ($parsed['supplier_order_id'] !== null && $parsed['supplier_order_id'] !== '') {
            $bare = preg_replace('/^INV-/i', '', $parsed['supplier_order_id']);
            $invoiceNote = is_string($bare) && $bare !== ''
                ? 'Invoice #'.$bare
                : null;
        }

        return [
            'rows' => $rows,
            'preambleMeta' => [
                'vendor_currency_code' => $parsed['vendor_currency_code'],
                'vendor_product_total' => $parsed['vendor_product_total'],
                'vendor_freight_total' => $parsed['vendor_shipping_total'],
            ],
            'format' => 'gaahleri_proforma',
            'auto_meta' => [
                'supplier_order_id' => $parsed['supplier_order_id'],
                'ordered_date' => $parsed['ordered_date'],
                'product_total' => $parsed['vendor_product_total'],
                'shipping_total' => $parsed['vendor_shipping_total'],
                'surcharge_total' => $parsed['surcharge_total'],
                'notes' => $invoiceNote,
                'shipment_method' => $parsed['shipment_method'],
            ],
        ];
    }
}
