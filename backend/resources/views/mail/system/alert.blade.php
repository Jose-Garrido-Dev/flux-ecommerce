<x-mail::message>
# Revisa el servidor de la tienda

El monitoreo automático encontró lo siguiente:

@foreach ($problems as $problem)
**{{ $problem['label'] }}**<br>
{{ $problem['detail'] }}

@endforeach
<x-mail::button :url="$panel">
Abrir el panel
</x-mail::button>

Mientras el problema siga, este aviso se repite cada {{ config('flux.alert_repeat_hours') }} horas.

Saludos,<br>
{{ $store }}
</x-mail::message>
