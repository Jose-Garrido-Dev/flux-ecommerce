<?php

namespace App\Filament\Widgets\Dashboard;

use App\Domain\Finance\Services\SalesMetrics;

class CustomersChart extends DashboardChart
{
    protected ?string $heading = 'Evolución de clientes';

    protected static function permission(): string
    {
        return 'customers.view';
    }

    protected function getData(): array
    {
        $s = app(SalesMetrics::class)->customerSeries($this->period());

        return [
            'datasets' => [
                ['label' => 'Compradores nuevos', 'data' => array_values($s['new_buyers']), 'borderColor' => self::PALETTE[0], 'backgroundColor' => self::PALETTE[0], 'tension' => 0.3],
                ['label' => 'Cuentas creadas', 'data' => array_values($s['accounts']), 'borderColor' => self::PALETTE[2], 'backgroundColor' => self::PALETTE[2], 'tension' => 0.3],
            ],
            'labels' => self::labels($s['accounts']),
        ];
    }

    protected function getType(): string
    {
        return 'line';
    }

    protected function chartOptions(): ?array
    {
        return ['scales' => ['y' => ['beginAtZero' => true, 'ticks' => ['precision' => 0]]]];
    }
}
