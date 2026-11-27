<?php

declare(strict_types=1);

namespace App\Support\PurchaseOrders;

use App\Services\PurchaseOrders\Exceptions\PurchaseOrderImportException;
use Smalot\PdfParser\Parser as PdfParser;

final class GaahleriProformaTextReader
{
    public function read(string $path): string
    {
        if (! is_readable($path)) {
            throw new PurchaseOrderImportException('Gaahleri proforma file is not readable.');
        }

        if ($this->pathIsPdf($path)) {
            return $this->readPdf($path);
        }

        $text = file_get_contents($path);
        if (! is_string($text) || trim($text) === '') {
            throw new PurchaseOrderImportException('Gaahleri proforma text file is empty.');
        }

        return $text;
    }

    private function pathIsPdf(string $path): bool
    {
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if ($extension === 'pdf') {
            return true;
        }

        $head = file_get_contents($path, false, null, 0, 5);

        return is_string($head) && str_starts_with($head, '%PDF-');
    }

    private function readPdf(string $path): string
    {
        try {
            $parser = new PdfParser;
            $pdf = $parser->parseFile($path);
            $text = trim($pdf->getText());
        } catch (\Throwable $e) {
            throw new PurchaseOrderImportException(
                'Could not extract text from Gaahleri PDF proforma: '.$e->getMessage(),
            );
        }

        if ($text === '') {
            throw new PurchaseOrderImportException(
                'Gaahleri PDF proforma contained no extractable text. Export a .txt copy or re-save the PDF.',
            );
        }

        return $text;
    }
}
