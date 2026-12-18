@php
  $lectoresBeta = $narracion->lectoresBeta()->orderBy('email')->get();
  $candidatosBeta = \App\Models\Subscriber::whereNotNull('verified_at')->orderBy('email')->get(['id', 'email']);
@endphp
<div style="background:#fff; border:1px solid #d6cfc4; padding:1.25rem 1.5rem; margin:1.5rem 0;">
  <div style="font-family:var(--sans); font-size:0.65rem; letter-spacing:0.15em; text-transform:uppercase; color:var(--ink-muted); margin-bottom:0.4rem;"><i class="bi bi-eye"></i> Lectores beta de este texto</div>
  <p style="font-family:var(--sans); font-size:0.75rem; color:var(--ink-muted); line-height:1.6; margin-bottom:0.9rem;">
    Pueden leerlo antes de su fecha mientras esté en promoción o en estado beta. Si está en borrador, todavía no lo ven.
  </p>
  @forelse($lectoresBeta as $lector)
    @include('admin.series._fila-beta', [
      'email' => $lector->email, 'nombre' => $lector->nombre, 'soloBeta' => $lector->solo_beta, 'caduca' => $lector->pivot->caduca_el, 'primerAcceso' => $lector->primer_acceso_at, 'ultimoAcceso' => $lector->ultimo_acceso_at, 'alcance' => 'Solo este texto',
      'enlace' => \App\Support\EnlaceBeta::narracion($narracion, $lector),
      'urlEnviar' => route('admin.narraciones.beta.send', [$narracion->id, $lector]),
      'urlQuitar' => route('admin.narraciones.beta.remove', [$narracion->id, $lector]),
    ])
  @empty
    <p style="font-family:var(--serif); font-style:italic; color:var(--ink-muted); margin-bottom:0.5rem;">Todavía no hay lectores beta.</p>
  @endforelse
  @if($candidatosBeta->isNotEmpty())
    <form method="POST" action="{{ route('admin.narraciones.beta.add', $narracion->id) }}" style="display:flex; gap:0.6rem; margin-top:0.9rem; flex-wrap:wrap;">
      @csrf
      <select name="subscriber_id" required style="flex:1; min-width:14rem; padding:0.45rem 0.6rem; border:1px solid #d6cfc4; font-size:0.8rem;">
        <option value="">Elige un suscriptor…</option>
        @foreach($candidatosBeta as $c)
          <option value="{{ $c->id }}">{{ $c->email }}</option>
        @endforeach
      </select>
      <button type="submit" class="read-more" style="background:none; border:none; cursor:pointer;">Añadir</button>
    </form>
  @endif
</div>
<script>
document.querySelectorAll('.js-copiar').forEach(function (b) {
  b.addEventListener('click', function () {
    const url = b.dataset.enlace;
    const ok = function () { b.innerHTML = '<i class="bi bi-check2"></i> Copiado'; };
    if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(url).then(ok); }
    else { const t = document.createElement('textarea'); t.value = url; document.body.appendChild(t); t.select(); document.execCommand('copy'); document.body.removeChild(t); ok(); }
  });
});
</script>
