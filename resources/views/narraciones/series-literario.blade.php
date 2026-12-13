@extends('layouts.literario')

@section('title', 'Series · ' . __('site.name'))

@section('content')
<main class="container">

  @forelse($seriesCards as $serieCard)
    @include('narraciones._serie-acordeon', ['serie' => $serieCard, 'etiqueta' => 'Serie', 'esBetaSerie' => in_array($serieCard['serie_id'], $betaSeries ?? [], true)])
  @empty
    <p style="margin:3rem 0; text-align:center; font-family:var(--serif); font-style:italic; color:var(--ink-muted);">
      Todavía no hay series publicadas.
    </p>
  @endforelse

</main>
@endsection
