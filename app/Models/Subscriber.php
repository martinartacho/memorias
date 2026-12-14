<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Subscriber extends Model
{
    protected $fillable = [
        'email',
        'nombre',
        'token',
        'verified_at',
        'solo_beta',
    ];

    protected $casts = [
        'verified_at' => 'datetime',
        'solo_beta' => 'boolean',
    ];

    /** Suscriptores de verdad: excluye a los invitados solo como lectores beta. */
    public function scopeSuscriptores($query)
    {
        return $query->where('solo_beta', false);
    }

    public function comments()
    {
        return $this->hasMany(\App\Models\NarracionComment::class);
    }

    public function isVerified(): bool
    {
        return $this->verified_at !== null;
    }

    public static function generateToken(): string
    {
        return Str::random(64);
    }

    /**
     * Comprueba si el token de la cookie corresponde a un suscriptor verificado.
     */
    public static function tokenIsValid(?string $token): bool
    {
        if (!$token) return false;

        return static::where('token', $token)
            ->whereNotNull('verified_at')
            ->exists();
    }
}
