<?php

namespace App\Filament\Widgets\Dashboard;

use App\Domain\Finance\Services\SalesMetrics;

class ShippingMethodsChart extends DashboardChart
{
    protected ?string $heading = 'Métodos de envío';

    protected function getData(): array
    {
        $rows = app(SalesMetrics::class)->byShippingMethod($this->period());

        return [
            'datasets' => [['label' => 'Pedidos', 'data' => array_column($rows, 'orders'), 'backgroundColor' => array_slice(self::PALETTE, 0, max(1, count($rows)))]],
            'labels' => array_column($rows, 'label'),
        ];
    }

    protected function getType(): string
    {
        return 'doughnut';
    }
}
