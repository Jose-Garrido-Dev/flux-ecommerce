@php
    use App\Domain\Ai\Models\AiRequest;
    use App\Domain\Ai\Models\AiSetting;
    $clp = fn ($v) => '$'.number_format((float) $v, 0, ',', '.');
    $int = fn ($v) => number_format((int) $v, 0, ',', '.');
    $tz = config('flux.display_timezone');
@endphp
<x-filament-panels::page>
    <div class="flux-grid-2">
        <x-filament::section heading="Conexión">
            <table class="flux-table"><tbody>
                <tr><td>Estado</td><td>
                    @if (! $settings->enabled)
                        <x-filament::badge color="gray">Apagada</x-filament::badge>
                    @elseif ($settings->isVerified())
                        <x-filament::badge color="success">Activa y verificada</x-filament::badge>
                    @else
                        <x-filament::badge color="warning">Activa · No verificada</x-filament::badge>
                    @endif
                </td></tr>
                <tr><td>Proveedor</td><td>{{ AiSetting::PROVIDERS[$settings->provider] ?? 'Sin elegir' }}</td></tr>
                <tr><td>Modelo</td><td>{{ $settings->model ?: '—' }}</td></tr>
                <tr><td>Funciones activas</td><td>{{ collect($settings->features ?? [])->map(fn ($f) => AiSetting::FEATURES[$f] ?? $f)->implode(', ') ?: 'Ninguna' }}</td></tr>
                <tr><td>Última prueba</td><td>
                    {{ $settings->last_check_at ? $settings->last_check_at->timezone($tz)->format('d-m-Y H:i') : 'Nunca' }}
                    @if ($settings->last_check_message)<div class="flux-muted">{{ $settings->last_check_message }}</div>@endif
                </td></tr>
            </tbody></table>
        </x-filament::section>

        <x-filament::section heading="Gasto del mes" description="Estimado con los precios configurados. Mes calendario de Chile.">
            <p style="font-size:1.5rem;font-weight:600">{{ $clp($spend) }} <span class="flux-muted">de {{ $budget ? $clp($budget) : 'sin presupuesto' }}</span></p>
            <div class="flux-bar"><div style="width: {{ $percent }}%; {{ $percent >= 90 ? 'background: rgb(220 38 38)' : '' }}"></div></div>
            <p class="flux-muted" style="margin-top:.5rem">
                {{ $percent }}% usado.
                @if ($budget && $percent >= 100) La IA está detenida hasta el próximo mes o hasta que aumentes el presupuesto. @endif
            </p>
            <table class="flux-table" style="margin-top:1rem"><tbody>
                <tr><td>Sugerencias por revisar</td><td class="num"><a href="{{ $links['suggestions'] }}" class="text-primary-600">{{ $int($pendingSuggestions) }}</a></td></tr>
                <tr><td>Conversaciones del asistente este mes</td><td class="num"><a href="{{ $links['conversations'] }}" class="text-primary-600">{{ $int($conversations) }}</a></td></tr>
                <tr><td>Pidieron hablar con una persona (7 días)</td><td class="num">{{ $int($handoffs) }}</td></tr>
                <tr><td>Solicitudes con error o bloqueadas este mes</td><td class="num">{{ $int($errors) }}</td></tr>
            </tbody></table>
        </x-filament::section>
    </div>

    <x-filament::section heading="Uso por función este mes">
        @if ($byFeature->isEmpty())
            <p class="flux-muted">Todavía no hay solicitudes este mes.</p>
        @else
            <div class="flux-scroll"><table class="flux-table">
                <thead><tr><th>Función</th><th class="num">Solicitudes</th><th class="num">Tokens de entrada</th><th class="num">Tokens de salida</th><th class="num">Costo estimado</th></tr></thead>
                <tbody>
                    @foreach ($byFeature as $row)
                        <tr><td>{{ AiRequest::FEATURES[$row->feature] ?? $row->feature }}</td><td class="num">{{ $int($row->total) }}</td>
                            <td class="num">{{ $int($row->input_tokens) }}</td><td class="num">{{ $int($row->output_tokens) }}</td><td class="num">{{ $clp($row->cost) }}</td></tr>
                    @endforeach
                </tbody>
            </table></div>
        @endif
    </x-filament::section>

    <x-filament::section heading="Últimas solicitudes">
        <x-slot name="headerEnd"><a href="{{ $links['history'] }}" class="text-sm text-primary-600">Ver historial completo</a></x-slot>
        @if ($recent->isEmpty())
            <p class="flux-muted">Sin solicitudes todavía.</p>
        @else
            <div class="flux-scroll"><table class="flux-table">
                <thead><tr><th>Fecha</th><th>Función</th><th>Estado</th><th class="num">Tokens</th><th class="num">Costo</th></tr></thead>
                <tbody>
                    @foreach ($recent as $r)
                        <tr>
                            <td>{{ $r->created_at?->timezone($tz)->format('d-m-Y H:i') }}</td>
                            <td>{{ AiRequest::FEATURES[$r->feature] ?? $r->feature }}</td>
                            <td>{{ AiRequest::STATUSES[$r->status] ?? $r->status }}@if ($r->error)<div class="flux-muted">{{ \Illuminate\Support\Str::limit($r->error, 90) }}</div>@endif</td>
                            <td class="num">{{ $int($r->input_tokens + $r->output_tokens) }}</td>
                            <td class="num">{{ $clp($r->cost_estimate) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
        @endif
    </x-filament::section>
</x-filament-panels::page>
