<?php

namespace App\Filament\Widgets\Dashboard;

use App\Domain\Finance\Reports\ReportWriter;
use App\Domain\Finance\Support\Period;
use App\Filament\Support\DashboardPreferences;
use Filament\Widgets\Concerns\InteractsWithPageFilters;

/**
 * Base de los widgets del tablero: período desde los filtros de la página, sin carga diferida
 * (se ven de inmediato y se pueden revisar en las pruebas) y sin consultas periódicas automáticas.
 */
trait DashboardWidget
{
    use InteractsWithPageFilters;

    public static function isLazyLoaded(): bool
    {
        return false;
    }

    /** Permiso del módulo cuyos datos muestra el widget (además de dashboard.view). */
    protected static function permission(): string
    {
        return 'orders.view';
    }

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user !== null && $user->can('dashboard.view') && $user->can(static::permission());
    }

    protected function period(): Period
    {
        return Period::fromFilters($this->pageFilters, DashboardPreferences::defaultPeriod(auth()->user()));
    }

    protected static function clp(int $amount): string
    {
        return ReportWriter::display($amount, 'money');
    }

    /** "+12,5% vs período anterior" o un texto neutro si no hay base de comparación. */
    protected static function changeText(?float $change, string $against = 'período anterior'): string
    {
        if ($change === null) {
            return "Sin ventas en el {$against} para comparar";
        }

        return ($change > 0 ? '+' : ($change < 0 ? '−' : '')).number_format(abs($change), 1, ',', '.')."% vs {$against}";
    }

    protected static function changeColor(?float $change): string
    {
        return match (true) {
            $change === null => 'gray',
            $change > 0 => 'success',
            $change < 0 => 'danger',
            default => 'gray',
        };
    }
}
