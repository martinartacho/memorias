<?php

namespace App\Support;

use App\Models\Narracion;
use App\Models\Serie;
use Illuminate\Support\Collection;

/**
 * Series: una narración pertenece a una serie (serie_id). Si la serie tiene orden, cada capítulo
 * apunta al anterior (after_id); si no, sus capítulos van por fecha de publicación.
 * Aquí se agrupan para el listado y se calculan las cadenas para los formularios.
 */
class SerieOrden
{
    /**
     * Todas las series con sus capítulos (de cualquier estado) en el orden de la serie.
     * Datos ligeros: sin el texto de las narraciones.
     *
     * @return Collection<int, array{serie: Serie, capitulos: Collection<int, Narracion>}>
     */
    public static function cadenas(): Collection
    {
        $series = Serie::all()->keyBy('id');

        return Narracion::query()
            ->whereNotNull('serie_id')
            ->get(['id', 'slug', 'titulo', 'estado', 'after_id', 'serie_id', 'fecha_publicacion', 'permiso_lectura', 'user_id'])
            ->groupBy('serie_id')
            ->filter(fn ($miembros, $serieId) => $series->has($serieId))
            ->map(fn ($miembros, $serieId) => [
                'serie' => $series[$serieId],
                'capitulos' => self::ordenar($miembros, $series[$serieId]->ordenada),
            ]);
    }

    /** Orden de los capítulos de una serie: por cadena de capítulos si tiene orden, por fecha si no. */
    private static function ordenar(Collection $miembros, bool $ordenada): Collection
    {
        $porFecha = fn (Collection $c) => $c->sortBy([['fecha_publicacion', 'asc'], ['id', 'asc']])->values();

        if (! $ordenada) {
            return $porFecha($miembros);
        }

        $ids = $miembros->keyBy('id');
        $siguiente = $miembros->filter(fn (Narracion $n) => $n->after_id && $ids->has($n->after_id))->keyBy('after_id');
        $raices = $porFecha($miembros->filter(fn (Narracion $n) => ! $n->after_id || ! $ids->has($n->after_id)));

        $resultado = collect();
        $puestos = [];
        foreach ($raices as $raiz) {
            for ($actual = $raiz; $actual && ! isset($puestos[$actual->id]); $actual = $siguiente->get($actual->id)) {
                $puestos[$actual->id] = true;
                $resultado->push($actual);
            }
        }
        foreach ($miembros as $m) {
            if (! isset($puestos[$m->id])) {
                $resultado->push($m);
            }
        }

        return $resultado;
    }

    /**
     * Recibe las narraciones ya ordenadas como se quiera mostrar y devuelve la misma lista
     * con cada serie seguida, en el orden de la serie, donde cae su primer capítulo en la lista.
     */
    public static function agrupar(Collection $narraciones): Collection
    {
        $orden = self::cadenas()->map(fn ($c) => $c['capitulos']->pluck('id')->flip());
        $porId = $narraciones->keyBy('id');
        $resultado = collect();
        $puestas = [];

        foreach ($narraciones as $n) {
            if (isset($puestas[$n->id])) {
                continue;
            }

            if (! $n->serie_id || ! $orden->has($n->serie_id)) {
                $puestas[$n->id] = true;
                $resultado->push($n);

                continue;
            }

            $miembros = $narraciones->where('serie_id', $n->serie_id)->sortBy(fn ($m) => $orden[$n->serie_id][$m->id] ?? PHP_INT_MAX);
            foreach ($miembros as $m) {
                $puestas[$m->id] = true;
                $resultado->push($m);
            }
        }

        return $resultado;
    }

    /** Ids de esta narración y de todos los capítulos que cuelgan de ella (no pueden ser su «anterior»). */
    public static function descendientes(Narracion $narracion): array
    {
        $ids = [$narracion->id];
        $pendientes = [$narracion->id];

        while ($pendientes) {
            $hijos = Narracion::whereIn('after_id', $pendientes)->pluck('id')->all();
            $hijos = array_values(array_diff($hijos, $ids));
            $ids = array_merge($ids, $hijos);
            $pendientes = $hijos;
        }

        return $ids;
    }

    /** Narraciones que se pueden elegir como «va después de»: sin capítulo siguiente aún, y sin crear un ciclo. */
    public static function candidatas(?Narracion $actual = null): Collection
    {
        $excluir = $actual ? self::descendientes($actual) : [];

        return Narracion::query()
            ->where(function ($q) use ($actual) {
                $q->whereDoesntHave('siguiente');
                if ($actual?->after_id) {
                    $q->orWhere('id', $actual->after_id);
                }
            })
            ->when($excluir, fn ($q) => $q->whereNotIn('id', $excluir))
            ->orderBy('titulo')
            ->get(['id', 'titulo', 'after_id', 'serie_id']);
    }

    /**
     * Capítulos en promoción que los visitantes todavía no deben ver: de cada serie solo se enseñan los
     * próximos `$max` (por orden de capítulo); el resto se puede subir ya y se descubre cuando le toque.
     * Las narraciones sueltas no cuentan.
     *
     * @return array<int, int> ids ocultos
     */
    public static function ocultasPorAvance(?int $max = null): array
    {
        $max ??= (int) config('series.avance_visibles', 2);
        $ocultas = [];

        foreach (self::cadenas() as $cadena) {
            $cuenta = 0;
            foreach ($cadena['capitulos'] as $capitulo) {
                if ($capitulo->estado === 'promocion' && ($capitulo->fecha_publicacion->toDateString() > Narracion::limitePromocion() || ++$cuenta > $max)) {
                    $ocultas[] = $capitulo->id;
                }
            }
        }

        return $ocultas;
    }

    /**
     * Capítulos del libro de una serie completa: todos los que no son privados, publicados o en promoción.
     * Devuelve null si la serie no está completa (hay algún borrador o beta) o tiene menos de 2 capítulos.
     *
     * @return Collection<int, Narracion>|null
     */
    public static function capitulosSiCompleta(?int $serieId): ?Collection
    {
        return $serieId ? self::completa(self::cadenas()->get($serieId)['capitulos'] ?? null) : null;
    }

    /** Lo mismo, a partir de los capítulos ya cargados de una serie. */
    public static function completa(?Collection $capitulos): ?Collection
    {
        $capitulos = $capitulos?->filter(fn ($c) => $c->permiso_lectura !== 'privado')->values();

        if (! $capitulos || $capitulos->count() < 2) {
            return null;
        }

        return $capitulos->every(fn ($c) => in_array($c->estado, ['publicado', 'promocion'], true)) ? $capitulos : null;
    }

    /** Capítulo número N de la serie (1 si es el primero o va suelto). */
    public static function numeroDeCapitulo(Narracion $narracion): int
    {
        $n = 1;
        $visto = [$narracion->id];
        $actual = $narracion;

        while ($actual->after_id && ! in_array($actual->after_id, $visto, true)) {
            $actual = Narracion::find($actual->after_id);
            if (! $actual) {
                break;
            }
            $visto[] = $actual->id;
            $n++;
        }

        return $n;
    }
}
