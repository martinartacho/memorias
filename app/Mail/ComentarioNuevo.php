<?php

namespace App\Mail;

use App\Models\NarracionComment;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ComentarioNuevo extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public NarracionComment $comentario) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Nuevo comentario en «'.$this->comentario->narracion->titulo.'»',
        );
    }

    public function content(): Content
    {
        return new Content(view: 'emails.comentario-nuevo');
    }
}
