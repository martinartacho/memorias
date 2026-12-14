<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Narracion;
use App\Models\NotaBeta;
use App\Models\Subscriber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Notas de los lectores beta sobre un capítulo. Las escribe el lector (cookie de suscriptor); las gestiona el autor. */
class NotaBetaController extends Controller
{
    public function store(Request $request, string $slug): RedirectResponse
    {
        $narracion = Narracion::where('slug', $slug)->firstOrFail();
        $lector = $this->lector($request, $narracion);

        $datos = $request->validate(['contenido' => 'required|string|max:3000']);

        NotaBeta::create([
            'narracion_id' => $narracion->id,
            'subscriber_id' => $lector->id,
            'contenido' => trim($datos['contenido']),
        ]);

        return redirect(route('narraciones.show', $narracion->slug).'#notas-beta')->with('success', 'Nota enviada. Solo la ve el autor.');
    }

    public function update(Request $request, NotaBeta $nota): RedirectResponse
    {
        $lector = $this->lector($request, $nota->narracion);
        abort_unless($nota->subscriber_id === $lector->id && ! $nota->resuelta, 403);

        $datos = $request->validate(['contenido' => 'required|string|max:3000']);
        $nota->update(['contenido' => trim($datos['contenido'])]);

        return redirect(route('narraciones.show', $nota->narracion->slug).'#notas-beta')->with('success', 'Nota actualizada.');
    }

    public function destroy(Request $request, NotaBeta $nota): RedirectResponse
    {
        $lector = $this->lector($request, $nota->narracion);
        abort_unless($nota->subscriber_id === $lector->id && ! $nota->resuelta, 403);

        $slug = $nota->narracion->slug;
        $nota->delete();

        return redirect(route('narraciones.show', $slug).'#notas-beta')->with('success', 'Nota borrada.');
    }

    /** Admin o editor autor del capítulo: marca la nota como resuelta o pendiente. */
    public function resolver(NotaBeta $nota): RedirectResponse
    {
        $usuario = auth()->user();
        abort_unless($usuario->isAdmin() || (int) $nota->narracion->user_id === $usuario->id, 403);

        $nota->update(['resuelta' => ! $nota->resuelta]);

        return back()->with('success', $nota->resuelta ? 'Nota marcada como resuelta.' : 'Nota marcada como pendiente.');
    }

    /** Suscriptor verificado que es lector beta de este capítulo (o de su serie) mientras no esté publicado. */
    private function lector(Request $request, Narracion $narracion): Subscriber
    {
        $token = $request->cookie('subscriber_token');
        $lector = $token ? Subscriber::where('token', $token)->whereNotNull('verified_at')->first() : null;

        abort_unless($lector !== null, 403);
        abort_unless(in_array($narracion->estado, ['promocion', 'beta'], true) && $narracion->permiso_lectura !== 'privado', 403);
        abort_unless(
            $narracion->lectoresBeta()->whereKey($lector->id)->exists()
            || ($narracion->serie && $narracion->serie->lectoresBeta()->whereKey($lector->id)->exists()),
            403
        );

        return $lector;
    }
}
