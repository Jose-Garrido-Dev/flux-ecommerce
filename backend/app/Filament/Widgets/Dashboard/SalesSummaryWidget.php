<?php

namespace App\Filament\Widgets\Dashboard;

use App\Domain\Finance\Services\SalesMetrics;
use App\Domain\Finance\Support\Period;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Ventas de hoy, ayer, la semana, el mes y el año (1.2), cada una contra su período anterior equivalente. */
class SalesSummaryWidget extends StatsOverviewWidget
{
    use DashboardWidget;

    protected ?string $pollingInterval = null;

    protected ?string $heading = 'Ingresos confirmados';

    protected ?string $description = 'Ventas pagadas menos reembolsos. No depende del período elegido arriba.';

    protected int|string|array $columnSpan = 'full';

    protected function getColumns(): int
    {
        return 5;
    }

    protected function getStats(): array
    {
        $metrics = app(SalesMetrics::class);
        $today = Period::preset('today');
        $cards = [
            ['Hoy', $today, 'ayer'],
            ['Ayer', Period::preset('yesterday'), 'día anterior'],
            ['Esta semana', Period::preset('this_week'), 'mismo tramo de la semana pasada'],
            ['Este mes', Period::preset('this_month'), 'mismo tramo del mes pasado'],
            ['Este año', Period::preset('this_year'), 'mismo tramo del año pasado'],
        ];

        return array_map(function ($card) use ($metrics) {
            [$label, $period, $against] = $card;
            $now = $metrics->summary($period)['revenue'];
            $before = $metrics->summary($period->previous())['revenue'];
            $change = SalesMetrics::change($now, $before);

            return Stat::make($label, self::clp($now))
                ->description(self::changeText($change, $against))
                ->descriptionIcon($change === null ? null : ($change >= 0 ? Heroicon::ArrowTrendingUp : Heroicon::ArrowTrendingDown))
                ->color(self::changeColor($change))
                ->extraAttributes(['title' => 'Ingresos del '.$period->label().' contra '.self::clp($before).' del '.$against.'.']);
        }, $cards);
    }
}
