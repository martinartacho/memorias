<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\Narracion;
use App\Models\Serie;
use App\Models\Subscriber;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;

class LectorBetaInvitacion extends Mailable
{
    use Queueable, SerializesModels;

    public string $titulo;

    public bool $esCapitulo;

    public function __construct(public ?Serie $serie, public Subscriber $subscriber, public string $enlace, public ?Narracion $narracion = null, public string $remitente = '', public ?Carbon $caduca = null)
    {
        $this->esCapitulo = $narracion !== null;
        $this->titulo = $narracion?->titulo ?? (string) $serie?->titulo;
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Eres lector beta de «'.$this->titulo.'»');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.lector-beta');
    }
}
