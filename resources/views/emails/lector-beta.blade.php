<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Lector beta</title>
</head>
<body style="margin:0; padding:0; background:#f5f0e8; font-family:Georgia, serif; color:#1a1a1a;">
  <div style="max-width:560px; margin:2rem auto; background:#ffffff; border:1px solid #d6cfc4;">
    <div style="background:#1a1a1a; padding:1.5rem 2rem;">
      <p style="font-family:'Courier New', monospace; font-size:0.65rem; letter-spacing:0.3em; text-transform:uppercase; color:#a09080; margin:0;">
        {{ __('site.name') }}
      </p>
    </div>
    <div style="padding:2rem;">
      <h1 style="font-size:1.4rem; font-weight:400; font-style:italic; margin:0 0 1.25rem; line-height:1.3;">
        Eres lector beta de «{{ $titulo }}»
      </h1>
      <p style="font-size:0.95rem; line-height:1.85; color:#3c3830; margin:0 0 1.25rem;">
        @if($esCapitulo)
          Vas a poder leer este texto antes de que se publique, y tu opinión me ayudará a mejorarlo.
        @else
          Vas a poder leer los capítulos de esta serie antes de que se publiquen, y tu opinión me ayudará a mejorarlos.
        @endif
        Te pido que no compartas el texto hasta su fecha de publicación.
      </p>
      <p style="font-size:0.95rem; line-height:1.85; color:#3c3830; margin:0 0 1.75rem;">
        Pulsa el botón para entrar. Este enlace es personal: no lo reenvíes.
        Si no abre la página, copia y pega la dirección en tu navegador.
      </p>
      <a href="{{ $enlace }}"
         style="display:inline-block; background:#1a1a1a; color:#f5f0e8; font-family:'Courier New', monospace; font-size:0.62rem; letter-spacing:0.2em; text-transform:uppercase; padding:0.75rem 1.75rem; text-decoration:none;">
        {{ $esCapitulo ? 'Leer ahora →' : 'Entrar a la serie →' }}
      </a>
      <p style="font-family:'Courier New', monospace; font-size:0.7rem; color:#7a6f63; margin:1.5rem 0 0; word-break:break-all;">{{ $enlace }}</p>
      @unless($esCapitulo)
        <p style="font-size:0.85rem; line-height:1.7; color:#3c3830; margin:1.5rem 0 0;">
          Después, en <strong>Series</strong> → «{{ $titulo }}» verás una sección «Lectura anticipada» con los capítulos que aún no están publicados.
        </p>
      @endunless
    </div>
  </div>
</body>
</html>
