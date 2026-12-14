<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Serie extends Model
{
    protected $table = 'series';

    protected $fillable = ['titulo', 'sinopsis', 'ordenada'];

    protected $casts = ['ordenada' => 'boolean'];

    public function narraciones(): HasMany
    {
        return $this->hasMany(Narracion::class, 'serie_id');
    }

    /** Suscriptores que leen los capítulos de esta serie antes de su publicación. */
    public function lectoresBeta(): BelongsToMany
    {
        return $this->belongsToMany(Subscriber::class, 'serie_lector_beta')->withPivot('caduca_el')->withTimestamps();
    }
}
