@php
  $esBetaLector = ($esBeta ?? false) && in_array($narracion->estado, ['promocion', 'beta'], true);
  $notasBeta = $notasBeta ?? collect();
  $paraAutor = $notasParaAutor ?? false;
  $verCorreo = auth()->check() && auth()->user()->isAdmin();
@endphp

@if($esBetaLector || ($paraAutor && $notasBeta->isNotEmpty()))
<div id="notas-beta" style="max-width:720px; margin:3rem auto 0; padding:0 1.5rem;">
  <div style="border:1px dashed var(--gold); background:#fffaf0; padding:1.25rem 1.5rem;">
    <div style="font-family:var(--sans); font-size:0.65rem; letter-spacing:0.15em; text-transform:uppercase; color:var(--ink-muted); margin-bottom:0.75rem;">
      <i class="bi bi-chat-square-text"></i>
      {{ $paraAutor ? 'Notas de lectores beta' : 'Tus notas para el autor' }}
      @if($paraAutor) · {{ $notasBeta->where('resuelta', false)->count() }} pendientes @endif
    </div>

    @if($esBetaLector)
      <p style="font-family:var(--sans); font-size:0.75rem; color:var(--ink-muted); line-height:1.6; margin-bottom:1rem;">
        Solo las ve el autor: nadie más, ni otros lectores. Si te refieres a una frase, pégala entre comillas.
      </p>
    @endif

    @foreach($notasBeta as $nota)
      <div style="background:#fff; border:1px solid var(--parchment-dark); padding:0.75rem 1rem; margin-bottom:0.6rem; {{ $nota->resuelta ? 'opacity:0.6;' : '' }}">
        <div style="font-family:var(--sans); font-size:0.65rem; color:var(--ink-muted); margin-bottom:0.3rem; display:flex; justify-content:space-between; gap:1rem; flex-wrap:wrap;">
          <span>
            @if($paraAutor) {{ $verCorreo ? $nota->subscriber?->email : 'Lector '.$nota->subscriber_id }} · @endif
            {{ $nota->created_at->translatedFormat('j M Y, H:i') }}
            @if($nota->resuelta) · <strong style="color:#166534;">Resuelta</strong> @endif
          </span>
          @if($paraAutor)
            <form method="POST" action="{{ route('admin.notas-beta.resolver', $nota) }}" style="display:inline;">
              @csrf @method('PATCH')
              <button type="submit" style="background:none; border:none; cursor:pointer; color:var(--accent); font-size:0.65rem; padding:0;">
                {{ $nota->resuelta ? 'Marcar como pendiente' : 'Marcar como resuelta' }}
              </button>
            </form>
          @endif
        </div>
        <div style="font-family:var(--serif); font-size:0.95rem; line-height:1.6; white-space:pre-line;">{{ $nota->contenido }}</div>

        @if($esBetaLector && ! $paraAutor && ! $nota->resuelta)
          <details style="margin-top:0.5rem;">
            <summary style="font-family:var(--sans); font-size:0.65rem; color:var(--accent); cursor:pointer;">Editar o borrar</summary>
            <form method="POST" action="{{ route('nota-beta.update', $nota) }}" style="margin-top:0.5rem;">
              @csrf @method('PUT')
              <textarea name="contenido" rows="3" maxlength="3000" required style="width:100%; padding:0.5rem; border:1px solid var(--parchment-dark); font-family:var(--serif); font-size:0.95rem;">{{ $nota->contenido }}</textarea>
              <button type="submit" class="read-more" style="background:none; border:none; cursor:pointer; margin-top:0.3rem;">Guardar cambios</button>
            </form>
            <form method="POST" action="{{ route('nota-beta.destroy', $nota) }}" onsubmit="return confirm('¿Borrar esta nota?')" style="margin-top:0.3rem;">
              @csrf @method('DELETE')
              <button type="submit" style="background:none; border:none; cursor:pointer; color:#991b1b; font-family:var(--sans); font-size:0.65rem; padding:0;">Borrar nota</button>
            </form>
          </details>
        @endif
      </div>
    @endforeach

    @if($esBetaLector && ! $paraAutor)
      <form method="POST" action="{{ route('narraciones.nota.store', $narracion->slug) }}" style="margin-top:0.75rem;">
        @csrf
        <textarea name="contenido" rows="4" maxlength="3000" required placeholder="¿Qué te ha parecido este capítulo? ¿Algo que no se entiende, sobra o falla?"
                  style="width:100%; padding:0.6rem; border:1px solid var(--parchment-dark); font-family:var(--serif); font-size:0.95rem;">{{ old('contenido') }}</textarea>
        @error('contenido') <p style="color:#991b1b; font-size:0.75rem;">{{ $message }}</p> @enderror
        <button type="submit" class="read-more" style="background:none; border:none; cursor:pointer; margin-top:0.4rem;"><i class="bi bi-send"></i> Enviar nota</button>
      </form>
    @endif
  </div>
</div>
@endif
