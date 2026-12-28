<?php

namespace App\Filament\Widgets\Dashboard;

use App\Domain\Finance\Services\SalesMetrics;
use App\Domain\Inventory\Services\InventoryReport;
use App\Filament\Resources\InventoryLevels\InventoryLevelResource;
use App\Filament\Resources\Orders\OrderResource;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\DB;

/** Estado de pedidos, stock y carritos (1.2). Cada tarjeta abre la lista correspondiente. */
class OperationsWidget extends StatsOverviewWidget
{
    use DashboardWidget;

    protected ?string $pollingInterval = null;

    protected ?string $heading = 'Operación';

    protected int|string|array $columnSpan = 'full';

    protected function getColumns(): int
    {
        return 4;
    }

    protected function getStats(): array
    {
        $period = $this->period();
        $c = app(SalesMetrics::class)->orderCounts($period);
        $orders = fn (array $filters) => OrderResource::getUrl('index', ['filters' => $filters]);

        $stats = [
            Stat::make('Pedidos creados', $c['placed'])->description('En el período, en cualquier estado')
                ->extraAttributes(['title' => 'Todos los pedidos creados en el período, pagados o no.']),
            Stat::make('Pendientes de pago', $c['pending_payment'])->description('Ahora: esperan pago o transferencia')
                ->color($c['pending_payment'] ? 'warning' : 'gray')->url($orders(['status' => ['value' => 'pending']])),
            Stat::make('En preparación', $c['preparing'])->description('Ahora: pagados y por despachar')
                ->color($c['preparing'] ? 'info' : 'gray')->url($orders(['status' => ['value' => 'processing'], 'fulfillment_status' => ['value' => 'unfulfilled']])),
            Stat::make('Enviados', $c['shipped'])->description('Ahora: en camino o listos para retiro')
                ->url($orders(['fulfillment_status' => ['value' => 'shipped']])),
            Stat::make('Entregados', $c['delivered'])->description('Pedidos del período ya entregados o retirados')->color('success'),
            Stat::make('Cancelados', $c['cancelled'])->description('Cancelados en el período')
                ->color($c['cancelled'] ? 'danger' : 'gray')->url($orders(['status' => ['value' => 'cancelled']])),
            Stat::make('Carritos abandonados', app(SalesMetrics::class)->abandonedCarts())
                ->description('Con correo o cuenta, sin actividad hace más de 1 hora')
                ->extraAttributes(['title' => 'Carritos con productos de personas identificadas (correo o cuenta), sin actividad entre 1 hora y 30 días.']),
        ];

        if (auth()->user()?->can('inventory.view')) {
            $report = app(InventoryReport::class);
            $out = DB::query()->fromSub($report->outOfStock(), 'x')->count();
            $low = DB::query()->fromSub($report->lowStock(), 'x')->count();
            $levels = fn (string $state) => InventoryLevelResource::getUrl('index', ['filters' => ['state' => ['value' => $state]]]);
            $stats[] = Stat::make('Productos agotados', $out)->color($out ? 'danger' : 'success')->url($levels('out'));
            $stats[] = Stat::make('Bajo stock mínimo', $low)->color($low ? 'warning' : 'success')->url($levels('low'));
        }

        return $stats;
    }
}
