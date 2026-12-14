<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Narracion extends Model
{
    use HasFactory;

    protected $fillable = [
        'titulo',
        'contenido',
        'sinopsis',
        'slug',
        'fecha_publicacion',
        'estado',
        'user_id',
        'orden',
        'after_id',
        'serie_id',
        'pide_valoracion',
        'permiso_lectura',
        'count_feedback',
        'count_dislikes',
        'count_read',
    ];

    protected $casts = [
        'fecha_publicacion' => 'date',
        'pide_valoracion' => 'boolean',
    ];

    /** Este suscriptor puede leerla como beta ahora: lector de este texto o de su serie, con invitación vigente. */
    public function leeComoBeta(int $subscriberId): bool
    {
        $vigente = fn ($q, string $tabla) => $q->where(fn ($w) => $w->whereNull("$tabla.caduca_el")->orWhere("$tabla.caduca_el", '>', now()));

        return $this->lectoresBeta()->whereKey($subscriberId)->where(fn ($q) => $vigente($q, 'narracion_lector_beta'))->exists()
            || ($this->serie && $this->serie->lectoresBeta()->whereKey($subscriberId)->where(fn ($q) => $vigente($q, 'serie_lector_beta'))->exists());
    }

    public function notasBeta(): HasMany
    {
        return $this->hasMany(NotaBeta::class);
    }

    /** Suscriptores que leen esta narración antes de su publicación (lector beta de un solo texto). */
    public function lectoresBeta(): BelongsToMany
    {
        return $this->belongsToMany(Subscriber::class, 'narracion_lector_beta')->withPivot('caduca_el')->withTimestamps();
    }

    protected static function booted(): void
    {
        // Un capítulo que va después de otro entra en su serie (y la crea con orden si el anterior iba suelto)
        static::saving(function (Narracion $n) {
            if (! $n->after_id || $n->serie_id || ! ($previo = static::find($n->after_id))) {
                return;
            }

            if (! $previo->serie_id) {
                $serie = Serie::create([
                    'titulo' => trim((string) preg_replace('/\.?\s*Cap[ií]tulo\s*\d+.*$/iu', '', $previo->titulo)) ?: $previo->titulo,
                    'sinopsis' => $previo->sinopsis,
                    'ordenada' => true,
                ]);
                $previo->forceFill(['serie_id' => $serie->id])->saveQuietly();
            }

            $n->serie_id = $previo->serie_id;
        });
    }

    public function serie()
    {
        return $this->belongsTo(Serie::class, 'serie_id');
    }

    /** Solo estado=publicado (admin, featured, etc.) */
    public function scopePublicado($query)
    {
        return $query->where('estado', 'publicado');
    }

    /** Última fecha de publicación que se presenta en promoción (hoy + días configurados). */
    public static function limitePromocion(): string
    {
        return now()->addDays((int) config('series.promocion_dias', 45))->toDateString();
    }

    /** Publicado + Promocion: lo visible al público (con distintos niveles). Sin límite: también las lejanas. */
    public function scopeVisible($query, bool $conLimite = true)
    {
        if (! $conLimite) {
            return $query->whereIn('estado', ['publicado', 'promocion']);
        }

        // Promoción: solo las que se publican dentro de la ventana (por defecto 45 días)
        return $query->where(function ($q) {
            $q->where('estado', 'publicado')
                ->orWhere(fn ($p) => $p->where('estado', 'promocion')->where('fecha_publicacion', '<=', self::limitePromocion()));
        });
    }

    public function scopeOrderByFecha($query, $direction = 'desc')
    {
        return $query->orderBy('fecha_publicacion', $direction);
    }

    public function getExcerptAttribute(): string
    {
        return Str::limit(strip_tags($this->contenido), 200);
    }

    /** Número de palabras del contenido (sin HTML, compatible con español) */
    public function getPalabraCountAttribute(): int
    {
        $texto = strip_tags($this->contenido);
        $partes = preg_split('/\s+/u', trim($texto), -1, PREG_SPLIT_NO_EMPTY);

        return $partes ? count($partes) : 0;
    }

    /** Devuelve true si el estado es promocion */
    public function esPromocion(): bool
    {
        return $this->estado === 'promocion';
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /** Comentarios de suscriptores */
    public function comments()
    {
        return $this->hasMany(NarracionComment::class)->latest();
    }

    /** Nodos de líneas argumentales en que participa esta narración */
    public function nodosLinea()
    {
        return $this->hasMany(LineaNarracion::class);
    }

    /** Líneas argumentales a las que pertenece */
    public function lineas()
    {
        return $this->belongsToMany(Linea::class, 'linea_narracion')
            ->withPivot(['etiqueta', 'orden']);
    }

    public function scopeConPermisoLectura($query, $user = null)
    {
        if (! $user) {
            return $query->where('permiso_lectura', 'publico');
        }

        return $query->where(function ($q) use ($user) {
            $q->where('permiso_lectura', 'publico')
                ->orWhere('permiso_lectura', 'seguidores')
                ->orWhere('user_id', $user->id);
        });
    }

    /** Capítulo anterior de la serie (null = suelta o capítulo 1) */
    public function anterior()
    {
        return $this->belongsTo(Narracion::class, 'after_id');
    }

    /** Capítulo siguiente de la serie */
    public function siguiente()
    {
        return $this->hasOne(Narracion::class, 'after_id');
    }

    public function scopeByOrden($query, $direction = 'asc')
    {
        return $query->orderBy('orden', $direction);
    }
}
