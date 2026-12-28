@php
    $clp = fn ($v) => '$'.number_format((float) $v, 0, ',', '.');
    $int = fn ($v) => number_format((int) $v, 0, ',', '.');
    $date = fn ($d) => $d ? \Carbon\Carbon::parse($d)->format('d-m-Y') : 'Nunca';
    $tz = config('flux.display_timezone');
@endphp
<x-filament-panels::page>
    {{ $this->form }}
    <p class="flux-muted">Del {{ $date($a['from']) }} al {{ $date($a['to']) }}, comparado con el mismo número de días anterior. Solo pedidos con pago confirmado. Calculado con los datos de la tienda, sin IA.</p>

    @if ($report)
        <x-filament::section heading="Lectura de la IA" icon="heroicon-o-sparkles"
            :description="'Pedida por '.($report->author?->name ?? '—').' el '.$report->created_at->timezone($tz)->format('d-m-Y H:i').' sobre el período del '.$report->period_start->format('d-m-Y').' al '.$report->period_end->format('d-m-Y').'.'">
            <div class="text-sm" style="white-space:pre-line">{{ $report->content }}</div>
            <p class="flux-muted" style="margin-top:.75rem">{{ $disclaimer }}</p>
        </x-filament::section>
    @endif

    <div class="flux-grid-2">
        <x-filament::section heading="Baja rotación" description="Con stock y sin ventas en el período. Ordenado por valor del stock a costo.">
            @if (! $a['low_rotation'])<p class="flux-muted">Ningún producto con stock quedó sin ventas.</p>@else
            <div class="flux-scroll"><table class="flux-table">
                <thead><tr><th>Producto</th><th class="num">Stock</th><th class="num">Valor a costo</th><th>Última venta</th></tr></thead>
                <tbody>@foreach ($a['low_rotation'] as $r)<tr><td>{{ $r['producto'] }}</td><td class="num">{{ $int($r['stock']) }}</td><td class="num">{{ $clp($r['valor_stock']) }}</td><td>{{ $date($r['ultima_venta']) }}</td></tr>@endforeach</tbody>
            </table></div>@endif
        </x-filament::section>

        <x-filament::section heading="Problemas de inventario" description="Agotados con demanda, stock para menos de {{ \App\Domain\Ai\Services\CommercialAnalysis::COVERAGE_ALERT_DAYS }} días y stock sin costo.">
            @if (! $a['inventory'])<p class="flux-muted">Sin problemas detectados.</p>@else
            <div class="flux-scroll"><table class="flux-table">
                <thead><tr><th>Producto</th><th>Problema</th></tr></thead>
                <tbody>@foreach ($a['inventory'] as $r)<tr><td>{{ $r['producto'] }}</td><td>{{ $r['problema'] }}<div class="flux-muted">{{ $r['detalle'] }}</div></td></tr>@endforeach</tbody>
            </table></div>@endif
        </x-filament::section>

        <x-filament::section heading="Demanda al alza" description="Más unidades que en el período anterior (mínimo 3 entre ambos).">
            @if (! $a['demand_up'])<p class="flux-muted">Sin cambios relevantes.</p>@else
            <table class="flux-table"><thead><tr><th>Producto</th><th class="num">Ahora</th><th class="num">Antes</th><th class="num">Cambio</th></tr></thead>
                <tbody>@foreach ($a['demand_up'] as $r)<tr><td>{{ $r['producto'] }}</td><td class="num">{{ $int($r['unidades']) }}</td><td class="num">{{ $int($r['unidades_antes']) }}</td><td class="num">{{ $r['cambio_pct'] !== null ? '+'.$r['cambio_pct'].'%' : 'Nuevo' }}</td></tr>@endforeach</tbody>
            </table>@endif
        </x-filament::section>

        <x-filament::section heading="Demanda a la baja" description="Menos unidades que en el período anterior.">
            @if (! $a['demand_down'])<p class="flux-muted">Sin cambios relevantes.</p>@else
            <table class="flux-table"><thead><tr><th>Producto</th><th class="num">Ahora</th><th class="num">Antes</th><th class="num">Cambio</th></tr></thead>
                <tbody>@foreach ($a['demand_down'] as $r)<tr><td>{{ $r['producto'] }}</td><td class="num">{{ $int($r['unidades']) }}</td><td class="num">{{ $int($r['unidades_antes']) }}</td><td class="num">{{ $r['cambio_pct'] }}%</td></tr>@endforeach</tbody>
            </table>@endif
        </x-filament::section>

        <x-filament::section heading="Se compran juntos" description="Pares de productos en el mismo pedido, últimos 180 días (2 veces o más). Sirve para packs o productos relacionados.">
            @if (! $a['complementary'])<p class="flux-muted">Aún no hay pares repetidos.</p>@else
            <table class="flux-table"><thead><tr><th>Producto</th><th>Con</th><th class="num">Pedidos</th></tr></thead>
                <tbody>@foreach ($a['complementary'] as $r)<tr><td>{{ $r['producto_a'] }}</td><td>{{ $r['producto_b'] }}</td><td class="num">{{ $int($r['pedidos_juntos']) }}</td></tr>@endforeach</tbody>
            </table>@endif
        </x-filament::section>

        <x-filament::section heading="Candidatos a promoción" description="Sin ventas en el período, con al menos 3 unidades y margen del último año de 30% o más. Es una regla simple: decide tú.">
            @if (! $a['promotion_candidates'])<p class="flux-muted">Sin candidatos (o faltan costos para calcular el margen).</p>@else
            <table class="flux-table"><thead><tr><th>Producto</th><th class="num">Stock</th><th class="num">Margen</th></tr></thead>
                <tbody>@foreach ($a['promotion_candidates'] as $r)<tr><td>{{ $r['producto'] }}</td><td class="num">{{ $int($r['stock']) }}</td><td class="num">{{ $r['margen_ultimo_anio_pct'] }}%</td></tr>@endforeach</tbody>
            </table>@endif
        </x-filament::section>
    </div>

    <x-filament::section heading="Tendencia por categoría" description="Unidades vendidas por categoría principal.">
        @if (! $a['categories'])<p class="flux-muted">Sin ventas en estos períodos.</p>@else
        <table class="flux-table"><thead><tr><th>Categoría</th><th class="num">Ahora</th><th class="num">Antes</th></tr></thead>
            <tbody>@foreach ($a['categories'] as $r)<tr><td>{{ $r['categoria'] }}</td><td class="num">{{ $int($r['unidades']) }}</td><td class="num">{{ $int($r['unidades_antes']) }}</td></tr>@endforeach</tbody>
        </table>@endif
    </x-filament::section>
</x-filament-panels::page>
