<x-filament-widgets::widget>
    <x-filament::section heading="Actividad reciente">
        @if ($items === [])
            <p class="text-sm text-gray-500">Todavía no hay actividad registrada.</p>
        @else
            <ul class="flux-list">
                @foreach ($items as $item)
                    <li class="text-sm">
                        <div>
                            <x-filament::badge color="gray" class="me-2 inline-flex">{{ $item['type'] }}</x-filament::badge>
                            @if ($item['url'])
                                <x-filament::link :href="$item['url']">{{ $item['text'] }}</x-filament::link>
                            @else
                                {{ $item['text'] }}
                            @endif
                        </div>
                        <span class="flux-muted" style="white-space: nowrap">{{ $item['at']->format('d-m-Y H:i') }}</span>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
