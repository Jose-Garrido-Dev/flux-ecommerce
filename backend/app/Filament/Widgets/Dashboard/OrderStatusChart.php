<?php

namespace App\Filament\Widgets\Dashboard;

use App\Domain\Finance\Services\SalesMetrics;

class OrderStatusChart extends DashboardChart
{
    protected ?string $heading = 'Pedidos por estado';

    public function getDescription(): ?string
    {
        return 'Pedidos creados: '.$this->period()->label();
    }

    protected function getData(): array
    {
        $counts = app(SalesMetrics::class)->ordersByStatus($this->period());

        return [
            'datasets' => [['label' => 'Pedidos', 'data' => array_values($counts), 'backgroundColor' => ['#d97706', '#0891b2', '#16a34a', '#dc2626']]],
            'labels' => array_keys($counts),
        ];
    }

    protected function getType(): string
    {
        return 'bar';
    }

    protected function chartOptions(): ?array
    {
        return ['plugins' => ['legend' => ['display' => false]], 'scales' => ['y' => ['beginAtZero' => true, 'ticks' => ['precision' => 0]]]];
    }
}
