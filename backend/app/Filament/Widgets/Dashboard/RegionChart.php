<?php

namespace App\Filament\Widgets\Dashboard;

use App\Domain\Finance\Services\SalesMetrics;

class RegionChart extends DashboardChart
{
    protected ?string $heading = 'Regiones con más ventas';

    protected function getData(): array
    {
        $rows = app(SalesMetrics::class)->byRegion($this->period());

        return [
            'datasets' => [['label' => 'Ingresos', 'data' => array_column($rows, 'amount'), 'backgroundColor' => self::PALETTE[1]]],
            'labels' => array_column($rows, 'label'),
        ];
    }

    protected function getType(): string
    {
        return 'bar';
    }

    protected function chartOptions(): ?array
    {
        return ['indexAxis' => 'y', 'plugins' => ['legend' => ['display' => false]], 'scales' => ['x' => ['beginAtZero' => true]]];
    }
}
