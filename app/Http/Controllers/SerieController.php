<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Serie;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SerieController extends Controller
{
    public function index(): View
    {
        return view('admin.series.index', ['series' => Serie::withCount('narraciones')->orderBy('titulo')->get()]);
    }

    public function update(Request $request, Serie $serie): RedirectResponse
    {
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

    /** Borrar la serie deja sus narraciones sueltas; no se borra ninguna narración. */
    public function destroy(Serie $serie): RedirectResponse
    {
        $titulo = $serie->titulo;
        $serie->delete();

        return back()->with('success', 'Serie «'.$titulo.'» eliminada. Sus narraciones siguen publicadas como sueltas.');
    }
}
