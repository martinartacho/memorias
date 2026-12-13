<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\Serie;
use App\Models\Subscriber;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class LectorBetaInvitacion extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Serie $serie, public Subscriber $subscriber, public string $enlace) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Eres lector beta de «'.$this->serie->titulo.'»');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.lector-beta');
    }
}
