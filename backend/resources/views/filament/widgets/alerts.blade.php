<x-filament-widgets::widget>
    <x-filament::section heading="Alertas" icon="heroicon-o-bell-alert">
        @if ($alerts === [])
            <p class="text-sm text-gray-500">Todo en orden: no hay pedidos atrasados, pagos por conciliar ni fallas registradas.</p>
        @else
            <ul class="flux-list">
                @foreach ($alerts as $alert)
                    <li>
                        <div>
                            <p class="text-sm font-medium">
                                <x-filament::badge :color="$alert['color']" class="me-2 inline-flex">{{ number_format($alert['count'], 0, ',', '.') }}</x-filament::badge>
                                {{ $alert['label'] }}
                            </p>
                            <p class="flux-muted">{{ $alert['detail'] }}</p>
                        </div>
                        @if ($alert['url'])
                            <x-filament::link :href="$alert['url']" size="sm" icon="heroicon-m-arrow-right" icon-position="after">Revisar</x-filament::link>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
