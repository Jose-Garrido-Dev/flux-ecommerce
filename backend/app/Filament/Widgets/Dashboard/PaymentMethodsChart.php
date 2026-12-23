<?php

namespace App\Filament\Widgets\Dashboard;

use App\Domain\Finance\Services\SalesMetrics;

class PaymentMethodsChart extends DashboardChart
{
    protected ?string $heading = 'Medios de pago';

    protected function getData(): array
    {
        $rows = app(SalesMetrics::class)->byPaymentMethod($this->period());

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
