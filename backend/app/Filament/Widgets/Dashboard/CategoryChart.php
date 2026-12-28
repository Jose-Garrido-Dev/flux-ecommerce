<?php

namespace App\Filament\Widgets\Dashboard;

use App\Domain\Finance\Services\SalesMetrics;

class CategoryChart extends DashboardChart
{
    protected ?string $heading = 'Ventas por categoría';

    protected function getData(): array
    {
        $rows = app(SalesMetrics::class)->byCategory($this->period());

        return [
            'datasets' => [['label' => 'Ventas con IVA', 'data' => array_column($rows, 'amount'), 'backgroundColor' => self::PALETTE[0]]],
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
