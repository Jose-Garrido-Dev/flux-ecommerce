@php use App\Domain\Finance\Reports\ReportWriter; @endphp
<x-filament-widgets::widget>
    <x-filament::section heading="Productos más y menos vendidos" :description="$period">
        <div class="flux-grid-2">
            @foreach (['Más vendidos' => $top, 'Menos vendidos (publicados)' => $least] as $title => $rows)
                <div>
                    <h3 class="mb-2 text-sm font-semibold">{{ $title }}</h3>
                    @if ($rows === [])
                        <p class="text-sm text-gray-500">{{ $loop->first ? 'Aún no hay ventas en este período.' : 'No hay productos publicados.' }}</p>
                    @else
                        <table class="flux-table">
                            <thead><tr class="text-left text-gray-500"><th>#</th><th>Producto</th><th class="num">Unidades</th><th class="num">Ventas</th></tr></thead>
                            <tbody>
                                @foreach ($rows as $i => $row)
                                    <tr>
                                        <td class="flux-muted">{{ $i + 1 }}</td>
                                        <td>{{ $row['name'] }}</td>
                                        <td class="num">{{ ReportWriter::display($row['units'], 'int') }}</td>
                                        <td class="num">{{ ReportWriter::display($row['amount'], 'money') }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif
                </div>
            @endforeach
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
