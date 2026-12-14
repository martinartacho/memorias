<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Nota privada de un lector beta sobre un capítulo: solo la ven el autor y el admin. */
class NotaBeta extends Model
{
    protected $table = 'notas_beta';

    protected $fillable = ['narracion_id', 'subscriber_id', 'contenido', 'resuelta'];

    protected $casts = ['resuelta' => 'boolean'];

    public function narracion(): BelongsTo
    {
        return $this->belongsTo(Narracion::class);
    }

    public function subscriber(): BelongsTo
    {
        return $this->belongsTo(Subscriber::class);
    }
}
