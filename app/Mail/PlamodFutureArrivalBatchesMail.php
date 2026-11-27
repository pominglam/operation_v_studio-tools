<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\PlamodFutureArrivalBatch;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;

final class PlamodFutureArrivalBatchesMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    /**
     * @param  Collection<int, PlamodFutureArrivalBatch>  $batches
     */
    public function __construct(
        public readonly Collection $batches,
    ) {}

    public function envelope(): Envelope
    {
        $bandai = $this->batches->first(static fn (PlamodFutureArrivalBatch $b): bool => $b->is_bandai_hobby);
        $count = $this->batches->count();

        if ($bandai instanceof PlamodFutureArrivalBatch && $count === 1) {
            $subject = '[Operation V] NEW Bandai Hobby future arrival: '.$bandai->name;
        } elseif ($bandai instanceof PlamodFutureArrivalBatch) {
            $others = $count - 1;
            $subject = '[Operation V] NEW Bandai Hobby future arrival (+'.$others.' other batch'.($others === 1 ? '' : 'es').')';
        } elseif ($count === 1) {
            $only = $this->batches->first();
            $subject = '[Operation V] NEW Plamod future arrival: '.($only?->name ?? 'batch');
        } else {
            $subject = '[Operation V] NEW Plamod future arrivals ('.$count.')';
        }

        return new Envelope(subject: $subject);
    }

    public function content(): Content
    {
        return new Content(
            text: 'mail.plamod-future-arrival-batches',
        );
    }
}
