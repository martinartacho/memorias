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
    <div style="display:flex; gap:1.5rem;">
      <a href="{{ route('admin.narraciones.index') }}" class="read-more">← Narraciones</a>
      <a href="{{ route('dashboard') }}" class="read-more">Dashboard</a>
    </div>
  </div>

  @if(session('success'))
    <div style="background:#f0fdf4; border:1px solid #86efac; padding:0.9rem 1.25rem; margin-bottom:1.5rem; font-family:var(--sans); font-size:0.8rem; color:#166534;">
      <i class="bi bi-check-circle-fill"></i> {{ session('success') }}
    </div>
  @endif

  <p style="font-family:var(--sans); font-size:0.8rem; color:var(--ink-muted); margin-bottom:1.5rem; line-height:1.6;">
    Abre una serie para ver sus capítulos, cambiar el orden arrastrando y editar el título o la sinopsis.
    Las series nuevas se crean desde el editor de una narración.
  </p>

  @forelse($series as $serie)
    <a href="{{ route('admin.series.show', $serie) }}"
       style="display:flex; align-items:center; gap:1rem; background:#fff; border:1px solid var(--parchment-dark); padding:1rem 1.5rem; margin-bottom:0.75rem; text-decoration:none; color:var(--ink);">
      <i class="bi bi-collection" style="color:var(--accent); font-size:1.2rem;"></i>
      <span style="flex:1;">
        <span style="display:block; font-family:var(--serif); font-size:1.15rem;">{{ $serie->titulo }}</span>
        <span style="display:block; font-family:var(--sans); font-size:0.65rem; letter-spacing:0.12em; text-transform:uppercase; color:var(--ink-muted); margin-top:0.2rem;">
          {{ $serie->capitulos_total }} {{ $serie->capitulos_total === 1 ? 'capítulo' : 'capítulos' }}
          · {{ $serie->por_estado->get('publicado', 0) }} publicados
          · {{ $serie->por_estado->get('promocion', 0) }} en promoción
          · {{ $serie->por_estado->get('beta', 0) }} en beta
          · {{ $serie->por_estado->get('borrador', 0) }} borradores
          · {{ $serie->ordenada ? 'con orden' : 'sin orden' }}
        </span>
        <span style="display:block; font-family:var(--sans); font-size:0.65rem; letter-spacing:0.12em; text-transform:uppercase; color:var(--ink-muted); margin-top:0.2rem;">
          <i class="bi bi-book"></i> Libro (EPUB):
          @if($serie->descargas)
            {{ $serie->descargas->total }} {{ $serie->descargas->total == 1 ? 'descarga' : 'descargas' }}
            · {{ $serie->descargas->personas }} {{ $serie->descargas->personas == 1 ? 'persona distinta' : 'personas distintas' }}
            · {{ (int) $serie->descargas->qr }} desde el QR
          @else
            sin descargas
          @endif
        </span>
      </span>
      <span class="read-more" style="font-size:0.6rem;">Abrir →</span>
    </a>
  @empty
    <p style="font-family:var(--serif); font-style:italic; color:var(--ink-muted); text-align:center; margin:3rem 0;">Todavía no hay series.</p>
  @endforelse

</div>
</div>
@endsection
