@extends('layouts.literario')

@section('title', $tituloSerie . ' · Serie · ' . __('site.name'))

@section('content')
@php
    $total = $capitulos->count();
    $leidosN = $capitulos->filter(fn ($c) => in_array($c->id, $leidas, true))->count();
    $siguiente = $capitulos->first(fn ($c) => ! in_array($c->id, $leidas, true));
@endphp
<main class="container" style="max-width:720px; margin:0 auto; padding:2.5rem 1.5rem 3rem;">

  <p class="featured-author" style="margin-bottom:0.6rem;">
    <a href="{{ route('narraciones.index') }}" style="color:inherit; text-decoration:none;">Narraciones</a> · Serie
  </p>

  <h1 style="font-family:var(--serif); font-weight:400; font-style:italic; font-size:2.1rem; line-height:1.25; color:var(--ink); margin:0 0 0.75rem;">
    {{ $tituloSerie }}
  </h1>

  <p style="font-family:var(--sans); font-size:0.7rem; letter-spacing:0.15em; text-transform:uppercase; color:var(--ink-muted); margin:0 0 1.5rem;">
    {{ $total }} {{ $total === 1 ? 'capítulo' : 'capítulos' }}
    @if($leidosN > 0) · leídos {{ $leidosN }} de {{ $total }} @endif
    @if($lecturas > 0) · {{ $lecturas }} {{ $lecturas === 1 ? 'lectura' : 'lecturas' }} @endif
  </p>

  @if($resumen !== '')
    <p style="font-family:var(--serif); font-size:1.05rem; line-height:1.8; color:var(--ink); margin:0 0 2rem;">{{ $resumen }}</p>
  @endif

  <h2 style="font-family:var(--sans); font-size:0.7rem; letter-spacing:0.25em; text-transform:uppercase; color:var(--ink-muted); margin:0 0 0.5rem;">Capítulos</h2>

  <div style="border-top:1px solid var(--parchment-dark);">
    @foreach($capitulos as $i => $cap)
      @php
        $leido = in_array($cap->id, $leidas, true);
        $cerrado = $cap->permiso_lectura === 'seguidores' && ! $esSubscriptor && ! $esAdmin;
      @endphp
      <a href="{{ route('narraciones.show', $cap->slug) }}"
         style="display:flex; align-items:baseline; gap:0.9rem; padding:0.95rem 0; border-bottom:1px solid var(--parchment-dark); text-decoration:none; color:var(--ink);">
        <span style="font-family:var(--sans); font-size:0.7rem; letter-spacing:0.12em; color:var(--ink-muted); min-width:1.8rem;">{{ str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT) }}</span>
        <span style="flex:1; font-family:var(--serif); font-size:1.05rem; line-height:1.4;">
          {{ trim((string) preg_replace('/^.*?Cap[ií]tulo\s*\d+\s*[—–-]\s*/iu', '', $cap->titulo)) ?: $cap->titulo }}
          @if($cerrado)<i class="bi bi-envelope-heart-fill" title="Para suscriptores" style="color:var(--ink-muted); font-size:0.8rem;"></i>@endif
        </span>
        @if($leido)
          <span style="font-family:var(--sans); font-size:0.65rem; letter-spacing:0.12em; text-transform:uppercase; color:#16a34a;">✓ leído</span>
        @endif
      </a>
    @endforeach
  </div>

  @if(($anticipados ?? collect())->isNotEmpty())
    <h2 id="lectura-anticipada" style="font-family:var(--sans); font-size:0.7rem; letter-spacing:0.25em; text-transform:uppercase; color:var(--gold); margin:2rem 0 0.5rem;">
      <i class="bi bi-eye"></i> Lectura anticipada · lector beta
    </h2>
    <div style="border-top:1px solid var(--parchment-dark);">
      @foreach($anticipados as $cap)
        <a href="{{ route('narraciones.show', $cap->slug) }}"
           style="display:flex; align-items:baseline; gap:0.9rem; padding:0.95rem 0; border-bottom:1px solid var(--parchment-dark); text-decoration:none; color:var(--ink);">
          <span style="flex:1; font-family:var(--serif); font-size:1.05rem; line-height:1.4;">{{ trim((string) preg_replace('/^.*?Cap[ií]tulo\s*\d+\s*[—–-]\s*/iu', '', $cap->titulo)) ?: $cap->titulo }}</span>
          <span style="font-family:var(--sans); font-size:0.65rem; letter-spacing:0.12em; text-transform:uppercase; color:var(--ink-muted);">se publica el {{ $cap->fecha_publicacion->translatedFormat('j \d\e F') }}</span>
        </a>
      @endforeach
    </div>
  @endif

  <div style="margin-top:1.75rem; display:flex; flex-wrap:wrap; gap:0.75rem; align-items:center;">
    @if($siguiente)
      <a href="{{ route('narraciones.show', $siguiente->slug) }}"
         style="display:inline-block; background:var(--ink); color:var(--parchment); font-family:var(--sans); font-size:0.65rem; letter-spacing:0.2em; text-transform:uppercase; padding:0.8rem 1.6rem; text-decoration:none;">
        {{ $leidosN > 0 ? 'Seguir leyendo' : 'Empezar a leer' }} →
      </a>
    @endif

    @if(! $esSubscriptor && ! $esAdmin)
      <a href="{{ route('suscripcion.form', ['slug' => $primero->slug]) }}"
         style="display:inline-block; border:1px solid var(--accent); color:var(--accent); font-family:var(--sans); font-size:0.65rem; letter-spacing:0.2em; text-transform:uppercase; padding:0.8rem 1.6rem; text-decoration:none;">
        Avísame del siguiente
      </a>
    @endif
  </div>

  @if($libroCompleto)
    <section style="margin-top:2rem; padding:1.5rem; border:1px solid var(--gold); display:flex; flex-wrap:wrap; gap:1.5rem; align-items:center;">
      <style>@media (max-width: 768px) { .qr-solo-pc { display:none !important; } }</style>
      <a href="{{ route('narraciones.serie.qr', $primero->slug) }}" class="qr-solo-pc" title="Ver el código QR más grande" style="flex:0 0 auto; line-height:0; background:#fff; padding:0.4rem;">{!! $qrSvg !!}</a>
      <div style="flex:1 1 220px;">
        <h2 style="font-family:var(--serif); font-weight:400; font-style:italic; font-size:1.4rem; margin:0 0 0.5rem; color:var(--ink);">La serie completa, en un libro</h2>
        <p style="font-family:var(--sans); font-size:0.85rem; line-height:1.6; color:var(--ink-muted); margin:0 0 1rem;">
          Los {{ $total }} capítulos juntos, para leer cuando quieras en el móvil o en un lector de libros. Descárgalo con el botón<span class="qr-solo-pc"> o escanea el código con el móvil</span>. Es solo para suscriptores: si aún no lo eres, te pedirá el correo.
        </p>
        <a href="{{ route('narraciones.serie.epub', $primero->slug) }}"
           style="display:inline-block; background:var(--ink); color:var(--parchment); font-family:var(--sans); font-size:0.65rem; letter-spacing:0.2em; text-transform:uppercase; padding:0.8rem 1.6rem; text-decoration:none;">
          <i class="bi bi-book"></i> Descargar el libro (EPUB)
        </a>
        <p style="margin:0.9rem 0 0; font-family:var(--sans); font-size:0.75rem;"><a href="{{ route('ayuda.libro') }}" style="color:var(--accent);"><i class="bi bi-question-circle"></i> ¿Cómo lo abro en el móvil, Kindle u ordenador?</a></p>
      </div>
    </section>
  @else
    <p style="margin-top:1.5rem;">
      <a href="{{ route('narraciones.serie.epub', $primero->slug) }}"
         style="font-family:var(--sans); font-size:0.65rem; letter-spacing:0.2em; text-transform:uppercase; color:var(--ink-muted); text-decoration:none; border-bottom:1px solid var(--parchment-dark);">
        <i class="bi bi-book"></i> Descargar la serie como libro (EPUB)
      </a>
      <a href="{{ route('ayuda.libro') }}" style="margin-left:1rem; font-family:var(--sans); font-size:0.7rem; color:var(--accent); text-decoration:none;"><i class="bi bi-question-circle"></i> ¿Cómo lo abro?</a>
    </p>
  @endif

  @if(! $esSubscriptor && ! $esAdmin)
    <p style="margin-top:0.75rem; font-family:var(--sans); font-size:0.8rem; color:var(--ink-muted); line-height:1.6;">
      Suscríbete gratis y te escribo cuando salga cada capítulo.
    </p>
  @endif
</main>
@endsection
