@php
    use App\Domain\Finance\Models\OperatingCost;
    use App\Domain\Finance\Reports\ReportWriter;
    $m = fn ($v) => ReportWriter::display($v, 'money');
@endphp
<x-filament-panels::page>
    {{ $this->form }}

    @if (! $f)
        <x-filament::section><p class="text-sm text-gray-500">Elige la fecha de inicio y la de término (hasta dos años).</p></x-filament::section>
    @else
        <x-filament::section heading="Resultado del período" :description="$period->label()">
            <table class="flux-table">
                <tbody>
                    @php
                        $lines = [
                            ['Ventas brutas', $f['gross'], 'Total cobrado en pedidos con pago confirmado (con IVA y envío).', false],
                            ['− Reembolsos', -$f['refunds'], 'Reembolsos completados de esos pedidos.', false],
                            ['Ingresos', $f['revenue'], 'Lo que efectivamente quedó cobrado.', true],
                            ['− IVA', -$f['net_tax'], 'IVA incluido en los ingresos (no es de la tienda).', false],
                            ['Ventas netas', $f['net_revenue'], 'Ingresos sin IVA.', true],
                            ['− Costo de productos', -$f['cogs'], 'Costo guardado en cada línea vendida. Los pedidos reembolsados por completo no suman costo.', false],
                            ['− Costo de despachos', -$f['shipping_cost'], 'Lo que cobró el courier, registrado en cada despacho.', false],
                            ['Margen bruto', $f['gross_margin'], $f['gross_margin_percent'] !== null ? number_format($f['gross_margin_percent'], 1, ',', '.').'% de las ventas netas.' : '', true],
                            ['− Comisiones de pago (estimadas)', -$f['commissions'], 'Según el porcentaje y el monto fijo configurados por medio de pago.', false],
                            ['− Embalaje (estimado)', -$f['packaging'], 'Costo de embalaje por pedido × pedidos no reembolsados.', false],
                            ['− Otros costos operativos', -$f['operating_total'], 'Registrados en Costos operativos con fecha dentro del período.', false],
                            ['Utilidad comercial estimada', $f['profit'], $f['profit_percent'] !== null ? number_format($f['profit_percent'], 1, ',', '.').'% de las ventas netas.' : '', true],
                        ];
                    @endphp
                    @foreach ($lines as [$label, $value, $help, $strong])
                        <tr @if ($strong) class="flux-total" @endif>
                            <td>{{ $label }}</td>
                            <td class="num">{{ $m($value) }}</td>
                            <td class="flux-muted" style="font-weight:400">{{ $help }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <p class="flux-muted" style="margin-top:.75rem">Estimación de gestión en pesos chilenos. No es un estado de resultados contable ni reemplaza la contabilidad de la empresa.</p>
        </x-filament::section>

        @if ($f['lines_without_cost'] || $f['shipments_without_cost'] || ! $f['commissions_configured'])
            <x-filament::section heading="Para que la cifra sea más exacta" icon="heroicon-o-exclamation-triangle" icon-color="warning">
                <ul class="text-sm" style="list-style:disc;padding-left:1.25rem;display:grid;gap:.25rem">
                    @if ($f['lines_without_cost'])<li>{{ $f['lines_without_cost'] }} líneas vendidas no tienen costo registrado: registra el costo en la pestaña Precios del producto (se aplica a las ventas siguientes).</li>@endif
                    @if ($f['shipments_without_cost'])<li>{{ $f['shipments_without_cost'] }} despachos no tienen el costo del courier: agrégalo en el despacho del pedido.</li>@endif
                    @if (! $f['commissions_configured'])<li>Las comisiones de pago y el embalaje aún no están configurados: se calculan en cero.</li>@endif
                </ul>
            </x-filament::section>
        @endif

        <div class="flux-grid-2">
            <x-filament::section heading="Otros datos del período">
                <table class="flux-table"><tbody>
                    <tr><td>Pedidos pagados</td><td class="num">{{ ReportWriter::display($f['orders'], 'int') }}</td></tr>
                    <tr><td>Ticket promedio</td><td class="num">{{ $m($f['average_ticket']) }}</td></tr>
                    <tr><td>Descuentos otorgados</td><td class="num">{{ $m($f['discounts']) }}</td></tr>
                    <tr><td>Envíos cobrados a clientes</td><td class="num">{{ $m($f['shipping']) }}</td></tr>
                    <tr><td>IVA de ventas (antes de reembolsos)</td><td class="num">{{ $m($f['tax']) }}</td></tr>
                </tbody></table>
            </x-filament::section>
            <x-filament::section heading="Comisiones y costos operativos">
                <table class="flux-table"><tbody>
                    @forelse ($f['commissions_by_method'] as $row)
                        <tr><td>Comisión {{ $row['label'] }} ({{ $row['orders'] }} pedidos)</td><td class="num">{{ $m($row['commission']) }}</td></tr>
                    @empty
                        <tr><td class="flux-muted" colspan="2">Sin pagos en el período.</td></tr>
                    @endforelse
                    @foreach ($f['operating'] as $category => $amount)
                        <tr><td>{{ OperatingCost::CATEGORIES[$category] ?? $category }}</td><td class="num">{{ $m($amount) }}</td></tr>
                    @endforeach
                </tbody></table>
            </x-filament::section>
        </div>
    @endif
</x-filament-panels::page>
