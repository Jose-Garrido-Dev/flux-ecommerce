<?php

namespace App\Filament\Widgets\Dashboard;

use App\Domain\Finance\Services\SalesMetrics;

/** Ingresos por día o por mes, contra el período anterior de igual duración. */
class SalesChart extends DashboardChart
{
    protected ?string $heading = 'Ventas';

    protected int|string|array $columnSpan = 'full';

    protected function getData(): array
    {
        $period = $this->period();
        $metrics = app(SalesMetrics::class);
        $now = $metrics->revenueSeries($period);
        $before = array_values($metrics->revenueSeries($period->previous()));

        return [
            'datasets' => [
                ['label' => 'Ingresos del período', 'data' => array_values($now), 'borderColor' => self::PALETTE[0], 'backgroundColor' => 'rgba(79, 70, 229, 0.12)', 'fill' => true, 'tension' => 0.3],
                ['label' => 'Período anterior', 'data' => array_slice(array_pad($before, count($now), 0), 0, count($now)), 'borderColor' => '#94a3b8', 'borderDash' => [6, 4], 'fill' => false, 'tension' => 0.3],
            ],
            'labels' => self::labels($now),
        ];
    }

    protected function getType(): string
    {
        return 'line';
    }

    protected function chartOptions(): ?array
    {
        return $this->moneyAxis();
    }
}
