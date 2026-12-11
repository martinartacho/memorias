<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NarracionComment extends Model
{
    protected $fillable = [
        'narracion_id',
        'subscriber_id',
        'contenido',
    ];

    public function narracion()
    {
        return $this->belongsTo(Narracion::class);
    }

    public function subscriber()
    {
        return $this->belongsTo(Subscriber::class);
    }

    /**
     * Nombre público del suscriptor en los comentarios: anónimo, nunca parte de su correo.
     * Ejemplo: "Lector 7"
     */
    public function getAliasAttribute(): string
    {
        return 'Lector '.$this->subscriber_id;
    }
}
