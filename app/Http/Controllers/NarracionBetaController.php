<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Mail\LectorBetaInvitacion;
use App\Models\Narracion;
use App\Models\Subscriber;
use App\Support\EnlaceBeta;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;

/** Lectores beta de un solo capítulo o narración. Solo admin: aquí aparecen correos de suscriptores. */
class NarracionBetaController extends Controller
{
    public function store(Request $request, int $narracion): RedirectResponse
    {
        $narracion = $this->autorizado($narracion);

        $datos = $request->validate(['subscriber_id' => 'required|integer|exists:subscribers,id']);
        $suscriptor = Subscriber::whereNotNull('verified_at')->findOrFail($datos['subscriber_id']);

        $narracion->lectoresBeta()->syncWithoutDetaching([$suscriptor->id]);

        return back()->with('success', 'Lector beta añadido a «'.$narracion->titulo.'».');
    }

    public function send(int $narracion, Subscriber $subscriber): RedirectResponse
    {
        $narracion = $this->autorizado($narracion);
        abort_unless($narracion->lectoresBeta()->whereKey($subscriber->id)->exists(), 404);

        Mail::to($subscriber->email)->send(
            new LectorBetaInvitacion($narracion->serie, $subscriber, EnlaceBeta::narracion($narracion, $subscriber), $narracion)
        );

        return back()->with('success', 'Invitación enviada a '.$subscriber->email.'.');
    }

    public function destroy(int $narracion, Subscriber $subscriber): RedirectResponse
    {
        $narracion = $this->autorizado($narracion);
        $narracion->lectoresBeta()->detach($subscriber->id);

        return back()->with('success', 'Lector beta quitado.');
    }

    private function autorizado(int $id): Narracion
    {
        abort_unless(auth()->user()->isAdmin(), 403);

        return Narracion::findOrFail($id);
    }
}
