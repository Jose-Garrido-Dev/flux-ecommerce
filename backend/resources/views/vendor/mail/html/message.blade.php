<x-mail::layout>
{{-- Header --}}
<x-slot:header>
@php($flux_store = app(\App\Domain\System\Services\SettingsRepository::class)->get('business', 'store_name', config('app.name')))
@php($flux_logo = app(\App\Domain\System\Services\BrandService::class)->url('logo'))
<x-mail::header :url="config('flux.storefront_url')">
@if ($flux_logo)
<img src="{{ $flux_logo }}" alt="{{ $flux_store }}" style="max-height: 48px; max-width: 220px; height: auto; border: 0;">
@else
{{ $flux_store }}
@endif
</x-mail::header>
</x-slot:header>

{{-- Body --}}
{!! $slot !!}

{{-- Subcopy --}}
@isset($subcopy)
<x-slot:subcopy>
<x-mail::subcopy>
{!! $subcopy !!}
</x-mail::subcopy>
</x-slot:subcopy>
@endisset

{{-- Footer --}}
<x-slot:footer>
<x-mail::footer>
© {{ date('Y') }} {{ app(\App\Domain\System\Services\SettingsRepository::class)->get('business', 'store_name', config('app.name')) }}. Todos los derechos reservados.
</x-mail::footer>
</x-slot:footer>
</x-mail::layout>
