<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\PurchaseOrders\GaahleriProformaCanonicalText;
use App\Support\PurchaseOrders\GaahleriProformaInvoiceParser;
use App\Support\PurchaseOrders\GaahleriProformaTextReader;
use Illuminate\Console\Command;

final class GaahleriProformaExtractCommand extends Command
{
    protected $signature = 'purchase-orders:gaahleri-proforma-extract
                            {input : Path to Gaahleri proforma PDF or .txt}
                            {--output= : Write normalized .txt to this path (default: same basename .gaahleri.txt)}';

    protected $description = 'Extract Gaahleri proforma PDF to normalized .txt for PO import';

    public function handle(
        GaahleriProformaTextReader $reader,
        GaahleriProformaInvoiceParser $parser,
        GaahleriProformaCanonicalText $canonical,
    ): int {
        $input = (string) $this->argument('input');
        if (! is_readable($input)) {
            $this->error("Input not readable: {$input}");

            return self::FAILURE;
        }

        try {
            $text = $reader->read($input);
            $parsed = $parser->parse($text);
            $normalized = $canonical->export($parsed);
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $output = (string) ($this->option('output') ?? '');
        if ($output === '') {
            $output = preg_replace('/\.[^.]+$/', '', $input).'.gaahleri.txt';
            if (! is_string($output) || $output === '') {
                $output = $input.'.gaahleri.txt';
            }
        }

        if (file_put_contents($output, $normalized) === false) {
            $this->error("Could not write {$output}");

            return self::FAILURE;
        }

        $this->info("Wrote normalized import file: {$output}");
        $this->line('Import in ERP: Vendor Gaahleri → choose this .txt file → Import.');

        return self::SUCCESS;
    }
}
