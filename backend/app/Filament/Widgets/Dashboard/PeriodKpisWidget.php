<?php

namespace App\Filament\Widgets\Dashboard;

use App\Domain\Finance\Services\FinanceSummary;
use App\Domain\Finance\Services\SalesMetrics;
use App\Filament\Support\DashboardPreferences;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Indicadores del período elegido (1.2), comparados con el período anterior de igual duración.
 * La persona elige cuáles ver ("indicadores favoritos"). El margen solo lo ve quien tiene permiso de finanzas.
 */
class PeriodKpisWidget extends StatsOverviewWidget
{
    use DashboardWidget;

    protected ?string $pollingInterval = null;

    protected int|string|array $columnSpan = 'full';

    protected function getHeading(): ?string
    {
        return 'Indicadores: '.$this->period()->label();
    }

    protected function getColumns(): int
    {
        return 3;
    }

    protected function getStats(): array
    {
        $period = $this->period();
        $metrics = app(SalesMetrics::class);
        $now = $metrics->summary($period);
        $before = $metrics->summary($period->previous());
        $customersNow = $metrics->customers($period);
        $customersBefore = $metrics->customers($period->previous());
        $canSeeMargin = auth()->user()?->can('finance.view') ?? false;
        if ($canSeeMargin) {
            $finance = app(FinanceSummary::class);
            $marginNow = $finance->for($period)['gross_margin'];
            $marginBefore = $finance->for($period->previous())['gross_margin'];
        }

        $defs = [
            'revenue' => [self::clp($now['revenue']), $now['revenue'], $before['revenue'],
                'Total cobrado en pedidos con pago confirmado, menos sus reembolsos. Incluye IVA y envío. No cuenta pedidos pendientes, vencidos ni anulados.'],
            'gross' => [self::clp($now['gross']), $now['gross'], $before['gross'], 'Total cobrado en pedidos con pago confirmado, antes de reembolsos. Incluye IVA y envío.'],
            'net_revenue' => [self::clp($now['net_revenue']), $now['net_revenue'], $before['net_revenue'], 'Ingresos confirmados menos el IVA incluido en ellos.'],
            'orders' => [number_format($now['orders'], 0, ',', '.'), $now['orders'], $before['orders'], 'Pedidos cuyo pago se confirmó en el período.'],
            'average_ticket' => [self::clp($now['average_ticket']), $now['average_ticket'], $before['average_ticket'], 'Ventas brutas divididas por pedidos pagados.'],
            'refunds' => [self::clp($now['refunds']), $now['refunds'], $before['refunds'], 'Reembolsos completados de los pedidos vendidos en el período.'],
            'discounts' => [self::clp($now['discounts']), $now['discounts'], $before['discounts'], 'Cupones y promociones aplicados en los pedidos pagados.'],
            'new_customers' => [number_format($customersNow['new'], 0, ',', '.'), $customersNow['new'], $customersBefore['new'],
                'Compradores (con o sin cuenta, por correo) cuya primera compra pagada fue en el período.'],
            'returning_customers' => [number_format($customersNow['returning'], 0, ',', '.'), $customersNow['returning'], $customersBefore['returning'],
                'Compradores del período que ya habían comprado antes.'],
        ];
        if ($canSeeMargin) {
            $defs['margin'] = [self::clp($marginNow), $marginNow, $marginBefore,
                'Ventas netas menos costo de productos y costo de despachos. Ver el panel financiero para el detalle.'];
        }

        $stats = [];
        foreach (DashboardPreferences::kpis(auth()->user()) as $key) {
            if (! isset($defs[$key])) {
                continue;
            }
            [$value, $current, $previous, $help] = $defs[$key];
            $change = SalesMetrics::change($current, $previous);
            $inverse = $key === 'refunds';
            $stats[] = Stat::make(DashboardPreferences::KPIS[$key], $value)
                ->description(self::changeText($change, 'período anterior'))
                ->color($inverse && $change !== null ? ($change > 0 ? 'danger' : 'success') : self::changeColor($change))
                ->extraAttributes(['title' => $help]);
        }
        if ($stats === []) {
            $stats[] = Stat::make('Sin indicadores elegidos', '—')->description('Elige tus indicadores favoritos en «Personalizar».');
        }
        if ($canSeeMargin && $now['lines_without_cost'] > 0 && in_array('margin', DashboardPreferences::kpis(auth()->user()), true)) {
            $stats[] = Stat::make('Líneas vendidas sin costo', $now['lines_without_cost'])
                ->description('El margen no las considera: registra el costo de esos productos.')->color('warning');
        }

        return $stats;
    }
}
