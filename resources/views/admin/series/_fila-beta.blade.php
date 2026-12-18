<div style="display:flex; justify-content:space-between; align-items:center; gap:0.75rem; padding:0.5rem 0; border-bottom:1px solid var(--parchment-dark); font-family:var(--sans); font-size:0.8rem; flex-wrap:wrap;">
  <span>
    {{ $email }}@if(filled($nombre ?? null)) <span style="color:var(--ink-muted);">· {{ $nombre }}</span>@endif
    @if($soloBeta ?? false)<span style="font-size:0.6rem; letter-spacing:0.08em; text-transform:uppercase; background:#e0f2fe; color:#075985; padding:0.05rem 0.35rem; margin-left:0.3rem;">solo beta</span>@endif
    <span style="display:block; font-size:0.65rem; letter-spacing:0.08em; text-transform:uppercase; color:var(--ink-muted);">
      {{ $alcance }}
      @if(! empty($caduca))
        @php $fechaCaduca = \Illuminate\Support\Carbon::parse($caduca); @endphp
        · @if($fechaCaduca->isPast())<strong style="color:#b91c1c;">Caducada el {{ $fechaCaduca->translatedFormat('j M Y') }}</strong>@else Caduca el {{ $fechaCaduca->translatedFormat('j M Y') }}@endif
      @else
        · Sin caducidad
      @endif
      <span style="display:block; margin-top:0.15rem; text-transform:none; letter-spacing:0; font-size:0.7rem;">
        @if(! empty($primerAcceso))
          Entró el {{ \Illuminate\Support\Carbon::parse($primerAcceso)->translatedFormat('j M Y, H:i') }}@if(! empty($ultimoAcceso) && \Illuminate\Support\Carbon::parse($ultimoAcceso)->format('Y-m-d H') !== \Illuminate\Support\Carbon::parse($primerAcceso)->format('Y-m-d H')) · último acceso {{ \Illuminate\Support\Carbon::parse($ultimoAcceso)->translatedFormat('j M Y, H:i') }}@endif
        @else
          Aún no ha entrado
        @endif
      </span>
    </span>
  </span>
  <span style="display:flex; gap:1rem; align-items:center;">
    <button type="button" class="read-more js-copiar" data-enlace="{{ $enlace }}" style="background:none; border:none; cursor:pointer;"><i class="bi bi-clipboard"></i> Copiar enlace</button>
    <form method="POST" action="{{ $urlEnviar }}" onsubmit="return confirm('¿Enviar la invitación a {{ $email }}?')">
      @csrf
      <button type="submit" class="read-more" style="background:none; border:none; cursor:pointer;"><i class="bi bi-envelope"></i> {{ ! empty($caduca) ? 'Reenviar y renovar' : 'Enviar' }}</button>
    </form>
    <form method="POST" action="{{ $urlQuitar }}">
      @csrf @method('DELETE')
      <button type="submit" class="read-more" style="background:none; border:none; cursor:pointer; color:#b91c1c;">Quitar</button>
    </form>
    @if(! empty($urlBorrar))
      <form method="POST" action="{{ $urlBorrar }}" onsubmit="return confirm('¿Borrar a {{ $email }} del todo? Se borran también sus notas.')">
        @csrf @method('DELETE')
        <button type="submit" class="read-more" style="background:none; border:none; cursor:pointer; color:#b91c1c;"><i class="bi bi-trash"></i> Borrar lector</button>
      </form>
    @endif
  </span>
</div>
