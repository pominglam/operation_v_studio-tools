<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\PlamodStockWatch;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

final class PlamodStockWatchInstockMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(
        public readonly PlamodStockWatch $watch,
        public readonly ?string $priceStock,
    ) {}

    public function envelope(): Envelope
    {
        $label = trim((string) ($this->watch->product_name ?? ''));
        if ($label === '') {
            $label = $this->watch->plamod_sku;
        }

        return new Envelope(
            subject: '[Operation V] Plamod in stock: '.$label,
        );
    }

    public function content(): Content
    {
        return new Content(
            text: 'mail.plamod-stock-watch-instock',
        );
    }
}
