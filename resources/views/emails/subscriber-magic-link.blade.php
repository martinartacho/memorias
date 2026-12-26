<x-mail::message>
# {{ __('site.name') }}

@if($libro && $narracionTitulo)
Has pedido descargar el libro de la serie de **«{{ $narracionTitulo }}»**.
@elseif($narracionTitulo)
Has solicitado acceso a la narración **«{{ $narracionTitulo }}»**.
@else
Gracias por suscribirte a **{{ __('site.name') }}**.
@endif

@if($libro)
Haz clic en el siguiente enlace y empezará la descarga del libro. El enlace no caduca.
@else
Haz clic en el siguiente enlace para acceder al contenido. El enlace no caduca.
@endif

<x-mail::button :url="$accessUrl" color="red">
{{ $libro ? 'Descargar el libro →' : 'Acceder ahora →' }}
</x-mail::button>

---

**¿No has solicitado este acceso?**
Puedes ignorar este mensaje. Nadie más puede usar este enlace sin él.

**¿Quieres darte de baja?**
[Cancelar suscripción]({{ $unsubscribeUrl }})

*{{ __('site.name') }} · {{ __('site.subtitle') }}*
</x-mail::message>
