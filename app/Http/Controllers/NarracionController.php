<?php

namespace App\Http\Controllers;

use App\Mail\ComentarioNuevo;
use App\Models\Narracion;
use App\Models\NarracionComment;
use App\Models\NarracionReaction;
use App\Models\Serie;
use App\Models\Subscriber;
use App\Models\User;
use App\Support\EpubSerie;
use App\Support\QrSvg;
use App\Support\SerieOrden;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Mpdf\Mpdf;

class NarracionController extends Controller
{
    // ─────────────────────────────────────────────────────────────────────────
    // Helpers de permisos
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Devuelve true si la cookie del request corresponde a un suscriptor verificado.
     */
    private function esSubscritorVerificado(Request $request): bool
    {
        return Subscriber::tokenIsValid($request->cookie('subscriber_token'));
    }

    /** Suscriptor verificado de este navegador, si lo hay. */
    private function suscriptorVerificado(Request $request): ?Subscriber
    {
        $token = $request->cookie('subscriber_token');

        return $token ? Subscriber::where('token', $token)->whereNotNull('verified_at')->first() : null;
    }

    /** @return array<int, int> ids de las series de las que este suscriptor es lector beta */
    private function seriesBeta(Request $request): array
    {
        $s = $this->suscriptorVerificado($request);

        return $s ? DB::table('serie_lector_beta')->where('subscriber_id', $s->id)->where(fn ($q) => $q->whereNull('caduca_el')->orWhere('caduca_el', '>', now()))->pluck('serie_id')->map(fn ($id) => (int) $id)->all() : [];
    }

    /** @return array<int, int> ids de las narraciones de las que este suscriptor es lector beta */
    private function narracionesBeta(Request $request): array
    {
        $s = $this->suscriptorVerificado($request);

        return $s ? DB::table('narracion_lector_beta')->where('subscriber_id', $s->id)->where(fn ($q) => $q->whereNull('caduca_el')->orWhere('caduca_el', '>', now()))->pluck('narracion_id')->map(fn ($id) => (int) $id)->all() : [];
    }

    /** Lector beta de esta narración: de toda su serie o solo de ella. */
    private function esLectorBeta(Request $request, Narracion $narracion): bool
    {
        return ($narracion->serie_id && in_array((int) $narracion->serie_id, $this->seriesBeta($request), true))
            || in_array($narracion->id, $this->narracionesBeta($request), true);
    }

    /** Identificador de quien vota: mismo criterio para votar y para comprobar que ya votó. */
    private function identificadorVotante(Request $request): string
    {
        if ($this->esAdmin() || auth()->check()) {
            return 'u:'.auth()->id();
        }

        if ($this->esSubscritorVerificado($request)) {
            return 's:'.$request->cookie('subscriber_token');
        }

        return 'ip:'.md5($request->ip().$request->userAgent());
    }

    private function haValorado(Request $request, Narracion $narracion): bool
    {
        return NarracionReaction::where('narracion_id', $narracion->id)
            ->where('identifier', $this->identificadorVotante($request))
            ->exists();
    }

    /** Capítulo anterior/siguiente, número de capítulo y voto propio, para la vista de una narración. */
    private function datosSerie(Request $request, Narracion $narracion, bool $esAdmin): array
    {
        $visibles = fn () => Narracion::where(fn ($q) => $q->visible(! $esAdmin)->when($esAdmin, fn ($b) => $b->orWhere('estado', 'beta')))
            ->when(! $esAdmin, fn ($q) => $q->where('permiso_lectura', '!=', 'privado'));

        $serie = $narracion->serie_id ? $narracion->serie : null;
        $conOrden = $serie === null || $serie->ordenada;

        $anterior = $conOrden && $narracion->after_id ? $visibles()->find($narracion->after_id) : null;
        $siguiente = $conOrden ? $visibles()->where('after_id', $narracion->id)->first() : null;
        if ($siguiente && ! $esAdmin && in_array($siguiente->id, SerieOrden::ocultasPorAvance(), true)) {
            $siguiente = null;
        }

        return [
            'anterior' => $anterior,
            'siguiente' => $siguiente,
            'enSerie' => $serie !== null && Narracion::where('serie_id', $serie->id)->count() > 1,
            'capitulo' => ($anterior || $siguiente) ? SerieOrden::numeroDeCapitulo($narracion) : null,
            'miVoto' => NarracionReaction::where('narracion_id', $narracion->id)
                ->where('identifier', $this->identificadorVotante($request))
                ->value('tipo'),
        ];
    }

    /**
     * Devuelve true si el usuario autenticado puede administrar.
     */
    private function esAdmin(): bool
    {
        return auth()->check() && auth()->user()->canAccessAdmin();
    }

