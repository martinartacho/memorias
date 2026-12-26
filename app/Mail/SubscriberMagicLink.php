<?php

namespace App\Mail;

use App\Models\Subscriber;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class SubscriberMagicLink extends Mailable
{
    use Queueable, SerializesModels;

    public string $accessUrl;
    public string $unsubscribeUrl;
    public ?string $narracionTitulo;

    public bool $libro;

    public function __construct(
        public Subscriber $subscriber,
        ?string $redirectSlug = null,
        ?string $narracionTitulo = null,
        bool $libro = false,
        bool $qr = false
    ) {
        $params = ['token' => $subscriber->token];
        if ($redirectSlug) {
            $params['redirect'] = $redirectSlug;
        }
        if ($libro && $redirectSlug) {
            $params['libro'] = 1;
            if ($qr) {
                $params['qr'] = 1;
            }
        }
        $this->libro = $libro && (bool) $redirectSlug;

        $this->accessUrl      = route('suscripcion.acceder', $params);
        $this->unsubscribeUrl = route('suscripcion.baja', ['token' => $subscriber->token]);
        $this->narracionTitulo = $narracionTitulo;
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Tu acceso a Memorias sin orden',
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'emails.subscriber-magic-link',
        );
    }

    public function attachments(): array
    {
        return [];
    }
}
