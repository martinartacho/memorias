@php
  $capsSerie = $serie['capitulos'];
  $leidasSerie = $serie['leidas'];
  $primero = $serie['primero'];
  $siguienteSerie = $capsSerie->first(fn ($c) => ! in_array($c->id, $leidasSerie, true)) ?? $capsSerie->first();
  $algunLeido = count(array_intersect($leidasSerie, $capsSerie->pluck('id')->all())) > 0;
@endphp
<div class="featured" id="serie-{{ $primero->id }}">
  <div class="featured-meta">
    <div class="section-label">{{ $etiqueta }}</div>
    <div class="featured-number">{{ str_pad($primero->id, 2, '0', STR_PAD_LEFT) }}</div>
    @if($serie['qrSvg'] ?? null)
      @once
        <style>
          .libro-solo-movil { display:none; }
          @media (max-width: 768px) { .qr-solo-pc { display:none !important; } .libro-solo-movil { display:block; } }
        </style>
      @endonce
      <div class="libro-solo-movil" style="margin-top:1.25rem;">
        <a href="{{ route('narraciones.serie.epub', $primero->slug) }}" style="display:inline-block; background:var(--ink); color:var(--parchment); font-family:var(--sans); font-size:0.62rem; letter-spacing:0.18em; text-transform:uppercase; padding:0.7rem 1.2rem; text-decoration:none;"><i class="bi bi-book"></i> Descargar el libro (EPUB)</a>
        <span style="display:block; margin-top:0.4rem; font-family:var(--sans); font-size:0.58rem; letter-spacing:0.15em; text-transform:uppercase; color:var(--ink-muted); line-height:1.5;">Libro completo · solo para suscriptores</span>
        <a href="{{ route('ayuda.libro') }}" style="display:block; margin-top:0.4rem; font-family:var(--sans); font-size:0.58rem; letter-spacing:0.15em; text-transform:uppercase; color:var(--accent);"><i class="bi bi-question-circle"></i> ¿Cómo lo abro?</a>
      </div>
      <div class="qr-solo-pc">
        <a href="{{ route('narraciones.serie.qr', $primero->slug) }}" title="Libro completo: ver el código QR más grande" style="display:block; margin-top:1.25rem; text-decoration:none; color:var(--ink-muted);">
          <span style="display:inline-block; line-height:0; background:#fff; padding:0.3rem;">{!! $serie['qrSvg'] !!}</span>
          <span style="display:block; margin-top:0.4rem; font-family:var(--sans); font-size:0.58rem; letter-spacing:0.15em; text-transform:uppercase; line-height:1.5;">Libro completo<br>solo para suscriptores</span>
        </a>
        <a href="{{ route('ayuda.libro') }}" style="display:block; margin-top:0.4rem; font-family:var(--sans); font-size:0.58rem; letter-spacing:0.15em; text-transform:uppercase; color:var(--accent);"><i class="bi bi-question-circle"></i> ¿Cómo lo abro?</a>
      </div>
    @endif
    <div class="featured-category">Serie · {{ $capsSerie->count() }} capítulos</div>
  </div>
  <div class="featured-divider"></div>
  <div class="featured-text">
    <div class="featured-author">Serie · desde el {{ $primero->fecha_publicacion->translatedFormat('j \d\e F \d\e Y') }}</div>
    <h2>{{ $serie['tituloSerie'] }}</h2>
    <p class="dropcap" style="white-space:pre-line;">{{ $serie['resumen'] }}</p>

    <details style="margin:1.25rem 0 1.5rem; border-top:1px solid var(--parchment-dark);">
      <summary style="cursor:pointer; padding:0.7rem 0; font-family:var(--sans); font-size:0.68rem; letter-spacing:0.18em; text-transform:uppercase; color:var(--accent);">
        <i class="bi bi-list-ul"></i> Capítulos ({{ $capsSerie->count() }}{{ $serie['proximos']->isNotEmpty() ? ' + '.$serie['proximos']->count().' próximos' : '' }})
      </summary>
      @foreach($capsSerie as $i => $cap)
        <a href="{{ route('narraciones.show', $cap->slug) }}"
           style="display:flex; align-items:baseline; gap:0.8rem; padding:0.6rem 0; border-bottom:1px solid var(--parchment-dark); text-decoration:none; color:var(--ink);">
          <span style="font-family:var(--sans); font-size:0.65rem; letter-spacing:0.12em; color:var(--ink-muted); min-width:1.6rem;">{{ str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT) }}</span>
          <span style="flex:1; font-family:var(--serif); font-size:1rem; line-height:1.4;">{{ trim((string) preg_replace('/^.*?Cap[ií]tulo\s*\d+\s*[—–-]\s*/iu', '', $cap->titulo)) ?: $cap->titulo }}</span>
          @if(in_array($cap->id, $leidasSerie, true))
            <span style="font-family:var(--sans); font-size:0.62rem; letter-spacing:0.12em; text-transform:uppercase; color:#16a34a;">✓ leído</span>
          @endif
        </a>
      @endforeach
      @foreach($serie['proximos'] as $prox)
        <div style="display:flex; align-items:baseline; gap:0.8rem; padding:0.6rem 0; border-bottom:1px solid var(--parchment-dark); color:var(--ink-muted); opacity:0.75;">
          <span style="font-family:var(--sans); font-size:0.65rem; letter-spacing:0.12em; min-width:1.6rem;">··</span>
          <span style="flex:1; font-family:var(--serif); font-size:1rem; line-height:1.4;">{{ trim((string) preg_replace('/^.*?Cap[ií]tulo\s*\d+\s*[—–-]\s*/iu', '', $prox->titulo)) ?: $prox->titulo }}</span>
          <span style="font-family:var(--sans); font-size:0.62rem; letter-spacing:0.12em; text-transform:uppercase;">Próximamente · {{ $prox->fecha_publicacion->translatedFormat('j \d\e F') }}</span>
        </div>
      @endforeach
    </details>

    <a href="{{ route('narraciones.show', $siguienteSerie->slug) }}" class="read-more">{{ $algunLeido ? 'Seguir leyendo' : 'Empezar a leer' }} →</a>
    <a href="{{ route('narraciones.serie', $primero->slug) }}" class="read-more" style="margin-left:1.5rem;">Ver toda la serie →</a>
    <a href="{{ route('narraciones.serie.epub', $primero->slug) }}" class="read-more" style="margin-left:1.5rem;"><i class="bi bi-book"></i> Libro (EPUB)</a>
    <a href="{{ route('ayuda.libro') }}" class="read-more" style="margin-left:0.75rem; font-size:0.85em;" title="Cómo abrir el libro en tu móvil, lector o ordenador"><i class="bi bi-question-circle"></i></a>
    @if($esBetaSerie ?? false)
      <a href="{{ route('narraciones.serie', $primero->slug) }}#lectura-anticipada" class="read-more" style="margin-left:1.5rem; color:var(--gold);"><i class="bi bi-eye"></i> Lectura anticipada</a>
    @endif
  </div>
</div>