    /**
     * Verifica que el usuario tiene permiso para editar/borrar esta narración.
     * Admin: acceso total. Editor: solo sus propias narraciones.
     */
    private function autorizarEdicion(Narracion $narracion): void
    {
        $user = auth()->user();
        if ($user->isEditor() && $narracion->user_id !== $user->id) {
            abort(403, 'Solo puedes editar tus propias narraciones.');
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Listado público
    // ─────────────────────────────────────────────────────────────────────────

    public function index(Request $request)
    {
        $esSubscriptor = $this->esSubscritorVerificado($request);
        $esAdmin = $this->esAdmin();
        $hoy = now()->toDateString();
        $q = trim($request->input('q', ''));

        // Base: publicado + promocion
        // Las fechas futuras se muestran a todos como teaser (el contenido
        // queda bloqueado hasta la fecha; ver show())
        $query = Narracion::visible(! $esAdmin);

        // Filtro de permiso_lectura según rol
        if ($esAdmin) {
            // Admin ve todo: público + seguidores + privado
        } elseif ($esSubscriptor) {
            $query->where('permiso_lectura', '!=', 'privado');
        } else {
            $query->where('permiso_lectura', 'publico');
        }

        // Los capítulos de serie que todavía no tocan (más allá de los próximos) no se listan a visitantes
        if (! $esAdmin && ($ocultasAvance = SerieOrden::ocultasPorAvance())) {
            $query->whereNotIn('id', $ocultasAvance);
        }

        // Búsqueda por título
        if ($q !== '') {
            $query->where('titulo', 'like', '%'.$q.'%');
        }

        // Ordenación
        $orden = $request->input('orden', 'fecha_desc');
        match ($orden) {
            'fecha_asc' => $query->orderBy('fecha_publicacion', 'asc'),
            'titulo_asc' => $query->orderBy('titulo', 'asc'),
            'titulo_desc' => $query->orderBy('titulo', 'desc'),
            default => $query->orderBy('fecha_publicacion', 'desc'),
        };

        // Narración destacada: solo cuando no hay búsqueda activa
        $featured = null;
        if ($q === '') {
            $featured = Narracion::publicado()
                ->where('permiso_lectura', 'publico')
                ->where('fecha_publicacion', '<=', $hoy)
                ->whereNull('after_id')
                ->orderBy('orden', 'desc')
                ->orderByFecha()
                ->first();
        }

        // Primer capítulo de cada serie con más de un capítulo: lleva el enlace «Ver toda la serie»
        $primerosDeSerie = SerieOrden::cadenas()->filter(fn ($c) => $c['capitulos']->count() > 1)
            ->map(fn ($c) => $c['capitulos']->first()->id)->values()->all();

        // Cada serie con capítulos publicados se presenta con su propia tarjeta (la del destacado, primero)
        // y sus capítulos no se repiten en el listado general (salvo al buscar)
        $seriesCards = $q === '' ? $this->tarjetasDeSeries($request, $featured, $esAdmin, $esSubscriptor, $primerosDeSerie) : collect();
        $featuredEsSerie = $featured && $featured->serie_id && $seriesCards->contains(fn ($c) => $c['serie_id'] === $featured->serie_id);
        if ($seriesCards->isNotEmpty()) {
            $query->whereNotIn('id', $seriesCards->flatMap(fn ($c) => $c['ids'])->all());
        }

        if (Narracion::whereNotNull('serie_id')->exists()) {
            $todas = SerieOrden::agrupar($query->get());
            $pagina = max(1, (int) $request->input('page', 1));
            $narraciones = new LengthAwarePaginator(
                $todas->forPage($pagina, 50)->values(),
                $todas->count(),
                50,
                $pagina,
                ['path' => $request->url(), 'query' => $request->query()],
            );
        } else {
            $narraciones = $query->paginate(50)->withQueryString();
        }

        // Títulos ocultos para visitantes anónimos (teaser de seguidores)
        $ocultas = collect();
        if (! $esAdmin && ! $esSubscriptor && $q === '') {
            $ocultas = Narracion::publicado()
                ->where('permiso_lectura', 'seguidores')
                ->where('fecha_publicacion', '<=', $hoy)
                ->orderByFecha()
                ->pluck('titulo');
        }

        return view('narraciones.index-literario',
            compact('narraciones', 'featured', 'seriesCards', 'featuredEsSerie', 'esSubscriptor', 'esAdmin', 'ocultas', 'q', 'orden', 'primerosDeSerie'));
    }

    /** Página con todas las series. */
    public function series(Request $request)
    {
        $esAdmin = $this->esAdmin();
        $esSubscriptor = $this->esSubscritorVerificado($request);
        $seriesCards = $this->tarjetasDeSeries($request, null, $esAdmin, $esSubscriptor);
        $seriesBeta = $this->seriesBeta($request);
        $capitulosBeta = $this->narracionesBeta($request);
        $betaSeries = $seriesCards
            ->filter(fn ($c) => in_array($c['serie_id'], $seriesBeta, true) || array_intersect($c['ids'], $capitulosBeta))
            ->pluck('serie_id')->values()->all();

        return view('narraciones.series-literario', compact('seriesCards', 'betaSeries'));
    }

    /** Una tarjeta por serie (con más de un capítulo ya publicado), la del destacado primero y luego por fecha. */
    private function tarjetasDeSeries(Request $request, ?Narracion $featured, bool $esAdmin, bool $esSubscriptor): Collection
    {
        $ocultasAvance = $esAdmin ? [] : SerieOrden::ocultasPorAvance();

        $tarjetas = SerieOrden::cadenas()->map(function (array $cadena, int $serieId) use ($request, $esAdmin, $ocultasAvance) {
            $capitulos = $this->capitulosDeSerie($cadena['capitulos']->first(), $esAdmin);
            if ($capitulos->count() < 2) {
                return null;
            }

            $libroCompleto = SerieOrden::completa($cadena['capitulos']) !== null;

            return $this->presentacionDeSerie($capitulos->first()) + [
                'serie_id' => $serieId,
                'qrSvg' => $libroCompleto ? QrSvg::svg(route('narraciones.serie.epub', [$capitulos->first()->slug, 'qr' => 1]), 120) : null,
                'primero' => $capitulos->first(),
                'ids' => $cadena['capitulos']->pluck('id')->all(),
                'capitulos' => $capitulos,
                'leidas' => $this->capitulosLeidos($request, $capitulos),
                'proximos' => $cadena['capitulos']
                    ->filter(fn ($c) => $c->estado === 'promocion' && ! in_array($c->id, $ocultasAvance, true))
                    ->values(),
            ];
        })->filter()->values();

        return $tarjetas->sortBy([
            fn ($a, $b) => (($b['serie_id'] === $featured?->serie_id) <=> ($a['serie_id'] === $featured?->serie_id)),
            fn ($a, $b) => $b['primero']->fecha_publicacion <=> $a['primero']->fecha_publicacion,
        ])->values();
    }

    /** Capítulos visibles de la serie a la que pertenece esta narración, en orden de la serie. */
    private function capitulosDeSerie(Narracion $narracion, bool $esAdmin): Collection
    {
        if (! $narracion->serie_id) {
            return collect();
        }

        $orden = SerieOrden::cadenas()->get($narracion->serie_id)['capitulos'] ?? collect();

        $visibles = Narracion::publicado()
            ->where('fecha_publicacion', '<=', now()->toDateString())
            ->whereIn('id', $orden->pluck('id'))
            ->when(! $esAdmin, fn ($q) => $q->where('permiso_lectura', '!=', 'privado'))
            ->get()->keyBy('id');

        return $orden->map(fn ($c) => $visibles->get($c->id))->filter()->values();
    }

    /** Los capítulos de la lista, con su texto, en el mismo orden. */
    private function capitulosConTexto(Collection $capitulos): Collection
    {
        $porId = Narracion::whereIn('id', $capitulos->pluck('id'))->get()->keyBy('id');

        return $capitulos->map(fn ($c) => $porId->get($c->id))->filter()->values();
    }

    /** Capítulos ya leídos por esta persona (cookie del navegador + registro de lecturas). */
    private function capitulosLeidos(Request $request, Collection $capitulos): array
    {
        $leidas = array_filter(array_map('intval', explode(',', (string) $request->cookie('narraciones_leidas'))));
        $leidas = array_merge($leidas, DB::table('narracion_lecturas')
            ->where('identifier', $this->identificadorVotante($request))
            ->whereIn('narracion_id', $capitulos->pluck('id'))
            ->pluck('narracion_id')->all());

        return array_values(array_unique($leidas));
    }

    /** Título de la serie y sinopsis (la de la serie o la del capítulo 1; si no hay, el arranque del texto). */
    private function presentacionDeSerie(Narracion $primero): array
    {
        $serie = $primero->serie;
        $resumen = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace(['</p>', '</h3>', '</h2>', '<br>', '<br/>'], ' ', (string) $primero->contenido)))));
        $sinopsis = filled($serie?->sinopsis) ? $serie->sinopsis : $primero->sinopsis;

        return [
            'tituloSerie' => $serie?->titulo ?: (trim((string) preg_replace('/\.?\s*Cap[ií]tulo\s*\d+.*$/iu', '', $primero->titulo)) ?: $primero->titulo),
            'resumen' => filled($sinopsis) ? trim($sinopsis) : Str::limit($resumen, 380),
        ];
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Página de una serie por capítulos
    // ─────────────────────────────────────────────────────────────────────────

    public function serie(Request $request, string $slug)
    {
        $esAdmin = $this->esAdmin();
        $hoy = now()->toDateString();
        $visibles = fn () => Narracion::publicado()
            ->where('fecha_publicacion', '<=', $hoy)
            ->when(! $esAdmin, fn ($q) => $q->where('permiso_lectura', '!=', 'privado'));

        $narracion = $visibles()->where('slug', $slug)->firstOrFail();

        $capitulos = $this->capitulosDeSerie($narracion, $esAdmin);

        if ($capitulos->count() < 2) {
            return redirect()->route('narraciones.show', $slug);
        }

        $primero = $capitulos->first();
        $esSubscriptor = $this->esSubscritorVerificado($request);

        $serieBeta = in_array((int) $narracion->serie_id, $this->seriesBeta($request), true);
        $capitulosBeta = $this->narracionesBeta($request);
        $anticipados = ($serieBeta || $capitulosBeta)
            ? (SerieOrden::cadenas()->get($narracion->serie_id)['capitulos'] ?? collect())
                ->filter(fn ($c) => in_array($c->estado, ['promocion', 'beta'], true) && $c->permiso_lectura !== 'privado'
                    && ($serieBeta || in_array($c->id, $capitulosBeta, true)))->values()
            : collect();

        return view('narraciones.serie-literario', $this->presentacionDeSerie($primero) + [
            'anticipados' => $anticipados,
            'capitulos' => $capitulos,
            'primero' => $primero,
            'leidas' => $this->capitulosLeidos($request, $capitulos),
            'lecturas' => $capitulos->sum('count_read'),
            'esSubscriptor' => $esSubscriptor,
            'esAdmin' => $esAdmin,
            'libroCompleto' => $libroCompleto = SerieOrden::capitulosSiCompleta($narracion->serie_id) !== null,
            'qrSvg' => $libroCompleto ? QrSvg::svg(route('narraciones.serie.epub', [$primero->slug, 'qr' => 1]), 180) : null,
        ]);
    }

    /** Página con el código QR grande para descargar la serie completa (para enseñarlo o imprimirlo). */
    public function serieQr(string $slug)
    {
        $narracion = Narracion::publicado()
            ->where('fecha_publicacion', '<=', now()->toDateString())
            ->where('permiso_lectura', '!=', 'privado')
            ->where('slug', $slug)
            ->firstOrFail();

        $completa = SerieOrden::capitulosSiCompleta($narracion->serie_id);
        abort_unless($completa, 404);

        $primero = $this->capitulosDeSerie($narracion, false)->first() ?? $narracion;
        $enlace = route('narraciones.serie.epub', $primero->slug);

        return view('narraciones.serie-qr', $this->presentacionDeSerie($primero) + [
            'capitulosN' => $completa->count(),
            'enlace' => $enlace,
            'qrSvg' => QrSvg::svg(route('narraciones.serie.epub', [$primero->slug, 'qr' => 1]), 360),
            'urlSerie' => route('narraciones.serie', $primero->slug),
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Detalle de narración
    // ─────────────────────────────────────────────────────────────────────────

    public function show(Request $request, $slug)
    {
        $esAdmin = $this->esAdmin();

        // Visitantes: publicado + promocion. El admin también puede previsualizar borradores.
        $narracion = Narracion::where('slug', $slug)
            ->when(! $esAdmin, fn ($query) => $query->where(fn ($q) => $q->visible(false)->orWhere('estado', 'beta')))
            ->first();

        if (! $narracion) {
            $sinNumero = preg_replace('/-\d{9,}$/', '', $slug);

            if ($sinNumero !== $slug && Narracion::where('slug', $sinNumero)->when(! $esAdmin, fn ($query) => $query->visible())->exists()) {
                return redirect()->route('narraciones.show', $sinNumero, 301);
            }

            abort(404);
        }

        $esBeta = ! $esAdmin
            && in_array($narracion->estado, ['promocion', 'beta'], true)
            && $narracion->permiso_lectura !== 'privado'
            && $this->esLectorBeta($request, $narracion);

        if ($esBeta) {
            $this->suscriptorVerificado($request)?->registrarAcceso();
        }

        // Estado «beta»: solo admin/editor y lectores beta; para el resto no existe
        if ($narracion->estado === 'beta' && ! $esAdmin && ! $esBeta) {
            abort(404);
        }

        if (! in_array($narracion->estado, ['publicado', 'promocion'], true) && ! $esBeta) {
            $this->autorizarEdicion($narracion);
        }

        if (! $esAdmin && ! $esBeta && in_array($narracion->id, SerieOrden::ocultasPorAvance(), true)) {
            abort(404);
        }

        // Una promoción más lejana que la ventana (45 días) no se presenta, salvo a admin y lectores beta
        if (! $esAdmin && ! $esBeta && $narracion->estado === 'promocion' && $narracion->fecha_publicacion->toDateString() > Narracion::limitePromocion()) {
            abort(404);
        }

        $esSubscriptor = $this->esSubscritorVerificado($request);
        $hoy = now()->toDateString();
        $esFutura = $narracion->fecha_publicacion->toDateString() > $hoy;

        // Suscriptor activo (para comentarios)
        $subscriber = $esSubscriptor
            ? Subscriber::where('token', $request->cookie('subscriber_token'))->first()
            : null;

        // Comentarios públicos (solo narraciones no futuras)
        $comentarios = $esFutura ? collect() : $narracion->comments()->with('subscriber')->get();

        // Comentario propio del suscriptor actual (null si no ha comentado)
        $miComentario = ($subscriber && ! $esFutura)
            ? NarracionComment::where('narracion_id', $narracion->id)
                ->where('subscriber_id', $subscriber->id)
                ->first()
            : null;

        $serie = $this->datosSerie($request, $narracion, $esAdmin || $esBeta);

        // Notas privadas de lectores beta: el lector ve las suyas; admin y autor ven todas
        $notasBeta = collect();
        $notasParaAutor = false;
        if ($esBeta && $subscriber) {
            $notasBeta = $narracion->notasBeta()->where('subscriber_id', $subscriber->id)->oldest()->get();
        } elseif ($esAdmin && (auth()->user()->isAdmin() || (int) $narracion->user_id === auth()->id())) {
            $notasBeta = $narracion->notasBeta()->with('subscriber')->oldest()->get();
            $notasParaAutor = true;
        }

        // Lector beta: ve el texto de los capítulos en promoción de su serie (no cuenta como lectura)
        if ($esBeta) {
            return view('narraciones.show-literario',
                array_merge(compact('narracion', 'esAdmin', 'esBeta', 'esSubscriptor', 'esFutura', 'subscriber', 'comentarios', 'miComentario', 'notasBeta', 'notasParaAutor'), $serie));
        }

        // Admin ve todo sin restricciones
        if ($esAdmin) {
            return view('narraciones.show-literario',
                array_merge(compact('narracion', 'esAdmin', 'esSubscriptor', 'esFutura', 'subscriber', 'comentarios', 'miComentario', 'notasBeta', 'notasParaAutor'), $serie));
        }

        // Privadas: nunca accesibles públicamente
        if ($narracion->permiso_lectura === 'privado') {
            abort(404);
        }

        $canAccess = match ($narracion->permiso_lectura) {
            'publico' => true,
            'seguidores' => $esSubscriptor,
            default => false,
        };

        if (! $canAccess) {
            return redirect()->route('suscripcion.form', ['slug' => $slug]);
        }

        // Narración con fecha futura: mostrar página de "próximamente"
        // (no contabilizar lectura)
        if ($esFutura) {
            return view('narraciones.show-literario',
                array_merge(compact('narracion', 'esAdmin', 'esSubscriptor', 'esFutura', 'subscriber', 'comentarios', 'miComentario'), $serie));
        }

        // Serie por capítulos: si el capítulo anterior lo pide, hay que haberlo valorado (👍 o 👎)
        if ($narracion->after_id && $narracion->estado === 'publicado') {
            $previo = Narracion::publicado()
                ->where('fecha_publicacion', '<=', $hoy)
                ->find($narracion->after_id);

            if ($previo && $previo->pide_valoracion && ! $this->haValorado($request, $previo)) {
                return redirect()->route('narraciones.show', $previo->slug)
                    ->with('serie_aviso', 'Para seguir con el siguiente capítulo, valora primero este con 👍 o 👎.');
            }
        }

        // Promocion: acceso permitido pero contenido limitado en la vista
        // Marca de «leído» en este navegador para la página de la serie
        $leidasCookie = array_filter(array_map('intval', explode(',', (string) $request->cookie('narraciones_leidas'))));
        $leidasCookie[] = $narracion->id;
        Cookie::queue('narraciones_leidas', implode(',', array_slice(array_unique($leidasCookie), -300)), 60 * 24 * 365);

        // Lectura única por visitante: recargar o volver a abrir no suma
        $nuevaLectura = DB::table('narracion_lecturas')->insertOrIgnore([
            'narracion_id' => $narracion->id,
            'identifier' => $this->identificadorVotante($request),
            'created_at' => now(),
        ]);
        if ($nuevaLectura) {
            $narracion->increment('count_read');
        }

        return view('narraciones.show-literario',
            array_merge(compact('narracion', 'esAdmin', 'esSubscriptor', 'esFutura', 'subscriber', 'comentarios', 'miComentario'), $serie));
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Descarga PDF
    // ─────────────────────────────────────────────────────────────────────────

    /** Descarga de una serie completa como libro EPUB (solo suscriptores y admin, como el PDF). */
    public function downloadSerieEpub(Request $request, string $slug)
    {
        $esAdmin = $this->esAdmin();
        $narracion = Narracion::publicado()
            ->where('fecha_publicacion', '<=', now()->toDateString())
            ->where('slug', $slug)
            ->firstOrFail();

        if (! $esAdmin && ! $this->esSubscritorVerificado($request)) {
            return redirect()->route('suscripcion.form', array_filter(['slug' => $slug, 'libro' => 1, 'qr' => $request->boolean('qr') ? 1 : null]));
        }

        $completa = SerieOrden::capitulosSiCompleta($narracion->serie_id);
        $capitulos = $completa
            ? $this->capitulosConTexto($completa)
            : $this->capitulosDeSerie($narracion, $esAdmin);
        if ($capitulos->count() < 2) {
            abort(404);
        }

        $email = $esAdmin
            ? auth()->user()->email
            : (Subscriber::where('token', $request->cookie('subscriber_token'))->value('email') ?? 'suscriptor');
        $presentacion = $this->presentacionDeSerie($capitulos->first());
        $autor = $capitulos->first()->user?->name ?: __('site.name');

        $siguiente = $completa ? null : SerieOrden::cadenas()->get($narracion->serie_id)['capitulos']
            ->first(fn ($c) => $c->estado === 'promocion' && $c->permiso_lectura !== 'privado' && ! in_array($c->id, SerieOrden::ocultasPorAvance(), true));
        $proximo = $siguiente ? [
            'titulo' => trim((string) preg_replace('/^.*?Cap[ií]tulo\s*\d+\s*[—–-]\s*/iu', '', $siguiente->titulo)) ?: $siguiente->titulo,
            'fecha' => $siguiente->fecha_publicacion->translatedFormat('j \d\e F'),
        ] : null;

        if (! $esAdmin) {
            DB::table('serie_descargas')->insert([
                'serie_id' => $narracion->serie_id,
                'subscriber_id' => $this->suscriptorVerificado($request)?->id,
                'completa' => $completa !== null,
                'origen' => $request->boolean('qr') ? 'qr' : 'web',
                'created_at' => now(),
            ]);
        }

        $ruta = (new EpubSerie)->generar($presentacion['tituloSerie'], $capitulos->first()->serie?->sinopsis ?: $capitulos->first()->sinopsis, $capitulos, $autor, __('site.name'), $email, url('/'), $proximo, [
            'serie' => route('narraciones.serie', $narracion->slug),
            'suscripcion' => route('suscripcion.form'),
        ]);

        return response()->download($ruta, Str::slug($presentacion['tituloSerie']).'.epub', ['Content-Type' => 'application/epub+zip'])
            ->deleteFileAfterSend(true);
    }

    public function downloadPdf(Request $request, string $slug)
    {
        // Solo narración publicada (no borradores ni solo-promo sin fecha)
        $narracion = Narracion::where('slug', $slug)
            ->where('estado', 'publicado')
            ->firstOrFail();

        $esAdmin = $this->esAdmin();
        $esSubscriptor = $this->esSubscritorVerificado($request);
        $hoy = now()->toDateString();

        // Narraciones con fecha futura: no disponibles aún
        if ($narracion->fecha_publicacion->toDateString() > $hoy && ! $esAdmin) {
            abort(403, 'Esta narración aún no está disponible.');
        }

        // Acceso: solo suscriptores y admins
        if (! $esAdmin && ! $esSubscriptor) {
            return redirect()->route('suscripcion.form', ['slug' => $slug]);
        }

        // Privadas: solo admin
        if ($narracion->permiso_lectura === 'privado' && ! $esAdmin) {
            abort(403);
        }

        // Obtener el email del suscriptor o del admin autenticado
        if ($esAdmin) {
            $emailSuscriptor = auth()->user()->email;
        } else {
            $subscriber = Subscriber::where('token', $request->cookie('subscriber_token'))->first();
            $emailSuscriptor = $subscriber?->email ?? 'suscriptor';
        }

        // Renderizar la vista HTML del PDF
        $html = view('pdf.narracion', compact('narracion', 'emailSuscriptor'))->render();

        // Generar PDF con mPDF
        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => 'A4',
            'margin_left' => 25,
            'margin_right' => 25,
            'margin_top' => 20,
            'margin_bottom' => 20,
            'tempDir' => sys_get_temp_dir(),
        ]);

        // Pie de página en cada hoja
        $mpdf->SetHTMLFooter('
            <table width="100%" style="font-family:\'Courier New\',monospace; font-size:6pt;
                   letter-spacing:0.1em; text-transform:uppercase; color:#b0a898; border-top:0.5pt solid #e0d8d0;">
              <tr>
                <td>Documento para: <strong>'.htmlspecialchars($emailSuscriptor).'</strong></td>
                <td align="right">'.__('site.name').' &nbsp;·&nbsp; Pág. {PAGENO}/{nbpg}</td>
              </tr>
            </table>
        ');

        // Cifrado: contraseña de usuario = email del suscriptor
        //          contraseña de propietario = aleatoria (impide modificar el PDF)
        $mpdf->SetProtection(
            ['print', 'copy'],            // permisos permitidos
            $emailSuscriptor,             // contraseña de apertura (usuario)
            Str::random(32)               // contraseña de propietario (solo para edición)
        );

        $mpdf->WriteHTML($html);

        // Nombre de archivo limpio
        $filename = Str::slug($narracion->titulo).'.pdf';

        return response($mpdf->Output($filename, 'S'))
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'attachment; filename="'.$filename.'"');
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Reacciones 👍 👎
    // ─────────────────────────────────────────────────────────────────────────

    public function react(Request $request, string $slug)
    {
        $request->validate(['tipo' => 'required|in:like,dislike']);

        $narracion = Narracion::where('slug', $slug)
            ->where('estado', 'publicado')
            ->where('fecha_publicacion', '<=', now()->toDateString())
            ->firstOrFail();

        // Construir identificador único del votante
        $identifier = $this->identificadorVotante($request);

        // Intentar insertar; si ya existe (unique constraint) → ya votó
        $yaVotado = NarracionReaction::where('narracion_id', $narracion->id)
            ->where('identifier', $identifier)
            ->exists();

        if ($yaVotado) {
            return response()->json([
                'ok' => false,
                'motivo' => 'ya_votado',
                'likes' => $narracion->count_feedback,
                'dislikes' => $narracion->count_dislikes,
            ]);
        }

        // Registrar reacción e incrementar contador
        NarracionReaction::create([
            'narracion_id' => $narracion->id,
            'identifier' => $identifier,
            'tipo' => $request->tipo,
        ]);

        if ($request->tipo === 'like') {
            $narracion->increment('count_feedback');
        } else {
            $narracion->increment('count_dislikes');
        }

        $narracion->refresh();

        return response()->json([
            'ok' => true,
            'tipo' => $request->tipo,
            'likes' => $narracion->count_feedback,
            'dislikes' => $narracion->count_dislikes,
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Comentarios de suscriptores
    // ─────────────────────────────────────────────────────────────────────────

    public function comment(Request $request, string $slug)
    {
        // Solo suscriptores verificados
        if (! $this->esSubscritorVerificado($request) && ! $this->esAdmin()) {
            return redirect()->route('suscripcion.form', ['slug' => $slug])
                ->with('error', 'Debes ser suscriptor verificado para comentar.');
        }

        $narracion = Narracion::where('slug', $slug)
            ->visible()
            ->where('fecha_publicacion', '<=', now()->toDateString())
            ->firstOrFail();

        $request->validate([
            'contenido' => 'required|string|min:3|max:1000',
        ], [
            'contenido.required' => 'El comentario no puede estar vacío.',
            'contenido.min' => 'El comentario debe tener al menos 3 caracteres.',
            'contenido.max' => 'El comentario no puede superar los 1000 caracteres.',
        ]);

        // Obtener el subscriber
        $subscriber = Subscriber::where('token', $request->cookie('subscriber_token'))->first();

        if (! $subscriber) {
            return back()->with('error', 'No se ha podido identificar tu cuenta de suscriptor.');
        }

        // Un solo comentario por suscriptor y narración
        $yaExiste = NarracionComment::where('narracion_id', $narracion->id)
            ->where('subscriber_id', $subscriber->id)
            ->exists();

        if ($yaExiste) {
            return back()->with('error', 'Ya has dejado un comentario en esta narración. Puedes modificarlo o eliminarlo.');
        }

        $comentario = NarracionComment::create([
            'narracion_id' => $narracion->id,
            'subscriber_id' => $subscriber->id,
            'contenido' => $request->contenido,
        ]);

        $this->avisarComentario($comentario, $narracion);

        return redirect()
            ->route('narraciones.show', $slug)
            ->withFragment('comentarios')
            ->with('success', 'Comentario publicado.');
    }

    /** Un correo por comentario a quien edita (administradores y el autor de la narración). Un fallo de correo no impide comentar. */
    private function avisarComentario(NarracionComment $comentario, Narracion $narracion): void
    {
        $destinatarios = User::query()
            ->where(fn ($q) => $q->where('role', 'admin')
                ->orWhere(fn ($w) => $w->whereIn('role', ['admin', 'editor'])->where('id', $narracion->user_id)))
            ->pluck('email')
            ->filter()
            ->unique();

        foreach ($destinatarios as $email) {
            try {
                Mail::to($email)->send(new ComentarioNuevo($comentario));
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }

    public function updateComment(Request $request, string $slug, int $commentId)
    {
        $comment = NarracionComment::findOrFail($commentId);

        // Solo el propio suscriptor o el admin pueden editar
        $subscriber = Subscriber::where('token', $request->cookie('subscriber_token'))->first();
        $esPropio = $subscriber && $comment->subscriber_id === $subscriber->id;

        if (! $this->esAdmin() && ! $esPropio) {
            abort(403);
        }

        $request->validate([
            'contenido' => 'required|string|min:3|max:1000',
        ], [
            'contenido.required' => 'El comentario no puede estar vacío.',
            'contenido.min' => 'El comentario debe tener al menos 3 caracteres.',
            'contenido.max' => 'El comentario no puede superar los 1000 caracteres.',
        ]);

        $comment->update(['contenido' => $request->contenido]);

        return redirect()
            ->route('narraciones.show', $slug)
            ->withFragment('comentarios')
            ->with('success', 'Comentario actualizado.');
    }

    public function deleteComment(Request $request, string $slug, int $commentId)
    {
        $comment = NarracionComment::findOrFail($commentId);

        // Admin o el propio suscriptor pueden eliminar
        $subscriber = Subscriber::where('token', $request->cookie('subscriber_token'))->first();
        $esPropio = $subscriber && $comment->subscriber_id === $subscriber->id;

        if (! $this->esAdmin() && ! $esPropio) {
            abort(403);
        }

        $comment->delete();

        return redirect()
            ->route('narraciones.show', $slug)
            ->withFragment('comentarios')
            ->with('success', 'Comentario eliminado.');
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Administración
    // ─────────────────────────────────────────────────────────────────────────

    public function adminIndex(Request $request)
    {
        $user = auth()->user();
        $query = Narracion::query();

        // Editor: solo sus propias narraciones
        if ($user->isEditor()) {
            $query->where('user_id', $user->id);
        }

        // Búsqueda por título/contenido
        if ($q = trim($request->input('q', ''))) {
            $query->where(function ($sub) use ($q) {
                $sub->where('titulo', 'like', "%{$q}%")
                    ->orWhere('contenido', 'like', "%{$q}%");
            });
        }

        // Filtro por estado
        if ($estado = $request->input('estado')) {
            $query->where('estado', $estado);
        }

        // Filtro por permiso de lectura
        if ($permiso = $request->input('permiso')) {
            $query->where('permiso_lectura', $permiso);
        }

        // Filtro por destacada (orden = 1000 preferente / 0 automático)
        if ($request->filled('destacada')) {
            $query->where('orden', $request->input('destacada'));
        }

        // Ordenación
        match ($request->input('orden', 'fecha_desc')) {
            'fecha_asc' => $query->orderBy('fecha_publicacion', 'asc'),
            'titulo_asc' => $query->orderBy('titulo', 'asc'),
            'titulo_desc' => $query->orderBy('titulo', 'desc'),
            'lecturas' => $query->orderBy('count_read', 'desc'),
            default => $query->orderBy('fecha_publicacion', 'desc'),
        };

        // Stats sobre el scope del usuario (sin filtros de búsqueda)
        $baseStats = Narracion::query();
        if ($user->isEditor()) {
            $baseStats->where('user_id', $user->id);
        }
        $stats = [
            'total' => (clone $baseStats)->count(),
            'publicadas' => (clone $baseStats)->where('estado', 'publicado')->count(),
            'borradores' => (clone $baseStats)->where('estado', 'borrador')->count(),
            'promocion' => (clone $baseStats)->where('estado', 'promocion')->count(),
            'destacadas' => (clone $baseStats)->where('orden', 1000)->count(),
        ];

        // Sin filtros, cada serie se presenta seguida de sus capítulos (con filtros, la lista va plana)
        $filtrado = $request->filled('q') || $request->filled('estado') || $request->filled('permiso') || $request->filled('destacada');
        $conteoSeries = Narracion::whereNotNull('serie_id')->selectRaw('serie_id, count(*) as total')->groupBy('serie_id')->pluck('total', 'serie_id');

        if (! $filtrado && $conteoSeries->isNotEmpty()) {
            // Cada serie ocupa una sola fila (donde cae su primer capítulo); sus capítulos se ven al abrirla
            $vistas = [];
            $todas = SerieOrden::agrupar($query->with('serie')->get())
                ->filter(function (Narracion $n) use (&$vistas) {
                    if (! $n->serie_id) {
                        return true;
                    }
                    if (isset($vistas[$n->serie_id])) {
                        return false;
                    }

                    return $vistas[$n->serie_id] = true;
                })
                ->values();
            $pagina = max(1, (int) $request->input('page', 1));
            $narraciones = new LengthAwarePaginator(
                $todas->forPage($pagina, 20)->values(),
                $todas->count(),
                20,
                $pagina,
                ['path' => $request->url(), 'query' => $request->query()],
            );
        } else {
            $narraciones = $query->with('serie')->paginate(20)->withQueryString();
        }

        return view('admin.narraciones.index-literario', compact('narraciones', 'stats', 'conteoSeries', 'filtrado'));
    }

    public function create()
    {
        return view('admin.narraciones.create-literario', ['candidatas' => SerieOrden::candidatas(), 'series' => Serie::orderBy('titulo')->get()]);
    }

    /** Si el capítulo «anterior» elegido no es de la serie elegida, el mensaje de error. */
    private function errorDeSerie(Request $request): ?string
    {
        if (! $request->filled('after_id') || ! $request->filled('serie_id') || filled($request->serie_nueva)) {
            return null;
        }

        $serie = Serie::find($request->serie_id);
        $anterior = Narracion::find($request->after_id);

        return $serie?->ordenada && $anterior && $anterior->serie_id !== $serie->id
            ? 'El capítulo anterior tiene que ser de la misma serie.'
            : null;
    }

    /** Serie y capítulo anterior que se guardan: crea la serie nueva si se pide y ignora el orden en series sin orden. */
    private function resolverSerie(Request $request): array
    {
        $serie = filled($request->serie_nueva)
            ? Serie::create(['titulo' => trim($request->serie_nueva), 'ordenada' => $request->boolean('serie_nueva_ordenada')])
            : ($request->filled('serie_id') ? Serie::find($request->serie_id) : null);

        $afterId = $request->after_id ?: null;
        if ($serie && ! $serie->ordenada) {
            $afterId = null;
        }

        return [$serie?->id, $afterId];
    }

    public function store(Request $request)
    {
        $request->validate([
            'titulo' => 'required|string|max:255',
            'contenido' => 'required',
            'fecha_publicacion' => 'required|date',
            'estado' => 'required|in:borrador,publicado,promocion,beta',
            'orden' => 'nullable|integer|in:0,1000',
            'after_id' => ['nullable', 'integer', 'exists:narracions,id', 'unique:narracions,after_id'],
            'sinopsis' => 'nullable|string|max:1500',
            'permiso_lectura' => 'nullable|in:publico,seguidores,privado',
            'serie_id' => 'nullable|integer|exists:series,id',
            'serie_nueva' => 'nullable|string|max:255',
        ], ['after_id.unique' => 'Esa narración ya tiene un capítulo siguiente.']);

        // Corrección automática de estado: publicado + fecha futura → promocion
        // (evita saltarse el sistema de autopublicación y notificaciones)
        $estado = $request->estado;
        if ($estado === 'publicado' && now()->toDateString() < $request->fecha_publicacion) {
            $estado = 'promocion';
        }

        if ($error = $this->errorDeSerie($request)) {
            return back()->withInput()->withErrors(['after_id' => $error]);
        }
        [$serieId, $afterId] = $this->resolverSerie($request);

        Narracion::create([
            'after_id' => $afterId,
            'serie_id' => $serieId,
            'pide_valoracion' => $request->boolean('pide_valoracion'),
            'sinopsis' => filled($request->sinopsis) ? trim($request->sinopsis) : null,
            'titulo' => $request->titulo,
            'contenido' => $request->contenido,
            'slug' => $this->uniqueSlug($request->titulo),
            'fecha_publicacion' => $request->fecha_publicacion,
            'estado' => $estado,
            'user_id' => auth()->id(),
            'orden' => $request->orden ?? 0,
            'permiso_lectura' => $request->permiso_lectura ?? 'publico',
            'count_feedback' => 0,
            'count_read' => 0,
        ]);

        return redirect()->route('admin.narraciones.index')
            ->with('success', 'Narración creada correctamente.');
    }

    private function uniqueSlug(string $titulo): string
    {
        $base = Str::slug($titulo) ?: 'narracion';
        $slug = $base;

        for ($i = 2; Narracion::where('slug', $slug)->exists(); $i++) {
            $slug = $base.'-'.$i;
        }

        return $slug;
    }

    public function edit($slug)
    {
        $narracion = Narracion::where('slug', $slug)->firstOrFail();
        $this->autorizarEdicion($narracion);

        return view('admin.narraciones.edit-literario', ['narracion' => $narracion, 'candidatas' => SerieOrden::candidatas($narracion), 'series' => Serie::orderBy('titulo')->get()]);
    }

    public function update(Request $request, $slug)
    {
        $narracion = Narracion::where('slug', $slug)->firstOrFail();
        $this->autorizarEdicion($narracion);

        $request->validate([
            'titulo' => 'required|string|max:255',
            'contenido' => 'required',
            'fecha_publicacion' => 'required|date',
            'estado' => 'required|in:borrador,publicado,promocion,beta',
            'orden' => 'nullable|integer|in:0,1000',
            'after_id' => ['nullable', 'integer', 'exists:narracions,id', Rule::unique('narracions', 'after_id')->ignore($narracion->id)],
            'sinopsis' => 'nullable|string|max:1500',
            'permiso_lectura' => 'nullable|in:publico,seguidores,privado',
            'serie_id' => 'nullable|integer|exists:series,id',
            'serie_nueva' => 'nullable|string|max:255',
        ], ['after_id.unique' => 'Esa narración ya tiene un capítulo siguiente.']);

        if ($request->filled('after_id') && in_array((int) $request->after_id, SerieOrden::descendientes($narracion), true)) {
            return back()->withInput()->withErrors(['after_id' => 'No puede ir después de sí misma ni de uno de sus propios capítulos siguientes.']);
        }

        // Corrección automática de estado: publicado + fecha futura → promocion
        $estado = $request->estado;
        if ($estado === 'publicado' && now()->toDateString() < $request->fecha_publicacion) {
            $estado = 'promocion';
        }

        if ($error = $this->errorDeSerie($request)) {
            return back()->withInput()->withErrors(['after_id' => $error]);
        }
        [$serieId, $afterId] = $this->resolverSerie($request);

        $narracion->update([
            'after_id' => $afterId,
            'serie_id' => $serieId,
            'pide_valoracion' => $request->boolean('pide_valoracion'),
            'sinopsis' => filled($request->sinopsis) ? trim($request->sinopsis) : null,
            'titulo' => $request->titulo,
            'contenido' => $request->contenido,
            'fecha_publicacion' => $request->fecha_publicacion,
            'estado' => $estado,
            'orden' => $request->orden ?? $narracion->orden,
            'permiso_lectura' => $request->permiso_lectura ?? $narracion->permiso_lectura,
        ]);

        return redirect()->route('admin.narraciones.index')
            ->with('success', 'Narración actualizada correctamente.');
    }

    public function destroy(Request $request, $slug)
    {
        $narracion = Narracion::where('slug', $slug)->firstOrFail();
        $this->autorizarEdicion($narracion);

        $confirmation = $request->input('confirmar_eliminacion');
        if ($confirmation !== 'ELIMINAR_'.$narracion->slug) {
            return redirect()->route('admin.narraciones.index')
                ->with('error', 'Debes confirmar la eliminación escribiendo el código correcto.');
        }

        $narracion->delete();

        return redirect()->route('admin.narraciones.index')
            ->with('success', 'Narración eliminada correctamente.');
    }

    public function toggleDestacada($slug)
    {
        $narracion = Narracion::where('slug', $slug)->firstOrFail();
        $this->autorizarEdicion($narracion);

        $narracion->orden = $narracion->orden == 1000 ? 0 : 1000;
        $narracion->save();

        return redirect()->route('admin.narraciones.index', request()->query())
            ->with('success', $narracion->orden == 1000
                ? 'Narración marcada como preferente.'
                : 'Narración vuelve a orden automático.');
    }

    public function bulkAction(Request $request)
    {
        $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer',
            'action' => 'required|in:estado:publicado,estado:promocion,estado:borrador,estado:beta,destacada:1000,destacada:0,permiso:publico,permiso:seguidores,delete',
        ]);

        $user = auth()->user();
        $query = Narracion::whereIn('id', $request->ids);
        if ($user->isEditor()) {
            $query->where('user_id', $user->id);
        }

        [$tipo, $valor] = array_pad(explode(':', $request->action, 2), 2, null);

        if ($tipo === 'estado') {
            $n = $query->update(['estado' => $valor]);
            $mensaje = "{$n} narración(es) actualizadas a estado «{$valor}».";
        } elseif ($tipo === 'destacada') {
            $n = $query->update(['orden' => (int) $valor]);
            $mensaje = $valor == 1000
                ? "{$n} narración(es) marcadas como preferentes."
                : "{$n} narración(es) vueltas a orden automático.";
        } elseif ($tipo === 'permiso') {
            $n = $query->update(['permiso_lectura' => $valor]);
            $mensaje = $valor === 'seguidores'
                ? "{$n} narración(es) marcadas como solo suscriptores."
                : "{$n} narración(es) marcadas como público.";
        } else {
            $n = $query->count();
            $query->delete();
            $mensaje = "{$n} narración(es) eliminadas.";
        }

        return redirect()->route('admin.narraciones.index', request()->query())
            ->with('success', $mensaje);
    }

    public function autosave(Request $request)
    {
        // Solo puede autosalvar narraciones propias
        $narracion = Narracion::where('id', $request->narracion_id)
            ->where('user_id', auth()->id())
            ->firstOrFail();

        $narracion->contenido = $request->contenido;
        $narracion->save();

        return response()->json([
            'success' => true,
            'message' => 'Guardado automáticamente',
            'timestamp' => now()->format('H:i:s'),
        ]);
    }

    public function uploadImage(Request $request)
    {
        $request->validate([
            'image' => 'required|image|mimes:jpeg,png,jpg,gif|max:2048',
        ]);

        try {
            $file = $request->file('image');
            $filename = time().'_'.$file->hashName();
            $path = $file->storeAs('narraciones/images', $filename, 'public');

            return response()->json([
                'success' => true,
                'url' => asset('storage/'.$path),
                'filename' => $filename,
                'alt' => '',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al subir la imagen.',
            ], 500);
        }
    }
}
