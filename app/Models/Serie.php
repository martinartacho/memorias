<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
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
}
