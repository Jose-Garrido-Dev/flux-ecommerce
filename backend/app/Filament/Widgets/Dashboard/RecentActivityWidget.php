<?php

namespace App\Filament\Widgets\Dashboard;

use App\Filament\Support\DashboardFeed;
use Filament\Widgets\Widget;

/** Actividad reciente (1.6): compras, clientes nuevos, inventario, despachos, reembolsos y cambios en el panel. */
class RecentActivityWidget extends Widget
{
    use DashboardWidget;

    protected string $view = 'filament.widgets.recent-activity';

    protected static function permission(): string
    {
        return 'dashboard.view';
    }

    protected function getViewData(): array
    {
        return ['items' => app(DashboardFeed::class)->recentActivity(auth()->user())];
    }
}
