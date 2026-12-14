<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Narracion;
use App\Models\Serie;
use App\Models\Subscriber;

/** Enlace personal de acceso de un lector beta: deja la cookie del suscriptor y aterriza donde toca. */
class EnlaceBeta
{
    /** Lector de toda la serie: aterriza en la página de la serie (o en el primer capítulo si aún no hay ninguno publicado). */
    public static function serie(Serie $serie, Subscriber $subscriber): string
    {
        $capitulos = SerieOrden::cadenas()->get($serie->id)['capitulos'] ?? collect();
        $slug = $capitulos->first(fn ($c) => $c->estado === 'publicado' && $c->permiso_lectura !== 'privado')?->slug;

        if ($slug === null) {
            $primero = $capitulos->first(fn ($c) => $c->permiso_lectura !== 'privado')?->slug;

            return route('suscripcion.acceder', array_filter(['token' => $subscriber->token, 'redirect' => $primero]));
        }

        return route('suscripcion.acceder', ['token' => $subscriber->token, 'serie' => $slug]);
    }

    /** Lector de un solo capítulo: aterriza directamente en él. */
    public static function narracion(Narracion $narracion, Subscriber $subscriber): string
    {
        return route('suscripcion.acceder', ['token' => $subscriber->token, 'redirect' => $narracion->slug]);
    }
}
