<x-filament-widgets::widget>
    <x-filament::section heading="Embudo de compra" :description="$period">
        @if ($steps === null)
            <p class="text-sm text-gray-500">Se muestra cuando el período tiene al menos {{ $min }} carritos: con menos, los porcentajes no son representativos.</p>
        @else
            @php $first = max(1, $steps[0]['count']); @endphp
            <ol style="display:grid;gap:.75rem">
                @foreach ($steps as $step)
                    @php $pct = round($step['count'] * 100 / $first, 1); @endphp
                    <li>
                        <div class="text-sm" style="display:flex;justify-content:space-between"><span>{{ $step['label'] }}</span><span class="tabular-nums">{{ number_format($step['count'], 0, ',', '.') }} · {{ number_format($pct, 1, ',', '.') }}%</span></div>
                        <div class="flux-bar"><div style="width: {{ $pct }}%"></div></div>
                    </li>
                @endforeach
            </ol>
            <p class="flux-muted" style="margin-top:.75rem">Porcentajes sobre los carritos creados. La tienda no mide visitas, por eso el embudo parte en el carrito.</p>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
