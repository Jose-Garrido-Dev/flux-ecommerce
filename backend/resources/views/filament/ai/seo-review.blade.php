<x-filament-panels::page>
    <x-filament::section description="Productos y categorías activos y artículos publicados con algo por mejorar. Son buenas prácticas para que el texto se vea completo en los buscadores; no garantizan posiciones en los resultados.">
        @if (! $rows)
            <p class="flux-muted">Todo el contenido publicado tiene metatítulo, metadescripción y textos con un largo adecuado.</p>
        @else
            <div class="flux-scroll"><table class="flux-table">
                <thead><tr><th>Tipo</th><th>Nombre</th><th>Observaciones</th><th></th></tr></thead>
                <tbody>
                    @foreach ($rows as $r)
                        <tr>
                            <td>{{ $r['type_label'] }}</td>
                            <td>{{ $r['title'] }}</td>
                            <td><ul style="list-style:disc;padding-left:1rem">@foreach ($r['warnings'] as $w)<li>{{ $w }}</li>@endforeach</ul></td>
                            <td><a href="{{ $r['url'] }}" class="text-sm text-primary-600">Editar</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
            <p class="flux-muted" style="margin-top:.75rem">En cada formulario están los botones de IA para sugerir textos; la sugerencia se revisa antes de aplicarla.</p>
        @endif
    </x-filament::section>
</x-filament-panels::page>
