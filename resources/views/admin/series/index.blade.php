@extends('layouts.literario')
@section('title', 'Series · Admin · ' . __('site.name'))

@section('content')
<div class="container">
<div style="max-width:900px; margin:0 auto;">

  <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:2rem; flex-wrap:wrap; gap:1rem;">
    <div>
      <div class="section-label">Administración</div>
      <h1 style="font-family:var(--serif); font-size:2rem; font-weight:700; color:var(--ink);">Series</h1>
    </div>
    <a href="{{ route('admin.narraciones.index') }}" class="read-more">← Narraciones</a>
  </div>

  @if(session('success'))
    <div style="background:#f0fdf4; border:1px solid #86efac; padding:0.9rem 1.25rem; margin-bottom:1.5rem; font-family:var(--sans); font-size:0.8rem; color:#166534;">
      <i class="bi bi-check-circle-fill"></i> {{ session('success') }}
    </div>
  @endif

  <p style="font-family:var(--sans); font-size:0.8rem; color:var(--ink-muted); margin-bottom:1.5rem; line-height:1.6;">
    Las series se crean desde el editor de una narración. Aquí cambias el título, la sinopsis y si los capítulos siguen un orden.
    Con orden, cada capítulo va tras el anterior (y puede pedir valoración); sin orden, se listan por fecha de publicación.
  </p>

  @forelse($series as $serie)
    <form method="POST" action="{{ route('admin.series.update', $serie) }}"
          style="background:#fff; border:1px solid var(--parchment-dark); padding:1.25rem 1.5rem; margin-bottom:1rem;">
      @csrf @method('PUT')
      <div style="font-family:var(--sans); font-size:0.65rem; letter-spacing:0.15em; text-transform:uppercase; color:var(--ink-muted); margin-bottom:0.5rem;">
        {{ $serie->narraciones_count }} {{ $serie->narraciones_count === 1 ? 'narración' : 'narraciones' }}
      </div>
      <input type="text" name="titulo" value="{{ old('titulo', $serie->titulo) }}" required maxlength="255"
             style="width:100%; padding:0.5rem 0.75rem; border:1px solid var(--parchment-dark); font-family:var(--serif); font-size:1.1rem; margin-bottom:0.6rem;">
      <textarea name="sinopsis" rows="3" maxlength="1500" placeholder="Sinopsis (opcional)"
                style="width:100%; padding:0.5rem 0.75rem; border:1px solid var(--parchment-dark); font-family:var(--serif); margin-bottom:0.6rem;">{{ old('sinopsis', $serie->sinopsis) }}</textarea>
      <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:1rem;">
        <label style="font-family:var(--sans); font-size:0.8rem; display:flex; gap:0.5rem; align-items:center; cursor:pointer;">
          <input type="checkbox" name="ordenada" value="1" {{ $serie->ordenada ? 'checked' : '' }}>
          Los capítulos tienen orden
        </label>
        <div style="display:flex; gap:1rem; align-items:center;">
          <button type="submit" class="read-more" style="background:none; border:none; cursor:pointer;">Guardar</button>
          <button type="submit" form="borrar-{{ $serie->id }}" class="read-more" style="background:none; border:none; cursor:pointer; color:#b91c1c;"
                  onclick="return confirm('¿Eliminar la serie? Las narraciones se quedan como sueltas.')">Eliminar</button>
        </div>
      </div>
    </form>
    <form id="borrar-{{ $serie->id }}" method="POST" action="{{ route('admin.series.destroy', $serie) }}" style="display:none;">@csrf @method('DELETE')</form>
  @empty
    <p style="font-family:var(--serif); font-style:italic; color:var(--ink-muted); text-align:center; margin:3rem 0;">Todavía no hay series.</p>
  @endforelse

</div>
</div>
@endsection
