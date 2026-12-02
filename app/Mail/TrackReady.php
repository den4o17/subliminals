<?php

namespace App\Mail;

use App\Models\Generation;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class TrackReady extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Generation $generation) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Ваш саблиминал готов');
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.track-ready', with: [
            'url' => $this->generation->url(),
            'days' => config('generator.keep_days'),
        ]);
    }
}
