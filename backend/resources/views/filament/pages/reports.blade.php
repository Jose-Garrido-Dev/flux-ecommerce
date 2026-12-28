@php
    use App\Domain\Finance\Models\ReportExport;
    use App\Domain\Finance\Reports\ReportCatalog;
    use App\Domain\Finance\Reports\ReportWriter;
    use App\Domain\Finance\Support\Period;
@endphp
<x-filament-panels::page>
    <form wire:submit="showPreview" class="space-y-4">
        {{ $this->form }}
        <div style="display:flex;flex-wrap:wrap;gap:.75rem">
            <x-filament::button type="submit" icon="heroicon-o-eye" color="gray">Vista previa</x-filament::button>
            @if ($canExport)
                <x-filament::button type="button" wire:click="export" icon="heroicon-o-arrow-down-tray">Exportar</x-filament::button>
            @endif
        </div>
    </form>

    @if ($preview)
        <x-filament::section :heading="$preview['label']" :description="$preview['period'] ?? 'Al día de hoy'">
            @if ($preview['rows'] === [])
                <p class="text-sm text-gray-500">No hay datos para este período.</p>
            @else
                @php $types = array_values($preview['columns']); @endphp
                <div class="flux-scroll">
                    <table class="flux-table">
                        <thead>
                            <tr>
                                @foreach ($preview['columns'] as $header => $type)
                                    <th class="{{ in_array($type, ['int', 'money', 'percent']) ? 'num' : '' }}">{{ $header }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($preview['rows'] as $row)
                                <tr>
                                    @foreach ($types as $i => $type)
                                        <td class="{{ in_array($type, ['int', 'money', 'percent']) ? 'num' : '' }}">{{ ReportWriter::display($row[$i] ?? null, $type) }}</td>
                                    @endforeach
                                </tr>
                            @endforeach
                            @if ($preview['totals'])
                                <tr class="flux-total">
                                    @foreach ($types as $i => $type)
                                        <td class="{{ in_array($type, ['int', 'money', 'percent']) ? 'num' : '' }}">{{ $i === 0 ? 'Total' : ($preview['totals'][$i] === null ? '' : ReportWriter::display($preview['totals'][$i], $type)) }}</td>
                                    @endforeach
                                </tr>
                            @endif
                        </tbody>
                    </table>
                </div>
                @if ($preview['more'])
                    <p class="flux-muted" style="margin-top:.75rem">Vista previa de las primeras {{ \App\Filament\Pages\Reports::PREVIEW_ROWS }} filas. Exporta el informe para verlo completo con sus totales.</p>
                @endif
            @endif
        </x-filament::section>
    @endif

    <x-filament::section heading="Mis informes exportados" description="Los archivos se guardan en el servidor de la tienda. Solo tú puedes descargarlos.">
        <div @if ($pending) wire:poll.5s @endif>
            @if ($exports->isEmpty())
                <p class="text-sm text-gray-500">Todavía no exportas informes.</p>
            @else
                <table class="flux-table">
                    <thead><tr><th>Informe</th><th>Período</th><th>Formato</th><th>Pedido</th><th>Estado</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($exports as $export)
                            <tr>
                                <td>{{ ReportCatalog::label($export->report) }}</td>
                                <td>{{ isset($export->params['from']) ? \Carbon\Carbon::parse($export->params['from'])->format('d-m-Y').' al '.\Carbon\Carbon::parse($export->params['to'])->format('d-m-Y') : 'Al día de la exportación' }}</td>
                                <td>{{ ReportExport::FORMATS[$export->format] ?? $export->format }}</td>
                                <td style="white-space:nowrap">{{ $export->created_at->setTimezone(Period::timezone())->format('d-m-Y H:i') }}</td>
                                <td>
                                    <x-filament::badge :color="match ($export->status) { 'completed' => 'success', 'failed' => 'danger', default => 'warning' }">{{ ReportExport::STATUSES[$export->status] ?? $export->status }}</x-filament::badge>
                                    @if ($export->status === 'completed')<span class="flux-muted">{{ number_format((int) $export->rows, 0, ',', '.') }} filas</span>@endif
                                    @if ($export->error)<p class="flux-muted">{{ $export->error }}</p>@endif
                                </td>
                                <td class="num">
                                    @if ($export->status === 'completed' && $canExport)
                                        <x-filament::link tag="button" wire:click="download('{{ $export->uuid }}')" icon="heroicon-m-arrow-down-tray">Descargar</x-filament::link>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    </x-filament::section>
</x-filament-panels::page>
