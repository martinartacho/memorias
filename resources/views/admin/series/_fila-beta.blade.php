<div style="display:flex; justify-content:space-between; align-items:center; gap:0.75rem; padding:0.5rem 0; border-bottom:1px solid var(--parchment-dark); font-family:var(--sans); font-size:0.8rem; flex-wrap:wrap;">
  <span>
    {{ $email }}
    <span style="display:block; font-size:0.65rem; letter-spacing:0.08em; text-transform:uppercase; color:var(--ink-muted);">{{ $alcance }}</span>
  </span>
  <span style="display:flex; gap:1rem; align-items:center;">
    <button type="button" class="read-more js-copiar" data-enlace="{{ $enlace }}" style="background:none; border:none; cursor:pointer;"><i class="bi bi-clipboard"></i> Copiar enlace</button>
    <form method="POST" action="{{ $urlEnviar }}" onsubmit="return confirm('¿Enviar la invitación a {{ $email }}?')">
      @csrf
      <button type="submit" class="read-more" style="background:none; border:none; cursor:pointer;"><i class="bi bi-envelope"></i> Enviar</button>
    </form>
    <form method="POST" action="{{ $urlQuitar }}">
      @csrf @method('DELETE')
      <button type="submit" class="read-more" style="background:none; border:none; cursor:pointer; color:#b91c1c;">Quitar</button>
    </form>
  </span>
</div>
