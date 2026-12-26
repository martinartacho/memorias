<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Mail\LectorBetaInvitacion;
use App\Models\Narracion;
use App\Models\NotaBeta;
use App\Models\Serie;
use App\Models\Subscriber;
use App\Support\EnlaceBeta;
use App\Support\InvitacionBeta;
use App\Support\SerieOrden;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class SerieController extends Controller
{
    public function index(): View
    {
        $cadenas = SerieOrden::cadenas();
        $usuario = auth()->user();

        $descargas = DB::table('serie_descargas')
            ->selectRaw("serie_id, count(*) as total, count(distinct subscriber_id) as personas, sum(origen = 'qr') as qr")
            ->groupBy('serie_id')->get()->keyBy('serie_id');

        $series = Serie::orderBy('titulo')->get()
            ->map(function (Serie $serie) use ($cadenas, $descargas) {
                $serie->descargas = $descargas->get($serie->id);
                $capitulos = $cadenas->get($serie->id)['capitulos'] ?? collect();
                $serie->capitulos_total = $capitulos->count();
                $serie->por_estado = $capitulos->countBy('estado');

                return $serie;
            })
            ->filter(fn (Serie $serie) => $this->puedeVer($serie, $cadenas->get($serie->id)['capitulos'] ?? collect()))
            ->values();

        return view('admin.series.index', compact('series', 'usuario'));
    }

    public function show(Serie $serie): View
    {
        $capitulos = SerieOrden::cadenas()->get($serie->id)['capitulos'] ?? collect();
        abort_unless($this->puedeVer($serie, $capitulos), 403);

        $puedeGestionar = $this->puedeGestionar($capitulos);

        $esAdmin = auth()->user()->isAdmin();
        $lectoresBeta = $esAdmin ? $serie->lectoresBeta()->orderBy('email')->get() : collect();
        $candidatos = $esAdmin
            ? Subscriber::whereNotNull('verified_at')->orderBy('email')->get(['id', 'email', 'nombre', 'solo_beta'])
            : collect();

        $enlaces = $lectoresBeta->mapWithKeys(fn (Subscriber $s) => [$s->id => EnlaceBeta::serie($serie, $s)]);

        // Lectores de un solo capítulo: capítulo => suscriptores
        $porCapitulo = $esAdmin
            ? $capitulos->mapWithKeys(fn (Narracion $c) => [$c->id => $c->lectoresBeta()->orderBy('email')->get()])->filter(fn ($l) => $l->isNotEmpty())
            : collect();
        $enlacesCapitulo = [];
        foreach ($porCapitulo as $narracionId => $lectores) {
            foreach ($lectores as $lector) {
                $enlacesCapitulo[$narracionId][$lector->id] = EnlaceBeta::narracion($capitulos->firstWhere('id', $narracionId), $lector);
            }
        }

        $notas = NotaBeta::whereIn('narracion_id', $capitulos->pluck('id'))->with('subscriber')->oldest()->get()->groupBy('narracion_id');

        $ids = $capitulos->pluck('id');
        $lecturas = Narracion::whereIn('id', $ids)->pluck('count_read', 'id');
        $reacciones = DB::table('narracion_reactions')->whereIn('narracion_id', $ids)
            ->selectRaw('narracion_id, tipo, count(*) as n')->groupBy('narracion_id', 'tipo')->get()
            ->groupBy('narracion_id')->map(fn ($filas) => $filas->pluck('n', 'tipo'));
        $comentarios = DB::table('narracion_comments')->whereIn('narracion_id', $ids)
            ->selectRaw('narracion_id, count(*) as n')->groupBy('narracion_id')->pluck('n', 'narracion_id');
        $contadores = $capitulos->mapWithKeys(fn ($c) => [$c->id => [
            'lecturas' => (int) ($lecturas[$c->id] ?? 0),
            'likes' => (int) ($reacciones[$c->id]['like'] ?? 0),
            'dislikes' => (int) ($reacciones[$c->id]['dislike'] ?? 0),
            'comentarios' => (int) ($comentarios[$c->id] ?? 0),
        ]]);

        return view('admin.series.show', compact('serie', 'capitulos', 'puedeGestionar', 'esAdmin', 'lectoresBeta', 'candidatos', 'enlaces', 'porCapitulo', 'enlacesCapitulo', 'notas', 'contadores'));
    }

    public function update(Request $request, Serie $serie): RedirectResponse
    {
        $this->autorizarGestion($serie);

        $datos = $request->validate([
            'titulo' => 'required|string|max:255',
            'sinopsis' => 'nullable|string|max:1500',
        ]);

        $serie->update([
            'titulo' => trim($datos['titulo']),
            'sinopsis' => filled($datos['sinopsis'] ?? null) ? trim($datos['sinopsis']) : null,
            'ordenada' => $request->boolean('ordenada'),
        ]);

        return back()->with('success', 'Serie «'.$serie->titulo.'» guardada.');
    }

    /**
     * Arrastrar y soltar: solo se reordenan los capítulos aún no publicados. Los publicados
     * conservan su sitio; los que no lo están se reparten los mismos huecos y las mismas fechas,
     * de modo que el orden de publicación sigue al orden de la serie.
     */
    public function reordenar(Request $request, Serie $serie): JsonResponse
    {
        $this->autorizarGestion($serie);

        if (! $serie->ordenada) {
            return response()->json(['error' => 'Esta serie no tiene orden.'], 422);
        }

        $datos = $request->validate([
            'orden' => 'required|array|min:1',
            'orden.*' => 'integer',
        ]);

        $cadena = SerieOrden::cadenas()->get($serie->id)['capitulos'] ?? collect();
        $moviles = $cadena->filter(fn (Narracion $c) => $c->estado !== 'publicado');
        $nuevo = array_map('intval', $datos['orden']);

        $esperados = $moviles->pluck('id')->sort()->values()->all();
        $recibidos = collect($nuevo)->sort()->values()->all();
        if ($esperados !== $recibidos) {
            return response()->json(['error' => 'La lista no coincide con los capítulos de la serie. Recarga la página.'], 422);
        }

        $ids = $cadena->pluck('id')->all();
        foreach (array_keys($moviles->all()) as $k => $posicion) {
            $ids[$posicion] = $nuevo[$k];
        }

        $fechas = $moviles->map(fn (Narracion $c) => $c->fecha_publicacion->toDateString())->sort()->values()->all();
        $fechaDe = array_combine($nuevo, $fechas);

        DB::transaction(function () use ($ids, $fechaDe) {
            foreach ($ids as $i => $id) {
                $cambios = ['after_id' => $i === 0 ? null : $ids[$i - 1]];
                if (isset($fechaDe[$id])) {
                    $cambios['fecha_publicacion'] = $fechaDe[$id];
                }
                Narracion::whereKey($id)->update($cambios);
            }
        });

        return response()->json(['success' => true, 'message' => 'Orden guardado.', 'fechas' => $fechaDe]);
    }

    /** Lectores beta: suscriptores verificados que leen los capítulos en promoción o beta de esta serie. Solo admin. */
    public function addLectorBeta(Request $request, Serie $serie): RedirectResponse
    {
        abort_unless(auth()->user()->isAdmin(), 403);

        $datos = $request->validate([
            'subscriber_id' => 'required|integer|exists:subscribers,id',
            'narracion_id' => 'nullable|integer',
            'nombre' => 'nullable|string|max:80',
        ]);
        $suscriptor = Subscriber::whereNotNull('verified_at')->findOrFail($datos['subscriber_id']);

        if (filled($datos['nombre'] ?? null)) {
            $suscriptor->update(['nombre' => trim($datos['nombre'])]);
        }

        return $this->asignar($serie, $suscriptor, $datos['narracion_id'] ?? null, false);
    }

    /** Invita por correo a alguien que no es suscriptor: se crea como «solo beta» y se le envía la invitación. */
    public function invitarLectorBeta(Request $request, Serie $serie): RedirectResponse
    {
        abort_unless(auth()->user()->isAdmin(), 403);

        $datos = $request->validate([
            'email' => 'required|email|max:255',
            'nombre' => 'nullable|string|max:80',
            'narracion_id' => 'nullable|integer',
        ]);
        $email = strtolower(trim($datos['email']));

        $suscriptor = Subscriber::where('email', $email)->first()
            ?? Subscriber::create([
                'email' => $email,
                'token' => Subscriber::generateToken(),
                'verified_at' => now(),
                'solo_beta' => true,
            ]);

        if (! $suscriptor->isVerified()) {
            $suscriptor->update(['verified_at' => now()]);
        }
        if (filled($datos['nombre'] ?? null)) {
            $suscriptor->update(['nombre' => trim($datos['nombre'])]);
        }

        return $this->asignar($serie, $suscriptor, $datos['narracion_id'] ?? null, true);
    }

    private function asignar(Serie $serie, Subscriber $suscriptor, mixed $narracionId, bool $enviar): RedirectResponse
    {
        $capitulo = null;
        if (filled($narracionId)) {
            $capitulo = Narracion::where('serie_id', $serie->id)->whereIn('estado', ['promocion', 'beta'])->findOrFail($narracionId);
            $capitulo->lectoresBeta()->syncWithoutDetaching([$suscriptor->id => ['caduca_el' => InvitacionBeta::caducidad()]]);
        } else {
            $serie->lectoresBeta()->syncWithoutDetaching([$suscriptor->id => ['caduca_el' => InvitacionBeta::caducidad()]]);
        }

        $donde = $capitulo ? 'al capítulo «'.$capitulo->titulo.'»' : 'a «'.$serie->titulo.'»';

        if ($enviar) {
            InvitacionBeta::enviar($serie, $suscriptor, $capitulo);

            return back()->with('success', 'Invitación enviada a '.$suscriptor->email.'.');
        }

        return back()->with('success', 'Lector beta añadido '.$donde.'.');
    }

    /** Envía (o reenvía) la invitación: el mismo enlace personal, con la caducidad renovada. */
    public function enviarLectorBeta(Serie $serie, Subscriber $subscriber): RedirectResponse
    {
        abort_unless(auth()->user()->isAdmin(), 403);
        abort_unless($serie->lectoresBeta()->whereKey($subscriber->id)->exists(), 404);

        $caduca = InvitacionBeta::enviar($serie, $subscriber);

        return back()->with('success', 'Invitación enviada a '.$subscriber->email.'. Caduca el '.$caduca->translatedFormat('j \d\e F').'.');
    }

    /** Borra a un lector «solo beta» (y sus notas). Un suscriptor normal no se puede borrar desde aquí. */
    public function borrarLectorBeta(Subscriber $subscriber): RedirectResponse
    {
        abort_unless(auth()->user()->isAdmin(), 403);
        abort_unless($subscriber->solo_beta, 403, 'Solo se borran lectores invitados solo como beta.');

        $email = $subscriber->email;
        $subscriber->delete();

        return back()->with('success', 'Lector borrado: '.$email.'.');
    }

    public function removeLectorBeta(Serie $serie, Subscriber $subscriber): RedirectResponse
    {
        abort_unless(auth()->user()->isAdmin(), 403);

        $serie->lectoresBeta()->detach($subscriber->id);

        return back()->with('success', 'Lector beta quitado.');
    }

    /** Borrar la serie deja sus narraciones sueltas; no se borra ninguna narración. */
    public function destroy(Serie $serie): RedirectResponse
    {
        $this->autorizarGestion($serie);

        $titulo = $serie->titulo;
        $serie->delete();

        return redirect()->route('admin.series.index')
            ->with('success', 'Serie «'.$titulo.'» eliminada. Sus narraciones siguen publicadas como sueltas.');
    }

    /** Admin: todas. Editor: las series donde tiene algún capítulo. */
    private function puedeVer(Serie $serie, $capitulos): bool
    {
        $usuario = auth()->user();

        return ! $usuario->isEditor() || $capitulos->contains(fn ($c) => (int) $c->user_id === $usuario->id);
    }

    /** Admin: siempre. Editor: solo si todos los capítulos son suyos. */
    private function puedeGestionar($capitulos): bool
    {
        $usuario = auth()->user();

        return ! $usuario->isEditor() || $capitulos->every(fn ($c) => (int) $c->user_id === $usuario->id);
    }

    private function autorizarGestion(Serie $serie): void
    {
        $capitulos = Narracion::where('serie_id', $serie->id)->get(['id', 'user_id']);

        abort_unless($this->puedeGestionar($capitulos), 403, 'Solo puedes gestionar series con todos los capítulos tuyos.');
    }
}
