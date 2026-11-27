<?php

declare(strict_types=1);

namespace App\Services\PurchaseOrders;

use App\Services\PurchaseOrders\Exceptions\PurchaseOrderImportException;
use App\Support\PurchaseOrders\UniversalSinvInvoiceParser;

final class UniversalSinvImportService
{
    public function __construct(
        private readonly PurchaseOrderXlsxReader $xlsxReader,
        private readonly UniversalSinvInvoiceParser $parser,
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
     *     notes?:string|null,
     *     shipment_method?:string|null
     *   }
     * }
     */
    public function parseFile(string $path): array
    {
        $sheetRows = $this->xlsxReader->read($path);
        $parsed = $this->parser->parse($sheetRows);

        $rows = [];
        $rowNumber = 0;
        foreach ($parsed['lines'] as $line) {
            $rowNumber++;
            $rows[] = [
                'row' => $rowNumber,
                'sku' => $line['sku'],
                'unit_cost' => $line['unit_cost'],
                'qty_ordered' => $line['qty'],
                'qty_shipped' => null,
                'qty_received' => null,
                'product_name' => $line['description'],
                'barcode' => $line['barcode'],
                'vendor_line_total' => $line['line_total'],
            ];
        }

        if ($rows === []) {
            throw new PurchaseOrderImportException('No Universal paid line items found in SINV file.');
        }

        $invoiceNote = null;
        if ($parsed['supplier_order_id'] !== null && $parsed['supplier_order_id'] !== '') {
            $invoiceNote = 'Invoice #'.$parsed['supplier_order_id'];
        }

        return [
            'rows' => $rows,
            'preambleMeta' => [
                'vendor_currency_code' => $parsed['vendor_currency_code'],
                'vendor_product_total' => $parsed['vendor_product_total'],
                'vendor_freight_total' => $parsed['vendor_shipping_total'],
            ],
            'format' => 'universal_sinv',
            'auto_meta' => [
                'supplier_order_id' => $parsed['supplier_order_id'],
                'ordered_date' => $parsed['ordered_date'],
                'product_total' => $parsed['vendor_product_total'],
                'shipping_total' => $parsed['vendor_shipping_total'],
                'notes' => $invoiceNote,
                'shipment_method' => $parsed['shipment_method'],
            ],
        ];
    }
}
