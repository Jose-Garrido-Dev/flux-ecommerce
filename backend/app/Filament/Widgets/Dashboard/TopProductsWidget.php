<?php

namespace App\Filament\Widgets\Dashboard;

use App\Domain\Finance\Services\SalesMetrics;
use Filament\Widgets\Widget;

/** Ranking de los 10 productos más vendidos y de los 10 publicados que menos vendieron (1.3). */
class TopProductsWidget extends Widget
{
    use DashboardWidget;

    protected string $view = 'filament.widgets.top-products';

    protected int|string|array $columnSpan = 'full';

    protected function getViewData(): array
    {
        $period = $this->period();
        $metrics = app(SalesMetrics::class);

        return [
            'period' => $period->label(),
            'top' => $metrics->topProducts($period),
            'least' => $metrics->topProducts($period, least: true),
        ];
    }
}
