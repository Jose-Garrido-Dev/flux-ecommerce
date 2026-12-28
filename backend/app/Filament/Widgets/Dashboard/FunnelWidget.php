<?php

namespace App\Filament\Widgets\Dashboard;

use App\Domain\Finance\Services\SalesMetrics;
use Filament\Widgets\Widget;

/**
 * Embudo de compra (1.3) con los pasos que la tienda registra. No mide visitas: para eso haría falta
 * una herramienta de analítica, y no se inventan cifras. Se muestra solo con datos suficientes.
 */
class FunnelWidget extends Widget
{
    use DashboardWidget;

    protected string $view = 'filament.widgets.funnel';

    protected function getViewData(): array
    {
        $period = $this->period();

        return ['period' => $period->label(), 'steps' => app(SalesMetrics::class)->funnel($period), 'min' => SalesMetrics::FUNNEL_MIN_CARTS];
    }
}
