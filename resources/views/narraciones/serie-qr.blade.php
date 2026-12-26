@extends('layouts.literario')

@section('title', $tituloSerie . ' · Libro completo · ' . __('site.name'))

@section('content')
<main class="container" style="max-width:560px; margin:0 auto; padding:2.5rem 1.5rem 3rem; text-align:center;">

  <p class="featured-author" style="margin-bottom:0.6rem;">
    <a href="{{ $urlSerie }}" style="color:inherit; text-decoration:none;">{{ $tituloSerie }}</a> · Libro completo
  </p>

  <h1 style="font-family:var(--serif); font-weight:400; font-style:italic; font-size:2rem; line-height:1.25; color:var(--ink); margin:0 0 1rem;">
    {{ $tituloSerie }}
  </h1>

  <p style="font-family:var(--sans); font-size:0.9rem; line-height:1.6; color:var(--ink-muted); margin:0 0 1.5rem;">
    Los {{ $capitulosN }} capítulos en un solo libro. Escanea el código con el móvil para descargarlo. Es solo para suscriptores: si aún no lo eres, te pedirá el correo.
  </p>

  <div style="display:inline-block; line-height:0; background:#fff; padding:0.75rem;">{!! $qrSvg !!}</div>

  <p style="margin-top:1.5rem; font-family:var(--sans); font-size:0.8rem; color:var(--ink-muted);">
    <a href="{{ $enlace }}" style="color:var(--accent);">{{ $enlace }}</a>
  </p>
  <p style="font-family:var(--sans); font-size:0.8rem;"><a href="{{ route('ayuda.libro') }}" style="color:var(--accent);"><i class="bi bi-question-circle"></i> ¿Cómo lo abro en el móvil, Kindle u ordenador?</a></p>
</main>
@endsection
