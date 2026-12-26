@extends('layouts.literario')
@section('title', $serie->titulo . ' · Series · Admin · ' . __('site.name'))

@push('styles')
<style>
.cap-item { display:flex; align-items:center; gap:0.75rem; padding:0.8rem 1.25rem; border-bottom:1px solid var(--parchment-dark); background:#fff; user-select:none; -webkit-user-select:none; }
.cap-item:last-child { border-bottom:none; }
.cap-item.sortable-ghost { background:var(--parchment-mid); opacity:0.6; }
.cap-item.sortable-chosen { background:#f0f4ff; box-shadow:0 2px 8px rgba(0,0,0,0.1); }
.cap-item.fijo { background:#faf8f4; }
.drag-handle { color:var(--ink-muted); cursor:grab; font-size:1.1rem; flex-shrink:0; width:1.2rem; text-align:center; }
.drag-handle:active { cursor:grabbing; }
.cap-pos { font-family:var(--sans); font-size:0.7rem; color:var(--ink-muted); min-width:1.6rem; }
.cap-badge { font-family:var(--sans); font-size:0.58rem; letter-spacing:0.1em; text-transform:uppercase; padding:0.15rem 0.5rem; border-radius:2px; }
.b-publicado { background:#dcfce7; color:#14532d; }
.b-promocion { background:#ede9fe; color:#4c1d95; }
.b-borrador { background:#fef9c3; color:#713f12; }
.b-beta { background:#e0f2fe; color:#075985; }
</style>
@endpush

@section('content')
<div class="container">
<div style="max-width:900px; margin:0 auto;">

  <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:2rem; flex-wrap:wrap; gap:1rem;">
    <div>
      <div class="section-label">Serie · {{ $serie->ordenada ? 'con orden' : 'sin orden' }}</div>
      <h1 style="font-family:var(--serif); font-size:2rem; font-weight:700; color:var(--ink);">{{ $serie->titulo }}</h1>
    </div>
    <a href="{{ route('admin.series.index') }}" class="read-more">← Todas las series</a>
  </div>

  @if(session('success'))
    <div style="background:#f0fdf4; border:1px solid #86efac; padding:0.9rem 1.25rem; margin-bottom:1.5rem; font-family:var(--sans); font-size:0.8rem; color:#166534;">
      <i class="bi bi-check-circle-fill"></i> {{ session('success') }}
    </div>
  @endif
  <div id="ajax-msg" style="display:none; padding:0.9rem 1.25rem; margin-bottom:1.5rem; font-family:var(--sans); font-size:0.8rem; border:1px solid;"></div>

  {{-- Capítulos --}}
  @php $hayMoviles = $puedeGestionar && $serie->ordenada && $capitulos->where('estado', '!=', 'publicado')->count() > 1; @endphp
  <div style="font-family:var(--sans); font-size:0.7rem; letter-spacing:0.15em; text-transform:uppercase; color:var(--ink-muted); margin-bottom:0.6rem; display:flex; justify-content:space-between; align-items:center; gap:1rem; flex-wrap:wrap;">
    <span><i class="bi bi-list-ol"></i> Capítulos ({{ $capitulos->count() }}){{ $hayMoviles ? ' · arrastra los que no están publicados' : '' }} · {{ $contadores->sum('lecturas') }} lecturas en total</span>
    <button type="button" id="save-order-btn" class="read-more" style="display:none; background:none; border:none; cursor:pointer;"><i class="bi bi-floppy"></i> Guardar orden</button>
  </div>

  <div id="capitulos" style="border:1px solid var(--parchment-dark); margin-bottom:0.5rem;">
    @forelse($capitulos as $i => $cap)
      @php $movil = $hayMoviles && $cap->estado !== 'publicado'; @endphp
      <div class="cap-item {{ $movil ? '' : 'fijo' }}" data-id="{{ $cap->id }}" data-movil="{{ $movil ? 1 : 0 }}">
        <span class="drag-handle">@if($movil)<i class="bi bi-grip-vertical"></i>@endif</span>
        <span class="cap-pos">{{ str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT) }}</span>
        <span style="flex:1; font-family:var(--serif); font-size:1rem; line-height:1.4;">{{ $cap->titulo }}</span>
        @php $pend = ($notas[$cap->id] ?? collect())->where('resuelta', false)->count(); @endphp
        @if($pend)<a href="#notas-{{ $cap->id }}" title="Notas pendientes" style="font-family:var(--sans); font-size:0.65rem; color:var(--accent); white-space:nowrap;"><i class="bi bi-chat-square-text"></i> {{ $pend }}</a>@endif
        @php $k = $contadores[$cap->id]; @endphp
        <span title="Lecturas · me gusta · no me gusta · comentarios" style="font-family:var(--sans); font-size:0.65rem; color:var(--ink-muted); white-space:nowrap;">
          <i class="bi bi-eye"></i> {{ $k['lecturas'] }} · 👍 {{ $k['likes'] }} · 👎 {{ $k['dislikes'] }} · <i class="bi bi-chat"></i> {{ $k['comentarios'] }}
        </span>
        <span class="cap-badge b-{{ $cap->estado }}">{{ $cap->estado === 'promocion' ? 'Promoción' : ucfirst($cap->estado) }}</span>
        <span class="cap-fecha" style="font-family:var(--sans); font-size:0.7rem; color:var(--ink-muted); white-space:nowrap;">{{ $cap->fecha_publicacion->translatedFormat('j M Y') }}</span>
        <a href="{{ route('admin.narraciones.edit', $cap->slug) }}" title="Editar" style="color:var(--accent);"><i class="bi bi-pencil"></i></a>
        <a href="{{ route('narraciones.show', $cap->slug) }}" title="Ver" style="color:var(--ink-muted);"><i class="bi bi-eye"></i></a>
      </div>
    @empty
      <div style="padding:1.5rem; text-align:center; font-family:var(--serif); font-style:italic; color:var(--ink-muted);">Esta serie no tiene capítulos.</div>
    @endforelse
  </div>
  <p style="font-family:var(--sans); font-size:0.7rem; color:var(--ink-muted); margin-bottom:2.5rem; line-height:1.6;">
    @if($serie->ordenada)
      Los capítulos publicados no se mueven. Al reordenar los demás, las fechas de publicación se reparten en el nuevo orden.
    @else
      Serie sin orden: los capítulos se listan por fecha de publicación.
    @endif
  </p>

  {{-- Notas de lectores beta --}}
  @if($notas->isNotEmpty())
    <div style="background:#fff; border:1px solid var(--parchment-dark); padding:1.25rem 1.5rem; margin-bottom:1rem;">
      <div style="font-family:var(--sans); font-size:0.65rem; letter-spacing:0.15em; text-transform:uppercase; color:var(--ink-muted); margin-bottom:0.75rem;"><i class="bi bi-chat-square-text"></i> Notas de lectores beta</div>
      @foreach($capitulos as $cap)
        @if(isset($notas[$cap->id]))
          <div id="notas-{{ $cap->id }}" style="margin-bottom:1rem;">
            <a href="{{ route('narraciones.show', $cap->slug) }}#notas-beta" style="font-family:var(--serif); font-size:1rem; color:var(--ink);">{{ $cap->titulo }}</a>
            @foreach($notas[$cap->id] as $nota)
              <div style="border-left:2px solid var(--parchment-dark); padding:0.4rem 0 0.4rem 0.8rem; margin:0.4rem 0; {{ $nota->resuelta ? 'opacity:0.55;' : '' }}">
                <div style="font-family:var(--sans); font-size:0.65rem; color:var(--ink-muted); display:flex; justify-content:space-between; gap:1rem; flex-wrap:wrap;">
                  <span>{{ $esAdmin ? $nota->subscriber?->email : 'Lector '.$nota->subscriber_id }} · {{ $nota->created_at->translatedFormat('j M Y') }}@if($nota->resuelta) · <strong style="color:#166534;">Resuelta</strong>@endif</span>
                  <form method="POST" action="{{ route('admin.notas-beta.resolver', $nota) }}" style="display:inline;">
                    @csrf @method('PATCH')
                    <button type="submit" style="background:none; border:none; cursor:pointer; color:var(--accent); font-size:0.65rem; padding:0;">{{ $nota->resuelta ? 'Marcar como pendiente' : 'Marcar como resuelta' }}</button>
                  </form>
                </div>
                <div style="font-family:var(--serif); font-size:0.95rem; line-height:1.55; white-space:pre-line;">{{ $nota->contenido }}</div>
              </div>
            @endforeach
          </div>
        @endif
      @endforeach
    </div>
  @endif

  {{-- Lectores beta (solo admin) --}}
  @if($esAdmin)
    <div style="background:#fff; border:1px solid var(--parchment-dark); padding:1.25rem 1.5rem; margin-bottom:1rem;">
      <div style="font-family:var(--sans); font-size:0.65rem; letter-spacing:0.15em; text-transform:uppercase; color:var(--ink-muted); margin-bottom:0.4rem;"><i class="bi bi-eye"></i> Lectores beta</div>
      <p style="font-family:var(--sans); font-size:0.75rem; color:var(--ink-muted); line-height:1.6; margin-bottom:0.9rem;">
        Leen antes de su fecha los capítulos en promoción o en beta: todos los de la serie, o solo el capítulo que elijas. Los borradores no.
      </p>

      @php $hayLectores = $lectoresBeta->isNotEmpty() || $porCapitulo->isNotEmpty(); @endphp
      @foreach($lectoresBeta as $lector)
        @include('admin.series._fila-beta', [
          'email' => $lector->email, 'nombre' => $lector->nombre, 'soloBeta' => $lector->solo_beta, 'caduca' => $lector->pivot->caduca_el, 'primerAcceso' => $lector->primer_acceso_at, 'ultimoAcceso' => $lector->ultimo_acceso_at,
          'urlBorrar' => $lector->solo_beta ? route('admin.lectores-beta.borrar', $lector) : null,
          'alcance' => 'Toda la serie', 'enlace' => $enlaces[$lector->id],
          'urlEnviar' => route('admin.series.beta.send', [$serie, $lector]),
          'urlQuitar' => route('admin.series.beta.remove', [$serie, $lector]),
        ])
      @endforeach
      @foreach($porCapitulo as $narracionId => $lectores)
        @foreach($lectores as $lector)
          @include('admin.series._fila-beta', [
            'email' => $lector->email, 'nombre' => $lector->nombre, 'soloBeta' => $lector->solo_beta, 'caduca' => $lector->pivot->caduca_el, 'primerAcceso' => $lector->primer_acceso_at, 'ultimoAcceso' => $lector->ultimo_acceso_at,
            'urlBorrar' => $lector->solo_beta ? route('admin.lectores-beta.borrar', $lector) : null,
            'alcance' => 'Solo: '.$capitulos->firstWhere('id', $narracionId)->titulo,
            'enlace' => $enlacesCapitulo[$narracionId][$lector->id],
            'urlEnviar' => route('admin.narraciones.beta.send', [$narracionId, $lector]),
            'urlQuitar' => route('admin.narraciones.beta.remove', [$narracionId, $lector]),
          ])
        @endforeach
      @endforeach
      @unless($hayLectores)
        <p style="font-family:var(--serif); font-style:italic; color:var(--ink-muted); margin-bottom:0.5rem;">Todavía no hay lectores beta.</p>
      @endunless

      @if($candidatos->isNotEmpty())
        <form method="POST" action="{{ route('admin.series.beta.add', $serie) }}" style="display:flex; gap:0.6rem; margin-top:0.9rem; flex-wrap:wrap;">
          @csrf
          <select name="subscriber_id" required style="flex:1; min-width:13rem; padding:0.45rem 0.6rem; border:1px solid var(--parchment-dark); font-family:var(--sans); font-size:0.8rem;">
            <option value="">Elige un suscriptor…</option>
            @foreach($candidatos as $c)
              <option value="{{ $c->id }}">{{ $c->email }}{{ filled($c->nombre) ? ' · '.$c->nombre : '' }}{{ $c->solo_beta ? ' (solo beta)' : '' }}</option>
            @endforeach
          </select>
          <select name="narracion_id" style="flex:1; min-width:13rem; padding:0.45rem 0.6rem; border:1px solid var(--parchment-dark); font-family:var(--sans); font-size:0.8rem;">
            <option value="">Toda la serie</option>
            @foreach($capitulos->whereIn('estado', ['promocion', 'beta']) as $cap)
              <option value="{{ $cap->id }}">Solo: {{ $cap->titulo }}</option>
            @endforeach
          </select>
          <input type="text" name="nombre" maxlength="80" placeholder="Nombre (opcional)" style="min-width:10rem; padding:0.45rem 0.6rem; border:1px solid var(--parchment-dark); font-family:var(--sans); font-size:0.8rem;">
          <button type="submit" class="read-more" style="background:none; border:none; cursor:pointer;">Añadir</button>
        </form>
      @endif

      <div style="margin-top:1.25rem; padding-top:1rem; border-top:1px solid var(--parchment-dark);">
        <div style="font-family:var(--sans); font-size:0.65rem; letter-spacing:0.12em; text-transform:uppercase; color:var(--ink-muted); margin-bottom:0.3rem;">Invitar por correo (sin ser suscriptor)</div>
        <p style="font-family:var(--sans); font-size:0.7rem; color:var(--ink-muted); line-height:1.6; margin-bottom:0.6rem;">
          Se le envía la invitación al momento. Queda como «solo beta»: no recibe avisos ni novedades, solo lee lo que le asignes. Después puedes borrarlo.
        </p>
        <form method="POST" action="{{ route('admin.series.beta.invite', $serie) }}" style="display:flex; gap:0.6rem; flex-wrap:wrap;">
          @csrf
          <input type="email" name="email" required maxlength="255" placeholder="correo@ejemplo.com" style="flex:1; min-width:13rem; padding:0.45rem 0.6rem; border:1px solid var(--parchment-dark); font-family:var(--sans); font-size:0.8rem;">
          <input type="text" name="nombre" maxlength="80" placeholder="Nombre" style="min-width:9rem; padding:0.45rem 0.6rem; border:1px solid var(--parchment-dark); font-family:var(--sans); font-size:0.8rem;">
          <select name="narracion_id" style="min-width:12rem; padding:0.45rem 0.6rem; border:1px solid var(--parchment-dark); font-family:var(--sans); font-size:0.8rem;">
            <option value="">Toda la serie</option>
            @foreach($capitulos->whereIn('estado', ['promocion', 'beta']) as $cap)
              <option value="{{ $cap->id }}">Solo: {{ $cap->titulo }}</option>
            @endforeach
          </select>
          <button type="submit" class="read-more" style="background:none; border:none; cursor:pointer;"><i class="bi bi-envelope"></i> Invitar y enviar</button>
        </form>
      </div>
    </div>
  @endif

  {{-- Datos de la serie --}}
  @if($puedeGestionar)
    <form method="POST" action="{{ route('admin.series.update', $serie) }}"
          style="background:#fff; border:1px solid var(--parchment-dark); padding:1.25rem 1.5rem; margin-bottom:1rem;">
      @csrf @method('PUT')
      <div style="font-family:var(--sans); font-size:0.65rem; letter-spacing:0.15em; text-transform:uppercase; color:var(--ink-muted); margin-bottom:0.5rem;">Datos de la serie</div>
      <input type="text" name="titulo" value="{{ old('titulo', $serie->titulo) }}" required maxlength="255"
             style="width:100%; padding:0.5rem 0.75rem; border:1px solid var(--parchment-dark); font-family:var(--serif); font-size:1.1rem; margin-bottom:0.6rem;">
      <textarea name="sinopsis" rows="4" maxlength="1500" placeholder="Sinopsis (opcional)"
                style="width:100%; padding:0.5rem 0.75rem; border:1px solid var(--parchment-dark); font-family:var(--serif); margin-bottom:0.6rem;">{{ old('sinopsis', $serie->sinopsis) }}</textarea>
      <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:1rem;">
        <label style="font-family:var(--sans); font-size:0.8rem; display:flex; gap:0.5rem; align-items:center; cursor:pointer;">
          <input type="checkbox" name="ordenada" value="1" {{ $serie->ordenada ? 'checked' : '' }}>
          Los capítulos tienen orden
        </label>
        <div style="display:flex; gap:1rem; align-items:center;">
          <button type="submit" class="read-more" style="background:none; border:none; cursor:pointer;">Guardar</button>
          <button type="submit" form="borrar-serie" class="read-more" style="background:none; border:none; cursor:pointer; color:#b91c1c;"
                  onclick="return confirm('¿Eliminar la serie? Las narraciones se quedan como sueltas.')">Eliminar</button>
        </div>
      </div>
    </form>
    <form id="borrar-serie" method="POST" action="{{ route('admin.series.destroy', $serie) }}" style="display:none;">@csrf @method('DELETE')</form>
  @endif

</div>
</div>

<script>
document.querySelectorAll('.js-copiar').forEach(function (b) {
  b.addEventListener('click', function () {
    const url = b.dataset.enlace;
    const ok = function () { b.innerHTML = '<i class="bi bi-check2"></i> Copiado'; };
    if (navigator.clipboard && window.isSecureContext) {
      navigator.clipboard.writeText(url).then(ok);
    } else {
      const t = document.createElement('textarea'); t.value = url; document.body.appendChild(t); t.select();
      document.execCommand('copy'); document.body.removeChild(t); ok();
    }
  });
});
</script>

@if($hayMoviles)
<script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.3/Sortable.min.js"></script>
<script>
(function () {
  const list = document.getElementById('capitulos');
  const saveBtn = document.getElementById('save-order-btn');
  const msg = document.getElementById('ajax-msg');
  const fechasIniciales = Array.from(list.querySelectorAll('[data-movil="1"] .cap-fecha')).map(e => e.textContent);

  Sortable.create(list, {
    animation: 180,
    handle: '.drag-handle',
    draggable: '.cap-item[data-movil="1"]',
    ghostClass: 'sortable-ghost',
    chosenClass: 'sortable-chosen',
    onEnd: function () {
      list.querySelectorAll('.cap-item').forEach((el, i) => {
        el.querySelector('.cap-pos').textContent = String(i + 1).padStart(2, '0');
      });
      list.querySelectorAll('[data-movil="1"] .cap-fecha').forEach((el, k) => { el.textContent = fechasIniciales[k]; });
      saveBtn.style.display = 'inline-block';
    }
  });

  function aviso(texto, ok) {
    msg.textContent = texto;
    msg.style.display = 'block';
    msg.style.background = ok ? '#f0fdf4' : '#fef2f2';
    msg.style.color = ok ? '#166534' : '#991b1b';
    msg.style.borderColor = ok ? '#86efac' : '#fca5a5';
  }

  saveBtn.addEventListener('click', function () {
    const orden = Array.from(list.querySelectorAll('[data-movil="1"]')).map(el => el.dataset.id);
    saveBtn.disabled = true;
    fetch('{{ route('admin.series.reordenar', $serie) }}', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
      body: JSON.stringify({ orden })
    })
    .then(r => r.json().then(d => ({ ok: r.ok, d })))
    .then(({ ok, d }) => {
      if (ok && d.success) { aviso(d.message, true); saveBtn.style.display = 'none'; }
      else { aviso(d.error || 'No se pudo guardar.', false); }
    })
    .catch(() => aviso('Error de conexión.', false))
    .finally(() => { saveBtn.disabled = false; });
  });
})();
</script>
@endif
@endsection
