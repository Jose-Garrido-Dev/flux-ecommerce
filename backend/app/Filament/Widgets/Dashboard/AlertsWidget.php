<?php

namespace App\Filament\Widgets\Dashboard;

use App\Filament\Support\DashboardFeed;
use Filament\Widgets\Widget;

/** Alertas accionables (1.5): solo aparecen las que tienen algo pendiente y cada una enlaza a su módulo. */
class AlertsWidget extends Widget
{
    use DashboardWidget;

    protected string $view = 'filament.widgets.alerts';

    protected int|string|array $columnSpan = 'full';

    protected static function permission(): string
    {
        return 'dashboard.view';
    }

    protected function getViewData(): array
    {
        return ['alerts' => app(DashboardFeed::class)->alerts(auth()->user())];
    }
}
